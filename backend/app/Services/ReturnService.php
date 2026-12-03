<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus as Status;
use App\Enums\ShopOrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Trả hàng và hoàn tiền sau khi đã nhận hàng.
 *
 * Returns after delivery (policy B): the buyer asks within the window, the seller approves or rejects,
 * a rejected or unanswered request can go to an administrator, then the item travels back and is refunded.
 * The buyer pays the fee only when the return is their choice; a seller-fault return is free.
 * Lock order follows ShopOrderService: accounts, order, shop orders, shops, return requests, products, payments.
 */
class ReturnService
{
    public const DISK = 'local';

    /** Who may do what, from which status. */
    private const ACTIONS = [
        'buyer' => [
            'cancel' => [[Status::REQUESTED, Status::APPROVED, Status::REJECTED, Status::DISPUTED], Status::CANCELLED],
            'ship' => [[Status::APPROVED], Status::RETURN_SHIPPING],
            'dispute' => [[Status::REQUESTED, Status::REJECTED], Status::DISPUTED],
        ],
        'seller' => [
            'approve' => [[Status::REQUESTED], Status::APPROVED],
            'reject' => [[Status::REQUESTED], Status::REJECTED],
            'receive' => [[Status::RETURN_SHIPPING], Status::RECEIVED],
            'refund' => [[Status::RECEIVED], Status::REFUNDED],
        ],
        'admin' => [
            'approve' => [[Status::DISPUTED], Status::APPROVED],
            'reject' => [[Status::DISPUTED], Status::REJECTED],
            'receive' => [[Status::RETURN_SHIPPING], Status::RECEIVED],
            'refund' => [[Status::RECEIVED], Status::REFUNDED],
        ],
    ];

    public function __construct(private OrderLocks $locks, private AuditService $audit) {}

    /**
     * Số tiền thực trả của một món, sau khi chia đều giảm giá.
     *
     * The line's share of what was paid (shop and platform discounts spread by value), for `$quantity` units.
     */
    public static function paidAmount(ShopOrder $part, OrderItem $item, int $quantity): string
    {
        $line = bcadd((string) $item->subtotal, '0', 2);
        $discount = '0.00';
        if (bccomp((string) $part->discount_amount, '0', 2) > 0 && bccomp((string) $part->subtotal, '0', 2) > 0) {
            // Rounded up, so the refunds of all lines never add up to more than was paid.
            $discount = self::ceilCents(bcdiv(bcmul((string) $part->discount_amount, $line, 6), (string) $part->subtotal, 6));
        }
        $paid = bccomp($discount, $line, 2) >= 0 ? '0.00' : bcsub($line, $discount, 2);

        return $quantity === $item->quantity ? $paid : bcdiv(bcmul($paid, (string) $quantity, 6), (string) $item->quantity, 2);
    }

    /**
     * Phí trả hàng người mua phải chịu khi đổi ý.
     *
     * The buyer's fee: rate of the paid amount in whole VND, clamped to [min, max], never above the amount.
     */
    public static function fee(string $paid): string
    {
        $fee = bcadd(bcmul($paid, (string) config('returns.fee_rate'), 0), '0', 2);
        foreach ([[(string) config('returns.fee_min'), -1], [(string) config('returns.fee_max'), 1]] as [$bound, $side]) {
            if (bccomp($fee, $bound, 2) === $side) {
                $fee = bcadd($bound, '0', 2);
            }
        }

        return bccomp($fee, $paid, 2) > 0 ? $paid : $fee;
    }

    /**
     * Thông tin trước khi yêu cầu trả: hạn cuối, số tiền, phí.
     *
     * What the buyer sees on a delivered line before asking.
     */
    public static function quote(ShopOrder $part, OrderItem $item, ?ReturnRequest $existing): array
    {
        $deadline = $part->completed_at?->copy()->addDays((int) config('returns.window_days'));
        $paid = self::paidAmount($part, $item, $item->quantity);
        $open = $part->status === ShopOrderStatus::COMPLETED && $deadline !== null && $deadline->isFuture();

        return ['eligible' => $open && $existing === null, 'deadline' => $deadline?->toISOString(), 'paid_amount' => $paid,
            'buyer_fee' => self::fee($paid), 'seller_fault_only' => $item->auction_id !== null];
    }

    /**
     * Các thao tác mà một bên được làm lúc này.
     *
     * The actions `$role` can take now (for the screens; the service checks again under locks).
     */
    public static function actionsFor(ReturnRequest $return, string $role, ?Order $order = null): array
    {
        $actions = [];
        foreach (self::ACTIONS[$role] ?? [] as $action => [$from]) {
            if (! in_array($return->status, $from, true)) {
                continue;
            }
            if ($action === 'dispute' && ! self::disputable($return)) {
                continue;
            }
            if ($action === 'refund' && $role === 'seller' && $order?->payment_method !== PaymentMethod::COD) {
                continue;
            }
            $actions[] = $action;
        }

        return $actions;
    }

    /**
     * Có thể khiếu nại lên quản trị viên hay không.
     *
     * A rejection the administrator has not ruled on yet, or a request the seller left unanswered too long.
     */
    private static function disputable(ReturnRequest $return): bool
    {
        return $return->admin_decided_at === null
            && ($return->status === Status::REJECTED || ($return->status === Status::REQUESTED && $return->respond_by->isPast()));
    }

    /**
     * Người mua gửi yêu cầu trả hàng kèm ảnh bằng chứng.
     *
     * @param  UploadedFile[]  $images
     */
    public function request(User $buyer, OrderItem $item, array $data, array $images): ReturnRequest
    {
        $item->loadMissing('shopOrder.order', 'shopOrder.shop');
        $part = $item->shopOrder;
        abort_unless($part->order->buyer_id === $buyer->id, 404);
        $paths = $this->storeImages($images);
        try {
            $created = $this->locks->transaction(function () use ($buyer, $item, $part, $data, $paths): ReturnRequest {
                $ownerIds = Shop::withTrashed()->whereIn('id', ShopOrder::where('order_id', $part->order_id)->select('shop_id'))->pluck('owner_id')->all();
                $accounts = $this->locks->accounts([...$ownerIds, $buyer->id]);
                $this->locks->active($accounts[$buyer->id]);
                $order = Order::whereKey($part->order_id)->lockForUpdate()->firstOrFail();
                $parts = $order->shopOrders()->orderBy('id')->lockForUpdate()->get();
                $locked = $parts->firstWhere('id', $part->id);
                $shops = Shop::withTrashed()->whereIn('id', $parts->pluck('shop_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $locked->setRelation('order', $order)->setRelation('shop', $shops[$locked->shop_id]);
                abort_unless($order->buyer_id === $buyer->id, 404);
                abort_unless($locked->status === ShopOrderStatus::COMPLETED, 409, 'Only delivered orders can be returned.');
                abort_unless($locked->completed_at->copy()->addDays((int) config('returns.window_days'))->isFuture(), 409, 'The return window has closed.');
                $existing = ReturnRequest::where('shop_order_id', $locked->id)->orderBy('id')->lockForUpdate()->get();
                abort_if($existing->contains('order_item_id', $item->id), 409, 'This item already has a return request.');
                $reason = ReturnReason::from($data['reason']);
                if ($item->auction_id !== null && ! $reason->sellerFault()) {
                    throw ValidationException::withMessages(['reason' => ['Auction items can only be returned when they do not match the listing.']]);
                }
                if ($data['quantity'] > $item->quantity) {
                    throw ValidationException::withMessages(['quantity' => ['The quantity is more than was bought.']]);
                }
                $payments = $order->payments()->orderBy('id')->lockForUpdate()->get();
                if ($order->payment_method === PaymentMethod::ZALOPAY) {
                    abort_if($payments->contains(fn ($payment): bool => $payment->awaitsReconciliation()), 409, 'Payment requires reconciliation.');
                    abort_unless($payments->contains('status', PaymentStatus::PAID), 409, 'The order was not paid online.');
                } elseif (blank($data['refund_account'] ?? null)) {
                    throw ValidationException::withMessages(['refund_account' => ['A bank account is needed to refund a cash-on-delivery order.']]);
                }
                $paid = self::paidAmount($locked, $item, (int) $data['quantity']);
                $payer = $reason->sellerFault() ? 'SELLER' : 'BUYER';
                $fee = $payer === 'BUYER' ? self::fee($paid) : '0.00';
                $return = ReturnRequest::create([
                    'order_item_id' => $item->id, 'shop_order_id' => $locked->id, 'buyer_id' => $buyer->id, 'shop_id' => $locked->shop_id,
                    'status' => Status::REQUESTED, 'reason' => $reason, 'description' => $data['description'], 'evidence' => $paths,
                    'quantity' => (int) $data['quantity'], 'item_amount' => $paid, 'fee_payer' => $payer, 'fee_amount' => $fee,
                    'refund_amount' => bcsub($paid, $fee, 2),
                    'refund_account' => $order->payment_method === PaymentMethod::COD ? trim($data['refund_account']) : null,
                    'respond_by' => now()->addHours((int) config('returns.response_hours')),
                ]);
                $this->audit->record($accounts[$buyer->id], 'return_requests', $return->id, 'return.requested', null, Status::REQUESTED->value, $reason->value.': '.$data['description']);
                $return->setRelation('orderItem', $item)->setRelation('shopOrder', $locked);
                app(OrderNotificationService::class)->returnChanged($return, 'requested');

                return $return;
            });
        } catch (Throwable $e) {
            $this->deleteImages($paths);
            throw $e;
        }

        return $created;
    }

    /**
     * Thực hiện một bước: duyệt, từ chối, gửi hàng, nhận hàng, hoàn tiền, khiếu nại, hủy.
     *
     * One step of the return by the buyer, the shop owner or an administrator. `$data['expected_status']` guards against stale screens.
     */
    public function act(User $actor, ReturnRequest $return, string $role, string $action, array $data): ReturnRequest
    {
        [$from, $target] = self::ACTIONS[$role][$action] ?? abort(422, 'Unknown action.');
        $part = ShopOrder::with('shop')->findOrFail($return->shop_order_id);
        $this->authorize($actor, $return, $part, $role);
        $ownerIds = Shop::withTrashed()->whereIn('id', ShopOrder::where('order_id', $part->order_id)->select('shop_id'))->pluck('owner_id')->all();

        return $this->locks->transaction(function () use ($actor, $return, $part, $role, $action, $from, $target, $data, $ownerIds): ReturnRequest {
            $accounts = $this->locks->accounts([...$ownerIds, $return->buyer_id, $actor->id]);
            $me = $accounts[$actor->id];
            $this->locks->active($me);
            $order = Order::whereKey($part->order_id)->lockForUpdate()->firstOrFail();
            $parts = $order->shopOrders()->orderBy('id')->lockForUpdate()->get();
            $locked = $parts->firstWhere('id', $part->id);
            $shops = Shop::withTrashed()->whereIn('id', $parts->pluck('shop_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $locked->setRelation('order', $order)->setRelation('shop', $shops[$locked->shop_id]);
            $this->authorize($me, $return, $locked, $role);
            $rows = ReturnRequest::where('shop_order_id', $locked->id)->orderBy('id')->lockForUpdate()->get();
            $current = $rows->firstWhere('id', $return->id);
            $expected = Status::from($data['expected_status']);
            abort_unless($current->status === $expected && in_array($expected, $from, true), 409, 'Return status has changed. Refresh before retrying.');
            if ($action === 'dispute') {
                abort_unless(self::disputable($current), 409, 'This return cannot be taken to an administrator now.');
            }
            if ($action === 'refund' && $role === 'seller') {
                abort_unless($order->payment_method === PaymentMethod::COD, 409, 'Online payments are refunded by an administrator.');
            }
            $item = OrderItem::findOrFail($current->order_item_id);
            $note = isset($data['reason']) ? trim($data['reason']) : null;
            match ($action) {
                'cancel' => $current->cancelled_at = now(),
                'ship' => $current->forceFill(['return_carrier' => trim($data['carrier']), 'return_tracking_code' => trim($data['tracking_code']), 'shipped_back_at' => now()]),
                'dispute' => $current->forceFill(['dispute_reason' => $note, 'disputed_at' => now()]),
                'receive' => $this->restock($current, $item),
                'refund' => $current->forceFill(['refund_reference' => trim($data['reference']), 'refunded_at' => now()]),
                'approve', 'reject' => $role === 'admin'
                    ? $current->forceFill(['admin_note' => $note, 'admin_decided_at' => now()])
                    : $current->forceFill(['seller_note' => $note, 'responded_at' => now()]),
            };
            if ($action === 'approve' && $role === 'admin') {
                $this->setFeePayer($current, $data['fee_payer']);
            }
            $previous = $current->status;
            $current->status = $target;
            $current->save();
            $this->audit->record($me, 'return_requests', $current->id, 'return.'.$action, $previous->value, $target->value, $note ?? ($data['reference'] ?? $data['tracking_code'] ?? null));
            $current->setRelation('orderItem', $item)->setRelation('shopOrder', $locked);
            app(OrderNotificationService::class)->returnChanged($current, $action, $role);
            if ($action === 'dispute') {
                app(AdminNotificationService::class)->returnDisputed($current);
            }

            return $current;
        });
    }

    /**
     * Quản trị viên quyết định bên chịu phí.
     *
     * An administrator decides who was at fault: the fee follows.
     */
    private function setFeePayer(ReturnRequest $return, string $payer): void
    {
        $fee = $payer === 'BUYER' ? self::fee((string) $return->item_amount) : '0.00';
        $return->forceFill(['fee_payer' => $payer, 'fee_amount' => $fee, 'refund_amount' => bcsub((string) $return->item_amount, $fee, 2)]);
    }

    /**
     * Cộng lại tồn kho khi người bán nhận lại hàng.
     *
     * The item is back with the seller: it returns to stock, hidden until the seller checks and lists it again.
     */
    private function restock(ReturnRequest $return, OrderItem $item): void
    {
        $product = Product::withTrashed()->whereKey($item->product_id)->lockForUpdate()->firstOrFail();
        abort_if($product->stock_quantity > 4294967295 - $return->quantity, 409, 'Restored stock would exceed the supported limit.');
        $product->stock_quantity += $return->quantity;
        if (! $product->trashed() && $product->status === ProductStatus::SOLD) {
            $product->status = ProductStatus::HIDDEN;
        }
        $product->save();
        $return->received_at = now();
    }

    /** Kiểm tra đúng người mua, người bán hoặc quản trị viên. */
    private function authorize(User $actor, ReturnRequest $return, ShopOrder $part, string $role): void
    {
        $allowed = match ($role) {
            'buyer' => $return->buyer_id === $actor->id,
            'seller' => $part->shop->owner_id === $actor->id,
            'admin' => $actor->role === UserRole::ADMIN,
            default => false,
        };
        abort_unless($allowed, 404);
    }

    /**
     * Người dùng có được xem yêu cầu này không.
     *
     * May this user see the request (and its evidence)?
     */
    public static function visibleTo(User $user, ReturnRequest $return): bool
    {
        return $user->role === UserRole::ADMIN || $return->buyer_id === $user->id || $return->shop->owner_id === $user->id;
    }

    /**
     * Lưu ảnh bằng chứng ở nơi riêng tư.
     *
     * @param  UploadedFile[]  $images
     */
    private function storeImages(array $images): array
    {
        $paths = [];
        try {
            foreach ($images as $image) {
                $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$image->getMimeType()] ?? null;
                if ($extension === null) {
                    throw ValidationException::withMessages(['images' => ['Use JPG, PNG or WebP photos.']]);
                }
                $paths[] = Storage::disk(self::DISK)->putFileAs('return-evidence', $image, Str::uuid().'.'.$extension);
            }
        } catch (Throwable $e) {
            $this->deleteImages($paths);
            throw $e;
        }

        return $paths;
    }

    /** Xóa ảnh khi gửi yêu cầu thất bại. */
    private function deleteImages(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk(self::DISK)->delete($paths);
        }
    }

    /** Làm tròn lên đến hai chữ số thập phân. */
    private static function ceilCents(string $value): string
    {
        $cents = bcadd($value, '0', 2);

        return bccomp($value, $cents, 6) > 0 ? bcadd($cents, '0.01', 2) : $cents;
    }
}
