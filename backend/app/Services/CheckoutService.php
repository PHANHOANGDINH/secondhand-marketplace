<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PriceOfferStatus;
use App\Enums\ProductStatus;
use App\Exceptions\CheckoutPlanChanged;
use App\Models\Address;
use App\Models\Cart;
use App\Models\Order;
use App\Models\PriceOffer;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Đặt hàng từ giỏ. */
class CheckoutService
{
    public function __construct(private OrderLocks $locks, private VoucherService $vouchers) {}

    /**
     * Kiểm tra lại giá, tồn kho, voucher rồi tạo đơn; gửi lại cùng khóa thì trả về đơn cũ.
     *
     * Checks out the whole cart, or only `$itemIds` (cart item ids) when given: the other items stay in the cart.
     * `$vouchers` is ['platform' => ?string, 'shops' => [shop id => code]].
     *
     * @return array{order: Order, created: bool}
     */
    public function checkout(User $user, int $addressId, string $key, PaymentMethod $method = PaymentMethod::COD, array $channels = [], array $itemIds = [], array $vouchers = []): array
    {
        sort($channels);
        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));
        sort($itemIds);
        $payload = ['address_id' => (string) $addressId, 'payment_method' => $method->value];
        if ($method === PaymentMethod::ZALOPAY) {
            app(ZaloPayGateway::class)->configured();
            $payload['preferred_payment_method'] = $channels;
        }
        // The selection is part of the request identity: the same key with another selection is a conflict.
        // A whole-cart checkout keeps the hash it always had.
        if ($itemIds !== []) {
            $payload['cart_item_ids'] = array_map('strval', $itemIds);
        }
        // So are the voucher codes. A request without vouchers keeps the hash it always had.
        [$platformCode, $shopCodes] = VoucherService::codes($vouchers['platform'] ?? null, $vouchers['shops'] ?? []);
        if ($platformCode !== null) {
            $payload['platform_voucher'] = $platformCode;
        }
        if ($shopCodes !== []) {
            $payload['shop_vouchers'] = array_combine(array_map('strval', array_keys($shopCodes)), array_values($shopCodes));
        }
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        for ($plan = 0; $plan < 3; $plan++) {
            $owners = DB::table('cart_items')->join('carts', 'carts.id', '=', 'cart_items.cart_id')->join('products', 'products.id', '=', 'cart_items.product_id')->join('shops', 'shops.id', '=', 'products.shop_id')->where('carts.user_id', $user->id)->when($itemIds !== [], fn ($query) => $query->whereIn('cart_items.id', $itemIds))->pluck('shops.owner_id')->all();
            try {
                return $this->locks->transaction(function () use ($user, $addressId, $key, $hash, $owners, $method, $channels, $itemIds, $platformCode, $shopCodes): array {
                    $accounts = $this->locks->accounts([...$owners, $user->id]);
                    $buyer = $accounts[$user->id];
                    $this->locks->active($buyer);
                    $cart = Cart::where('user_id', $buyer->id)->lockForUpdate()->first();
                    $prior = Order::where('buyer_id', $buyer->id)->where('checkout_key', $key)->lockForUpdate()->first();
                    if ($prior) {
                        abort_unless(hash_equals($prior->request_hash, $hash), 409, 'Idempotency key was already used with a different payload.');

                        return ['order' => $prior->load(OrderSummary::RELATIONS), 'created' => false];
                    }
                    $address = Address::whereKey($addressId)->where('user_id', $buyer->id)->lockForUpdate()->first();
                    if (! $address) {
                        throw ValidationException::withMessages(['address_id' => ['Choose an address belonging to your account.']]);
                    }
                    $items = $cart?->items()->when($itemIds !== [], fn ($query) => $query->whereIn('id', $itemIds))->orderBy('id')->lockForUpdate()->get();
                    if ($itemIds !== [] && (! $items || $items->count() !== count($itemIds))) {
                        throw ValidationException::withMessages(['cart_item_ids' => ['A selected item is no longer in your cart.']]);
                    }
                    if (! $items || $items->isEmpty()) {
                        throw ValidationException::withMessages(['cart' => ['Your cart is empty.']]);
                    }
                    $shopIds = Product::withTrashed()->whereIn('id', $items->pluck('product_id'))->pluck('shop_id');
                    $shops = Shop::withTrashed()->whereIn('id', $shopIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                    foreach ($shops as $shop) {
                        if (! $accounts->has($shop->owner_id)) {
                            throw new CheckoutPlanChanged;
                        }
                    }
                    $this->locks->assertTakingOrders($shops);
                    if ($method === PaymentMethod::COD) {
                        $this->locks->assertCodAllowed($shops);
                    }
                    $categories = $this->locks->categories();
                    $products = Product::withTrashed()->whereIn('id', $items->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                    // Price negotiations: units held for other buyers, and this buyer's agreed prices.
                    $offers = PriceOffer::whereIn('product_id', $products->keys())->orderBy('id')->lockForUpdate()->get();
                    $deals = [];
                    $total = '0.00';
                    $groups = [];
                    foreach ($items as $item) {
                        $product = $products->get($item->product_id);
                        $shop = $product ? $shops->get($product->shop_id) : null;
                        if ($product && ! $shop) {
                            throw new CheckoutPlanChanged;
                        }
                        abort_if($shop?->owner_id === $buyer->id, 403, 'You cannot buy from your own shop.');
                        abort_unless($product && ! $product->trashed() && $product->status === ProductStatus::ACTIVE && $product->stock_quantity >= $item->quantity && $item->quantity >= 1 && $item->quantity <= 99 && $this->locks->eligible($shop, $accounts[$shop->owner_id], $categories, $product->category_id), 409, 'A cart item is unavailable or has insufficient stock. Refresh your cart.');
                        app(FixedPriceEligibility::class)->assertAvailable($product->id);
                        abort_if($item->quantity > $product->stock_quantity - PriceOfferService::heldForOthers($product->id, $buyer->id, $offers), 409, 'A cart item is held for a buyer negotiating its price. Refresh your cart.');
                        $deal = $offers->first(fn (PriceOffer $offer): bool => $offer->product_id === $product->id && $offer->buyer_id === $buyer->id && $offer->status === PriceOfferStatus::ACCEPTED && $offer->isLive());
                        $price = PriceOfferService::unitPrice($product, $deal, $item->quantity);
                        if ($deal && $price === (string) $deal->agreed_price) {
                            $deals[] = $deal;
                        }
                        $image = $product->images()->where('is_primary', true)->lockForUpdate()->first();
                        abort_unless($image, 409, 'A cart item no longer has a primary image.');
                        $amount = OrderSummary::checked(bcmul($price, (string) $item->quantity, 2));
                        $groups[$shop->id][] = ['product_id' => $product->id, 'product_name' => $product->name, 'product_image' => $image->image_path, 'product_price' => $price, 'quantity' => $item->quantity, 'subtotal' => $amount];
                        $total = OrderSummary::checked(bcadd($total, $amount, 2));
                    }
                    // Vouchers are locked last, after every lock above, then re-checked in full.
                    $subtotals = array_map(fn (array $rows): string => array_reduce($rows, fn (string $sum, array $row): string => bcadd($sum, $row['subtotal'], 2), '0.00'), $groups);
                    $plan = $this->vouchers->plan($buyer, $subtotals, $shops, $platformCode, $shopCodes, true);
                    if (VoucherService::failed($plan)) {
                        $messages = $plan['errors']['platform_voucher'] === null ? [] : ['platform_voucher' => [$plan['errors']['platform_voucher']]];
                        foreach ($plan['errors']['shop_vouchers'] as $shopId => $message) {
                            $messages['shop_vouchers.'.$shopId] = [$message];
                        }
                        throw ValidationException::withMessages($messages);
                    }
                    if ($method === PaymentMethod::ZALOPAY) {
                        ZaloPayGateway::amount($plan['total']);
                    }
                    $order = app(OrderCreator::class)->create($buyer, $address, $key, $hash, $method, $channels, $groups, $products, $total, $plan);
                    $this->vouchers->commit($plan, $order, $buyer);
                    foreach ($deals as $deal) {
                        app(PriceOfferService::class)->ordered($buyer, $deal, $order->id);
                    }
                    app(OrderNotificationService::class)->placed($order);
                    $cart->items()->whereIn('id', $items->pluck('id'))->delete();
                    $cart->touch();

                    return ['order' => $order->load(OrderSummary::RELATIONS), 'created' => true];
                });
            } catch (CheckoutPlanChanged) {
                continue;
            }
        }
        abort(409, 'Cart changed during checkout. Retry with the same idempotency key.');
    }
}
