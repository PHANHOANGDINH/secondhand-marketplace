<?php

namespace App\Services;

use App\Enums\PriceOfferStatus as Status;
use App\Enums\UserStatus;
use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\PriceOffer;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Thương lượng giá giữa người mua và người bán.
 *
 * Price negotiation. The buyer offers, the seller accepts, declines or counters, and so on in turns.
 * From the seller's first answer the units are held for that buyer (other buyers cannot add or check
 * them out) until the deadline, which every answer restarts. An accepted price is used by the normal
 * checkout and the offer becomes ORDERED. Lock order: accounts, shop, product, the product's offers.
 */
class PriceOfferService
{
    /** Who may do what, from which status. */
    private const ACTIONS = [
        'buyer' => [
            'accept' => [Status::COUNTERED],
            'counter' => [Status::COUNTERED],
            'cancel' => [Status::PENDING, Status::COUNTERED, Status::ACCEPTED],
        ],
        'seller' => [
            'accept' => [Status::PENDING],
            'counter' => [Status::PENDING],
            'decline' => [Status::PENDING, Status::COUNTERED],
        ],
    ];

    public function __construct(private ProductQuery $products, private AuditService $audit) {}

    /**
     * Các thao tác mà người mua hoặc người bán được làm lúc này.
     *
     * @return list<string>
     */
    public static function actions(PriceOffer $offer, string $role): array
    {
        if (! $offer->isLive()) {
            return [];
        }

        return array_keys(array_filter(self::ACTIONS[$role] ?? [], fn (array $from): bool => in_array($offer->status, $from, true)));
    }

    /**
     * Số lượng đang giữ cho người mua khác.
     *
     * Units of a product held for other buyers. Pass rows already locked by the caller to reuse them.
     */
    public static function heldForOthers(int $productId, ?int $buyerId, ?Collection $rows = null): int
    {
        $rows ??= PriceOffer::holding()->where('product_id', $productId)->get();

        return (int) $rows->filter(fn (PriceOffer $offer): bool => $offer->product_id === $productId && $offer->buyer_id !== $buyerId && $offer->held && $offer->isLive())->sum('quantity');
    }

    /**
     * Các mức giá đã chốt còn hiệu lực của người mua.
     *
     * The buyer's accepted, still valid prices, keyed by product id.
     */
    public static function deals(int $buyerId, array $productIds): Collection
    {
        if ($productIds === []) {
            return collect();
        }

        return PriceOffer::live()->where('buyer_id', $buyerId)->where('status', Status::ACCEPTED)->whereIn('product_id', $productIds)->get()->keyBy('product_id');
    }

    /**
     * Đơn giá áp dụng: giá đã chốt hoặc giá niêm yết, lấy giá thấp hơn.
     *
     * The agreed price covers up to the agreed quantity; it never makes the item dearer than the listing.
     */
    public static function unitPrice(Product $product, ?PriceOffer $deal, int $quantity): string
    {
        if ($deal === null || $quantity > $deal->quantity) {
            return (string) $product->price;
        }

        return bccomp((string) $deal->agreed_price, (string) $product->price, 2) < 0 ? (string) $deal->agreed_price : (string) $product->price;
    }

    /**
     * Tình trạng thương lượng hiển thị trên trang sản phẩm.
     *
     * What the product page needs: the viewer's own negotiation and how many units others hold.
     */
    public function state(?User $viewer, Product $product): array
    {
        $mine = $viewer ? PriceOffer::live()->where('product_id', $product->id)->where('buyer_id', $viewer->id)->latest('id')->first() : null;
        $held = self::heldForOthers($product->id, $viewer?->id);

        return ['offer' => $mine, 'held_for_others' => $held, 'available' => max(0, $product->stock_quantity - $held)];
    }

    /** Người mua gửi đề nghị giá. */
    public function make(User $buyer, Product $product, array $data): PriceOffer
    {
        $ownerId = Shop::withTrashed()->whereKey($product->shop_id)->value('owner_id');

        return $this->transaction(function () use ($buyer, $product, $data, $ownerId): PriceOffer {
            [$me, $shop, $locked, $rows] = $this->lock($buyer->id, $ownerId, $product);
            abort_if($shop->owner_id === $me->id, 403, 'You cannot make an offer on your own product.');
            $this->assertOnSale($locked);
            $this->expireStale($rows->where('buyer_id', $me->id));
            abort_if($rows->contains(fn (PriceOffer $row): bool => $row->buyer_id === $me->id && $row->isLive()), 409, 'You already have an open offer on this product.');
            $quantity = (int) $data['quantity'];
            abort_if($quantity > $locked->stock_quantity, 409, 'Requested quantity exceeds current stock.');
            $price = $this->money($data['price']);
            if (bccomp($price, (string) $locked->price, 2) >= 0) {
                throw ValidationException::withMessages(['price' => ['Offer less than the listed price, or buy it now.']]);
            }
            $offer = PriceOffer::create([
                'product_id' => $locked->id, 'buyer_id' => $me->id, 'shop_id' => $shop->id, 'status' => Status::PENDING,
                'quantity' => $quantity, 'list_price' => $locked->price, 'buyer_price' => $price,
                'message' => filled($data['message'] ?? null) ? trim($data['message']) : null,
                'held' => false, 'expires_at' => now()->addHours((int) config('offers.reply_hours')),
            ]);
            $this->audit->record($me, 'price_offers', $offer->id, 'price_offer.created', null, Status::PENDING->value, $price);
            $offer->setRelation('product', $locked)->setRelation('shop', $shop);
            $this->notify($offer, 'created', 'buyer');

            return $offer;
        });
    }

    /** Thực hiện một bước: đồng ý, trả giá lại, từ chối hoặc hủy. */
    public function act(User $actor, PriceOffer $offer, string $role, array $data): PriceOffer
    {
        $from = self::ACTIONS[$role][$data['action']] ?? abort(422, 'Unknown action.');
        $this->authorize($actor, $offer, $role);
        $product = Product::withTrashed()->findOrFail($offer->product_id);
        $ownerId = Shop::withTrashed()->whereKey($offer->shop_id)->value('owner_id');

        return $this->transaction(function () use ($actor, $offer, $role, $data, $from, $product, $ownerId): PriceOffer {
            [$me, $shop, $locked, $rows] = $this->lock($offer->buyer_id, $ownerId, $product, $actor->id);
            $current = $rows->firstWhere('id', $offer->id);
            $current->setRelation('product', $locked)->setRelation('shop', $shop);
            $this->authorize($me, $current, $role);
            $expected = Status::from($data['expected_status']);
            abort_unless($current->status === $expected && in_array($expected, $from, true), 409, 'Offer status has changed. Refresh before retrying.');
            abort_unless($current->expires_at->isFuture(), 409, 'This offer has expired.');
            $note = filled($data['reason'] ?? null) ? trim($data['reason']) : null;
            $hold = now()->addHours((int) config('offers.hold_hours'));
            $previous = $current->status;
            $action = $data['action'];
            if ($role === 'seller' && in_array($action, ['accept', 'counter'], true)) {
                // Answering starts (or keeps) the hold, so the units must still be there for this buyer.
                $this->assertOnSale($locked);
                abort_if($current->quantity > $locked->stock_quantity - self::heldForOthers($locked->id, $current->buyer_id, $rows), 409, 'Not enough stock left to hold for this buyer.');
            }
            match ([$role, $action]) {
                ['seller', 'accept'] => $current->forceFill(['status' => Status::ACCEPTED, 'agreed_price' => $current->buyer_price, 'held' => true, 'expires_at' => $hold, 'seller_note' => $note ?? $current->seller_note]),
                ['seller', 'counter'] => $current->forceFill(['status' => Status::COUNTERED, 'seller_price' => $this->counterPrice($data, (string) $current->buyer_price, (string) $locked->price), 'held' => true, 'expires_at' => $hold, 'seller_note' => $note ?? $current->seller_note, 'rounds' => $current->rounds + 1]),
                ['seller', 'decline'] => $current->forceFill(['status' => Status::DECLINED, 'held' => false, 'closed_at' => now(), 'seller_note' => $note ?? $current->seller_note]),
                ['buyer', 'accept'] => $current->forceFill(['status' => Status::ACCEPTED, 'agreed_price' => $current->seller_price, 'expires_at' => $hold]),
                ['buyer', 'counter'] => $current->forceFill(['status' => Status::PENDING, 'buyer_price' => $this->reofferPrice($data, (string) $current->seller_price), 'expires_at' => $hold, 'message' => $note ?? $current->message, 'rounds' => $current->rounds + 1]),
                ['buyer', 'cancel'] => $current->forceFill(['status' => Status::CANCELLED, 'held' => false, 'closed_at' => now()]),
            };
            $current->save();
            $price = match ($action) {
                'accept' => (string) $current->agreed_price,
                'counter' => (string) ($role === 'seller' ? $current->seller_price : $current->buyer_price),
                default => null,
            };
            $this->audit->record($me, 'price_offers', $current->id, 'price_offer.'.$role.'_'.$action, $previous->value, $current->status->value, $note ?? $price);
            $this->notify($current, $action, $role);

            return $current;
        });
    }

    /**
     * Đánh dấu giá đã chốt được dùng để đặt hàng.
     *
     * Checkout used the agreed price: the negotiation is over. Caller holds the offer lock.
     */
    public function ordered(User $buyer, PriceOffer $deal, int $orderId): void
    {
        $deal->forceFill(['status' => Status::ORDERED, 'order_id' => $orderId, 'held' => false, 'closed_at' => now()])->save();
        $this->audit->record($buyer, 'price_offers', $deal->id, 'price_offer.ordered', Status::ACCEPTED->value, Status::ORDERED->value, (string) $orderId);
    }

    /**
     * Đóng các thương lượng quá hạn và báo cho người liên quan.
     *
     * Closes negotiations past their deadline and tells both sides. Safe to run again.
     */
    public function expireDue(int $limit = 500): int
    {
        $count = 0;
        $ids = PriceOffer::whereIn('status', Status::openValues())->where('expires_at', '<=', now()->format('Y-m-d H:i:s.u'))->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            $count += DB::transaction(function () use ($id): int {
                $offer = PriceOffer::whereKey($id)->lockForUpdate()->first();
                if (! $offer || ! $offer->status->open() || $offer->expires_at->isFuture()) {
                    return 0;
                }
                $previous = $offer->status;
                $this->expireStale(collect([$offer]));
                $this->notify($offer->load('product', 'shop'), 'expired', $previous === Status::PENDING ? 'seller' : ($previous === Status::COUNTERED ? 'buyer' : 'deal'));

                return 1;
            }, 3);
        }

        return $count;
    }

    /** Chuyển các dòng quá hạn sang trạng thái hết hạn. */
    private function expireStale(Collection $rows): void
    {
        foreach ($rows as $row) {
            if ($row->status->open() && ! $row->expires_at->isFuture()) {
                $row->forceFill(['status' => Status::EXPIRED, 'held' => false, 'closed_at' => now()])->save();
            }
        }
    }

    /** Kiểm tra đúng người mua hoặc chủ gian hàng. */
    private function authorize(User $actor, PriceOffer $offer, string $role): void
    {
        $allowed = match ($role) {
            'buyer' => $offer->buyer_id === $actor->id,
            'seller' => Shop::withTrashed()->whereKey($offer->shop_id)->value('owner_id') === $actor->id,
            default => false,
        };
        abort_unless($allowed, 404);
    }

    /**
     * Khóa tài khoản, gian hàng, sản phẩm và các đề nghị giá.
     *
     * @return array{0: User, 1: Shop, 2: Product, 3: Collection<int, PriceOffer>}
     */
    private function lock(int $buyerId, ?int $ownerId, Product $product, ?int $actorId = null): array
    {
        $accounts = User::withTrashed()->whereIn('id', array_filter([$buyerId, $ownerId, $actorId]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $me = $accounts[$actorId ?? $buyerId];
        abort_unless(! $me->trashed() && $me->status === UserStatus::ACTIVE, 403);
        $shop = Shop::withTrashed()->whereKey($product->shop_id)->lockForUpdate()->firstOrFail();
        $locked = Product::withTrashed()->whereKey($product->id)->lockForUpdate()->firstOrFail();
        $rows = PriceOffer::where('product_id', $locked->id)->orderBy('id')->lockForUpdate()->get();

        return [$me, $shop, $locked, $rows];
    }

    /** Báo lỗi nếu sản phẩm không còn bán. */
    private function assertOnSale(Product $product): void
    {
        abort_unless($this->products->publicVisible()->whereKey($product->id)->exists(), 409, 'Product is no longer available.');
        app(FixedPriceEligibility::class)->assertAvailable($product->id);
    }

    /** Kiểm tra giá người bán đưa lại. */
    private function counterPrice(array $data, string $buyerPrice, string $listPrice): string
    {
        $price = $this->money($data['price'] ?? null);
        if (bccomp($price, $buyerPrice, 2) <= 0 || bccomp($price, $listPrice, 2) > 0) {
            throw ValidationException::withMessages(['price' => ['The counter price must be above the buyer\'s offer and not above the listed price.']]);
        }

        return $price;
    }

    /** Kiểm tra giá người mua đưa lại. */
    private function reofferPrice(array $data, string $sellerPrice): string
    {
        $price = $this->money($data['price'] ?? null);
        if (bccomp($price, $sellerPrice, 2) >= 0) {
            throw ValidationException::withMessages(['price' => ['Offer less than the seller\'s price, or accept it.']]);
        }

        return $price;
    }

    /** Kiểm tra và chuẩn hóa số tiền. */
    private function money(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{1,13}(\.\d{1,2})?$/', $value) || bccomp($value, '0', 2) <= 0) {
            throw ValidationException::withMessages(['price' => ['Enter a price greater than zero.']]);
        }

        return bcadd($value, '0', 2);
    }

    /** Chạy trong giao dịch DB có thử lại. */
    private function transaction(callable $callback): mixed
    {
        return app(OrderLocks::class)->transaction($callback);
    }

    /**
     * Báo cho bên còn lại.
     *
     * Tells the other side what happened; delivered after commit (NotificationCreated).
     */
    private function notify(PriceOffer $offer, string $action, string $by): void
    {
        $product = $offer->product;
        $name = '"'.Str::limit($product->name, 60).'"';
        $money = fn (?string $amount): string => number_format((float) $amount, 0, ',', '.').' ₫';
        $until = $offer->expires_at->timezone(config('app.timezone'))->format('H:i d/m');
        $note = fn (?string $text): string => $text ? ' Lời nhắn: '.Str::limit($text, 120) : '';
        $toSeller = match ([$by, $action]) {
            ['buyer', 'created'] => 'Có người trả giá '.$money($offer->buyer_price).' cho '.$offer->quantity.' × '.$name.'.'.$note($offer->message).' Hãy trả lời trước '.$until.'.',
            ['buyer', 'counter'] => 'Người mua trả giá lại '.$money($offer->buyer_price).' cho '.$name.'. Hàng vẫn được giữ đến '.$until.'.',
            ['buyer', 'accept'] => 'Người mua đồng ý giá '.$money($offer->agreed_price).' cho '.$name.'. Hàng được giữ cho họ đặt đến '.$until.'.',
            ['buyer', 'cancel'] => 'Người mua đã hủy thỏa thuận giá cho '.$name.'.',
            ['seller', 'expired'] => 'Đề nghị giá cho '.$name.' đã hết hạn vì chưa được trả lời.',
            ['buyer', 'expired'], ['deal', 'expired'] => 'Thỏa thuận giá cho '.$name.' đã hết hạn; hàng được mở bán lại.',
            default => null,
        };
        $toBuyer = match ([$by, $action]) {
            ['seller', 'accept'] => 'Người bán đồng ý giá '.$money($offer->agreed_price).' cho '.$name.'. Hãy đặt hàng trước '.$until.'.',
            ['seller', 'counter'] => 'Người bán đề nghị giá '.$money($offer->seller_price).' cho '.$name.'.'.$note($offer->seller_note).' Hàng được giữ cho bạn đến '.$until.'.',
            ['seller', 'decline'] => 'Người bán từ chối thỏa thuận giá cho '.$name.'.'.$note($offer->seller_note),
            ['seller', 'expired'] => 'Đề nghị giá cho '.$name.' đã hết hạn vì người bán chưa trả lời.',
            ['buyer', 'expired'], ['deal', 'expired'] => 'Thỏa thuận giá cho '.$name.' đã hết hạn.',
            default => null,
        };
        $key = 'offer:'.$offer->id.':'.$offer->status->value.':'.$offer->rounds;
        $extra = ['offer_id' => (string) $offer->id, 'offer_status' => $offer->status->value, 'product_id' => (string) $offer->product_id];
        if ($toSeller !== null) {
            $this->persist($offer->shop->owner_id, $key, $toSeller, '/seller/offers', $extra);
        }
        if ($toBuyer !== null) {
            $this->persist($offer->buyer_id, $key, $toBuyer, '/my-offers', $extra);
        }
    }

    /** Lưu một thông báo, không gửi trùng. */
    private function persist(int $recipientId, string $eventKey, string $message, string $target, array $extra): void
    {
        $user = User::find($recipientId);
        if (! $user) {
            return;
        }
        $type = 'OFFER_UPDATED';
        $data = ['type' => $type, 'message' => $message, 'target_route' => $target, ...$extra];
        $row = $user->notifications()->firstOrCreate(['dedup_key' => hash('sha256', $recipientId.'|'.$type.'|'.$eventKey)], ['id' => (string) Str::uuid(), 'type' => $type, 'data' => $data]);
        if ($row->wasRecentlyCreated) {
            event(new NotificationCreated($recipientId, (new NotificationResource($row))->resolve()));
        }
    }
}
