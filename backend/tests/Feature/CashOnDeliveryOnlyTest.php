<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Sàn không giữ hộ tiền đơn hàng: đơn chỉ thanh toán khi nhận hàng, không còn chuyển tiền cho gian hàng, người bán tự
 * ghi nhận doanh thu khi phần đơn hoàn tất.
 */
class CashOnDeliveryOnlyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        config(['zalopay.app_id' => '123456', 'zalopay.key1' => 'k1', 'zalopay.key2' => 'k2', 'zalopay.expire_seconds' => 900]);
        Http::fake();
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    /** @return array{User, Address, Product} */
    private function cart(): array
    {
        $buyer = User::factory()->create();
        $address = Address::factory()->for($buyer, 'user')->create();
        $product = Product::factory()->active()->create(['stock_quantity' => 3, 'price' => '125000.00']);
        CartItem::factory()->for(Cart::factory()->for($buyer, 'user')->create())->for($product)->create(['quantity' => 1]);
        $this->login($buyer);

        return [$buyer, $address, $product];
    }

    private function checkout(Address $address, array $extra = []): TestResponse
    {
        return $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/checkout', ['address_id' => $address->id, ...$extra]);
    }

    public function test_a_new_order_cannot_be_paid_by_zalopay_and_cash_on_delivery_still_works(): void
    {
        [, $address, $product] = $this->cart();
        $this->checkout($address, ['payment_method' => 'ZALOPAY'])->assertUnprocessable()
            ->assertJsonPath('errors.payment_method.0', 'Đơn hàng chỉ thanh toán khi nhận hàng (COD). ZaloPay chỉ dùng để mua gói dịch vụ.');
        $this->checkout($address, ['payment_method' => 'ZALOPAY', 'preferred_payment_method' => ['vietqr']])->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(3, $product->refresh()->stock_quantity);
        Http::assertNothingSent();

        $this->checkout($address, ['payment_method' => 'COD'])->assertCreated()->assertJsonPath('data.payment_method', 'COD');
        $this->assertSame(['COD'], Payment::pluck('method')->map->value->all());
    }

    public function test_an_old_zalopay_order_is_shown_but_never_starts_another_payment(): void
    {
        $buyer = User::factory()->create();
        $order = Order::factory()->for($buyer, 'buyer')->create(['payment_method' => 'ZALOPAY']);
        ShopOrder::factory()->for($order)->create();
        Payment::factory()->for($order)->create(['method' => 'ZALOPAY', 'status' => 'FAILED', 'attempt_number' => 1]);
        $this->login($buyer);
        $this->getJson('/api/v1/orders/'.$order->id)->assertOk()->assertJsonPath('data.payment_method', 'ZALOPAY')->assertJsonPath('data.can_retry_payment', false);
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/orders/'.$order->id.'/payments/zalopay')->assertConflict()
            ->assertJsonPath('message', 'Đơn hàng chỉ thanh toán khi nhận hàng (COD). ZaloPay chỉ dùng để mua gói dịch vụ.');
        $this->assertSame(1, $order->payments()->count());
        Http::assertNothingSent();
    }

    public function test_there_is_no_payout_to_shops_any_more(): void
    {
        $shop = Shop::factory()->create();
        $this->login(User::factory()->admin()->create());
        $finance = $this->getJson('/api/v1/admin/finance')->assertOk()->json('data');
        $this->assertSame(['month', 'services'], array_keys($finance));
        $this->getJson('/api/v1/admin/finance/shops/'.$shop->id)->assertNotFound();
        $this->postJson('/api/v1/admin/finance/shops/'.$shop->id.'/payments', ['direction' => 'TO_SHOP', 'amount' => '1000.00', 'reference' => 'CK'])->assertNotFound();

        $this->login($shop->owner);
        $seller = $this->getJson('/api/v1/seller/finance')->assertOk()->json('data');
        $this->assertArrayNotHasKey('payout_owed', $seller);
        $this->assertArrayNotHasKey('entries', $seller);
        $this->assertSame(['income', 'purchases', 'shop', 'trusted_criteria', 'unfinished'], array_keys($seller));
    }

    public function test_pages_and_questions_say_orders_are_paid_on_delivery_and_the_platform_holds_no_money(): void
    {
        $text = '';
        foreach (['help', 'safety', 'about', 'terms'] as $slug) {
            $text .= json_encode($this->getJson('/api/v1/content/pages/'.$slug)->assertOk()->json('data'), JSON_UNESCAPED_UNICODE);
        }
        $text .= json_encode($this->getJson('/api/v1/content/faqs')->assertOk()->json('data'), JSON_UNESCAPED_UNICODE);
        foreach (['ZaloPay hoặc', 'giữ hộ tiền tới', 'chờ chuyển', 'tiền đơn ZaloPay', 'thanh toán ngay trên sàn'] as $old) {
            $this->assertStringNotContainsString($old, $text);
        }
        $this->assertStringContainsString('trả tiền khi nhận hàng (COD)', $text);
        $this->assertStringContainsString('sàn không thu hộ hay giữ hộ tiền đơn hàng', $text);
        $this->assertStringContainsString('ZaloPay chỉ dùng khi người bán mua gói dịch vụ tin đăng', $text);
    }

    /** Một phần đơn của gian hàng, hoàn tất (hoặc không) lúc `$completedAt`. */
    private function part(Shop $shop, string $method, string $status, ?string $completedAt, string $total = '100000.00', bool $paid = false): ShopOrder
    {
        $order = Order::factory()->create(['payment_method' => $method, 'subtotal' => $total, 'total_amount' => $total, 'created_at' => '2026-11-20 03:00:00']);
        if ($paid) {
            Payment::factory()->for($order)->create(['method' => $method, 'status' => 'PAID', 'paid_at' => '2026-11-20 03:05:00']);
        }

        return ShopOrder::factory()->for($order)->for($shop)->create(['status' => $status, 'subtotal' => $total, 'total_amount' => $total, 'completed_at' => $completedAt, 'created_at' => '2026-11-20 03:00:00']);
    }

    private function refunded(ShopOrder $part, string $amount, string $status = 'REFUNDED'): void
    {
        $item = OrderItem::factory()->for($part)->create();
        DB::table('return_requests')->insert(['order_item_id' => $item->id, 'shop_order_id' => $part->id, 'buyer_id' => $part->order->buyer_id, 'shop_id' => $part->shop_id,
            'status' => $status, 'reason' => 'DAMAGED', 'description' => 'Vỡ', 'evidence' => '[]', 'quantity' => 1, 'item_amount' => $amount, 'fee_payer' => 'SELLER',
            'fee_amount' => '0.00', 'refund_amount' => $amount, 'respond_by' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_seller_revenue_counts_when_a_part_is_completed_less_refunded_returns_cash_or_old_zalopay(): void
    {
        $this->travelTo('2026-12-15 05:00:00');
        $shop = Shop::factory()->create();
        // Paid in November, completed in December: December's revenue, never November's.
        $this->part($shop, 'COD', 'COMPLETED', '2026-12-02 03:00:00', '100000.00');
        $this->part($shop, 'ZALOPAY', 'COMPLETED', '2026-12-03 03:00:00', '200000.00', paid: true);
        // Completed, then 50.000 refunded for a return: 150.000; a return not refunded yet takes nothing off.
        $this->refunded($this->part($shop, 'COD', 'COMPLETED', '2026-12-04 03:00:00', '200000.00'), '50000.00');
        $this->refunded($this->part($shop, 'COD', 'COMPLETED', '2026-12-05 03:00:00', '300000.00'), '300000.00', 'REQUESTED');
        // Wholly refunded: nothing, never below zero.
        $this->refunded($this->part($shop, 'ZALOPAY', 'COMPLETED', '2026-12-06 03:00:00', '80000.00', paid: true), '80000.00');
        // Paid but cancelled, or paid and still on its way: nothing.
        $this->part($shop, 'ZALOPAY', 'CANCELLED', null, '999000.00', paid: true);
        $this->part($shop, 'ZALOPAY', 'SHIPPING', null, '777000.00', paid: true);
        // Another shop's order.
        $this->part(Shop::factory()->create(), 'COD', 'COMPLETED', '2026-12-02 03:00:00', '555000.00');

        $this->login($shop->owner);
        $income = $this->getJson('/api/v1/seller/finance')->assertOk()->json('data.income');
        $this->assertSame(['period' => '2026-12', 'revenue' => '750000.00', 'completed_orders' => 5], $income['month']);
        $this->assertSame(['period' => '2026-11', 'revenue' => '0.00', 'completed_orders' => 0], $income['months'][10]);
        $this->assertSame(['revenue' => '750000.00', 'completed_orders' => 5], $income['total']);
        $this->getJson('/api/v1/seller/dashboard?from=2026-12-01&to=2026-12-31')->assertOk()->assertJsonPath('data.total_revenue', '750000.00')->assertJsonPath('data.completed_in_range', 5);
        $series = collect($this->getJson('/api/v1/seller/dashboard/revenue?from=2026-12-01&to=2026-12-31&group_by=day')->assertOk()->json('data.series'))->keyBy('period');
        $this->assertSame(['200000.00', '150000.00', '300000.00', '0.00'], [$series['2026-12-03']['revenue'], $series['2026-12-04']['revenue'], $series['2026-12-05']['revenue'], $series['2026-12-06']['revenue']]);
        $this->getJson('/api/v1/seller/dashboard?from=2026-11-01&to=2026-11-30')->assertOk()->assertJsonPath('data.total_revenue', '0.00');
    }
}
