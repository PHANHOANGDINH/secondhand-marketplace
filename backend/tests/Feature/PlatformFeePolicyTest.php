<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopDepositEntry;
use App\Models\ShopDepositPayment;
use App\Models\ShopOrder;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\PlatformFeeService;
use App\Services\ShopDepositService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Hai hạng người bán, ký quỹ gian hàng chính thức, cấn trừ, đóng/mở lại gian hàng và huy hiệu uy tín.
 *
 * Personal sellers pay nothing; reaching the monthly threshold makes a shop official (fee on later orders, free
 * months first, a deposit within the grace days or ZaloPay only). Fees are offset against the deposit, then ZaloPay
 * money; a closed shop's deposit is held, then refunded less the fee still owed.
 */
class PlatformFeePolicyTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Shop $shop;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['marketplace.platform_fee_rate' => '0.03', 'marketplace.official_shop_revenue_threshold' => '2000000', 'marketplace.shop_deposit_min' => '200000',
            'marketplace.shop_deposit_grace_days' => 7, 'marketplace.shop_deposit_refund_hold_days' => 15, 'marketplace.fee_new_shop_free_months' => 3,
            'marketplace.fee_overdue_steps' => '0,7,15', 'marketplace.trusted_shop_periods' => 2,
            'zalopay.app_id' => '123456', 'zalopay.key1' => bin2hex(random_bytes(32)), 'zalopay.key2' => bin2hex(random_bytes(32)), 'zalopay.create_url' => 'https://sb-openapi.zalopay.vn/v2/create',
            'zalopay.query_url' => 'https://sb-openapi.zalopay.vn/v2/query', 'zalopay.deposit_redirect_url' => 'http://localhost:5173/seller/finance', 'zalopay.callback_url' => null, 'zalopay.expire_seconds' => 900]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['*/v2/create' => Http::response(['return_code' => 1, 'order_url' => 'https://sbgateway.zalopay.vn/openinapp?token=deposit']), '*/v2/query' => Http::response(['return_code' => 3, 'is_processing' => true])]);
        $this->seller = User::factory()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE, 'created_at' => '2026-01-01 00:00:00']);
        $this->admin = User::factory()->admin()->create();
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    /** The shop, official long ago and past its free months: the rate on every order. */
    private function official(): void
    {
        config(['marketplace.fee_new_shop_free_months' => 0]);
        $this->shop->forceFill(['official_at' => '2020-01-01 00:00:00'])->save();
    }

    /** A shop order completed (by default 4 days ago, past its return window), settled now. */
    private function settle(string $subtotal, PaymentMethod $method = PaymentMethod::COD, ?Shop $shop = null, ?string $completedAt = null): SellerLedgerEntry
    {
        $order = Order::factory()->create(['subtotal' => $subtotal, 'discount_amount' => '0.00', 'payment_method' => $method]);
        $part = ShopOrder::factory()->create(['order_id' => $order->id, 'shop_id' => ($shop ?? $this->shop)->id, 'subtotal' => $subtotal, 'discount_amount' => '0.00', 'discount_shop' => '0.00', 'discount_platform' => '0.00']);
        $part->forceFill(['status' => ShopOrderStatus::COMPLETED, 'completed_at' => $completedAt ?? now()->subDays(4)])->save();
        if ($method === PaymentMethod::ZALOPAY) {
            Payment::factory()->create(['order_id' => $order->id, 'status' => PaymentStatus::PAID, 'paid_at' => now()]);
        }
        app(CommissionService::class)->settleDue();

        return SellerLedgerEntry::where('shop_order_id', $part->id)->firstOrFail();
    }

    private function pay(Shop $shop, string $amount, string $reference): void
    {
        app(CommissionService::class)->recordPayment($this->admin, $shop, ['direction' => 'FROM_SHOP', 'amount' => $amount, 'reference' => $reference]);
    }

    private function counts(array $counts = []): array
    {
        return [...['released' => 0, 'official' => 0, 'offset' => 0, 'reminded' => 0, 'demoted' => 0, 'zalopay_only' => 0, 'deposit_blocked' => 0, 'refunds_due' => 0, 'trusted' => 0], ...$counts];
    }

    /** The seller pays a deposit through ZaloPay; the gateway confirms it by callback. */
    private function deposit(string $amount, int $code = 1): ShopDepositPayment
    {
        $this->login($this->seller);
        $id = $this->postJson('/api/v1/seller/deposits', ['amount' => $amount])->assertCreated()
            ->assertJsonPath('data.order_url', 'https://sbgateway.zalopay.vn/openinapp?token=deposit')->json('data.id');
        $payment = ShopDepositPayment::findOrFail($id);
        $this->gatewayCallback($payment)->assertOk()->assertJsonPath('return_code', $code);

        return $payment->fresh();
    }

    private function gatewayCallback(ShopDepositPayment $payment, array $changes = []): TestResponse
    {
        $data = json_encode(['app_id' => $payment->gateway_app_id, 'app_trans_id' => $payment->transaction_reference, 'app_user' => 'seller-'.$payment->user_id, 'app_time' => $payment->gateway_app_time,
            'amount' => (int) $payment->amount, 'zp_trans_id' => 900000 + $payment->id, ...$changes], JSON_THROW_ON_ERROR);

        return $this->postJson('/api/v1/payments/zalopay/callback', ['data' => $data, 'mac' => hash_hmac('sha256', $data, config('zalopay.key2')), 'type' => 1]);
    }

    /** A buyer checking out one item of the shop. */
    private function checkout(string $method = 'COD'): TestResponse
    {
        $buyer = User::factory()->create();
        $address = Address::factory()->for($buyer, 'user')->create();
        $cart = Cart::factory()->for($buyer, 'user')->create();
        $product = Product::factory()->active()->create(['shop_id' => $this->shop->id, 'stock_quantity' => 2, 'price' => '1000.00']);
        CartItem::factory()->for($cart)->for($product)->create(['quantity' => 1]);
        $this->login($buyer);

        return $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/checkout', ['address_id' => $address->id, 'payment_method' => $method]);
    }

    public function test_a_personal_seller_pays_nothing_until_the_threshold_then_has_the_grace_days_for_the_deposit(): void
    {
        $fees = app(PlatformFeeService::class);
        // Too new for the trusted badge, so the scheduled counts stay about the tier.
        $this->shop->forceFill(['created_at' => '2026-10-01 00:00:00'])->save();
        $this->travelTo('2026-10-20 03:00:00');
        // Completed this month (Vietnam time), 1.9 million: still personal, no fee, no deposit.
        $this->assertSame('0.00', $this->settle('1900000.00', completedAt: '2026-10-05 03:00:00')->commission);
        $this->assertSame($this->counts(), $fees->enforce());
        $this->assertNull($this->shop->fresh()->official_at);
        $this->login($this->seller);
        $this->postJson('/api/v1/seller/deposits', ['amount' => '200000'])->assertConflict();

        // 2 million reached: official from now, deposit due in 7 days. Once only.
        $this->settle('100000.00', completedAt: '2026-10-12 03:00:00');
        $this->assertSame($this->counts(['official' => 1]), $fees->enforce());
        $this->assertSame($this->counts(), $fees->enforce());
        $shop = $this->shop->fresh();
        $this->assertSame('2026-10-20 03:00:00', $shop->official_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-27 03:00:00', $shop->deposit_due_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'entity_id' => $shop->id, 'action' => 'shop.became_official']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'entity_id' => $shop->id, 'action' => 'shop.deposit_requested']);
        $this->assertSame(1, $this->seller->notifications()->where('type', 'SHOP_OFFICIAL')->count());
        $this->assertSame(1, $this->seller->notifications()->where('type', 'DEPOSIT_REQUIRED')->count());
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertOk()->assertJsonPath('data.shop.official', true)->assertJsonPath('data.month_revenue', '2000000.00')
            ->assertJsonPath('data.deposit.shortfall', '200000.00')->assertJsonPath('data.shop.cod_available', true)->assertJsonPath('data.policy.official_threshold', '2000000.00');

        // Within the grace days COD still works; one minute after, ZaloPay only (never locked).
        $this->travelTo('2026-10-27 02:59:00');
        $this->assertSame(0, $fees->enforce()['deposit_blocked']);
        $this->checkout()->assertCreated();
        $this->travelTo('2026-10-27 03:00:00');
        $this->assertSame($this->counts(['deposit_blocked' => 1]), $fees->enforce());
        $this->assertSame($this->counts(), $fees->enforce());
        $this->assertSame(ShopStatus::ACTIVE, $this->shop->fresh()->status);
        $this->assertSame(1, $this->seller->notifications()->where('type', 'DEPOSIT_COD_BLOCKED')->count());
        $this->checkout()->assertConflict()->assertJsonPath('code', 'COD_UNAVAILABLE');

        // Less than the shortfall is refused; the deposit through ZaloPay brings COD back. A repeated callback adds nothing.
        $this->login($this->seller);
        $this->postJson('/api/v1/seller/deposits', ['amount' => '150000'])->assertUnprocessable();
        $payment = $this->deposit('200000.00');
        $this->assertSame(ShopDepositPayment::PAID, $payment->status);
        $this->gatewayCallback($payment)->assertJsonPath('return_code', 2);
        $this->gatewayCallback($payment, ['amount' => 1])->assertJsonPath('return_code', -1);
        $this->assertSame('200000.00', ShopDepositService::balance($this->shop->id));
        $shop = $this->shop->fresh();
        $this->assertNull($shop->deposit_cod_blocked_at);
        $this->assertNull($shop->deposit_due_at);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $shop->id, 'action' => 'shop.deposit_cod_restored']);
        $this->checkout()->assertCreated();
        $this->login($this->seller);
        $this->postJson('/api/v1/seller/deposits', ['amount' => '200000'])->assertConflict();
    }

    public function test_the_fee_applies_to_orders_completed_after_becoming_official_and_after_the_free_months(): void
    {
        $this->shop->forceFill(['official_at' => '2026-03-15 00:00:00'])->save();
        $this->travelTo('2026-10-20 03:00:00');
        // Before becoming official, and in the three free months after: no fee.
        $this->assertSame(['0.0000', '0.00'], [$this->settle('1000000.00', completedAt: '2026-03-14 23:59:59')->commission_rate, $this->settle('1000000.00', completedAt: '2026-03-14 23:59:59')->commission]);
        $this->assertSame('0.00', $this->settle('1000000.00', completedAt: '2026-06-14 23:59:59')->commission);
        $entry = $this->settle('1000000.00', completedAt: '2026-06-15 00:00:00');
        $this->assertSame(['0.0300', '30000.00'], [$entry->commission_rate, $entry->commission]);
        // ZaloPay: withheld at once.
        $online = $this->settle('1000000.00', PaymentMethod::ZALOPAY, completedAt: '2026-10-01 00:00:00');
        $this->assertTrue($online->fee_withheld);
        $this->assertSame(['payout' => '970000.00', 'fee' => '30000.00', 'balance' => '940000.00'], CommissionService::position($this->shop->id));
    }

    public function test_the_due_fee_is_offset_against_the_deposit_then_a_top_up_is_required(): void
    {
        $this->official();
        $fees = app(PlatformFeeService::class);
        $this->travelTo('2026-10-01 03:00:00');
        $this->deposit('200000.00');
        $this->travelTo('2026-10-15 03:00:00');
        $this->settle('1000000.00');
        $this->settle('100000.00', PaymentMethod::ZALOPAY);

        // Covered by deposit + ZaloPay money: no reminder.
        $this->travelTo('2026-11-07 03:00:00');
        $this->assertSame(0, $fees->enforce()['reminded']);
        // On the due day: the deposit pays the fee first, the ZaloPay money stays to be paid out.
        $this->travelTo('2026-11-09 17:00:00');
        $this->assertSame(1, $fees->enforce()['offset']);
        $this->assertSame(0, $fees->enforce()['offset']);
        $this->assertSame('170000.00', ShopDepositService::balance($this->shop->id));
        $this->assertSame(['payout' => '97000.00', 'fee' => '0.00', 'balance' => '97000.00'], CommissionService::position($this->shop->id));
        $offset = ShopDepositEntry::where('type', ShopDepositEntry::OFFSET)->sole();
        $this->assertSame('-30000.00', $offset->amount);
        $this->assertSame('30000.00', SellerLedgerEntry::where('reference', $offset->reference)->sole()->amount);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'action' => 'deposit.offset']);

        // Below the minimum: a top-up within the grace days, or ZaloPay only.
        $shop = $this->shop->fresh();
        $this->assertSame('2026-11-16 17:00:00', $shop->deposit_due_at->format('Y-m-d H:i:s'));
        $this->assertSame(1, $this->seller->notifications()->where('type', 'DEPOSIT_REQUIRED')->count());
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertJsonPath('data.deposit.shortfall', '30000.00')->assertJsonPath('data.deposit.balance', '170000.00');
        $this->travelTo('2026-11-16 17:00:00');
        $this->assertSame(1, $fees->enforce()['deposit_blocked']);
        $this->assertFalse($this->shop->fresh()->codAvailable());
        $this->travelTo('2026-11-17 03:00:00');
        $this->deposit('30000.00');
        $this->assertTrue($this->shop->fresh()->codAvailable());
        $this->assertSame('200000.00', ShopDepositService::balance($this->shop->id));
    }

    public function test_closing_holds_the_deposit_then_refunds_it_less_the_fee_and_reopening_needs_the_debt_paid(): void
    {
        $this->official();
        $fees = app(PlatformFeeService::class);
        $this->travelTo('2026-10-01 03:00:00');
        $this->deposit('200000.00');
        $this->travelTo('2026-10-15 03:00:00');
        $this->settle('1000000.00');
        $listing = Product::factory()->active()->create(['shop_id' => $this->shop->id]);
        // An order still open blocks closing.
        $open = ShopOrder::factory()->create(['shop_id' => $this->shop->id]);
        $this->login($this->seller);
        $this->postJson('/api/v1/seller/shop/close', ['expected_status' => 'ACTIVE', 'reason' => 'Nghỉ bán một thời gian'])->assertConflict()
            ->assertJsonPath('code', 'SHOP_HAS_OPEN_WORK')->assertJsonPath('unfinished.orders', 1);
        $open->forceFill(['status' => ShopOrderStatus::CANCELLED])->save();
        $this->postJson('/api/v1/seller/shop/close', ['expected_status' => 'CLOSED', 'reason' => 'Nghỉ bán một thời gian'])->assertUnprocessable();
        $this->postJson('/api/v1/seller/shop/close', ['expected_status' => 'ACTIVE', 'reason' => 'Nghỉ bán một thời gian'])->assertOk();
        $shop = $this->shop->fresh();
        $this->assertSame(ShopStatus::CLOSED, $shop->status);
        $this->assertSame('2026-10-30 03:00:00', $shop->deposit_refund_due_at->format('Y-m-d H:i:s'));
        $this->assertSame(ProductStatus::HIDDEN, $listing->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->seller->id, 'entity_id' => $shop->id, 'action' => 'shop.closed']);
        $this->getJson('/api/v1/shops/'.$shop->slug)->assertNotFound();
        $this->postJson('/api/v1/seller/shop/close', ['expected_status' => 'ACTIVE', 'reason' => 'Nghỉ bán một thời gian'])->assertConflict();

        // Held 15 days; then the fee still owed (30,000) is offset once and the rest waits for an administrator.
        $this->travelTo('2026-10-30 02:59:00');
        $this->assertSame(0, $fees->enforce()['refunds_due']);
        $this->travelTo('2026-10-30 03:00:00');
        $this->assertSame(1, $fees->enforce()['refunds_due']);
        $this->assertSame(1, $fees->enforce()['refunds_due']);
        $this->assertSame(1, ShopDepositEntry::where('type', ShopDepositEntry::OFFSET)->count());
        $this->assertSame('170000.00', ShopDepositService::balance($this->shop->id));
        $this->assertSame('0.00', CommissionService::position($this->shop->id)['fee']);
        $this->assertSame(1, $this->admin->notifications()->where('type', 'ADMIN_DEPOSIT_REFUND')->count());

        // The administrator refunds exactly the balance, by hand.
        $this->login($this->admin);
        $this->getJson('/api/v1/admin/deposits/refunds')->assertOk()->assertJsonPath('data.0.shop.id', (string) $this->shop->id)->assertJsonPath('data.0.balance', '170000.00');
        $url = '/api/v1/admin/deposits/'.$this->shop->id.'/refund';
        $this->postJson($url, ['amount' => '200000', 'reference' => 'HOAN-1', 'note' => 'Chuyển khoản hoàn ký quỹ'])->assertConflict();
        $this->postJson($url, ['amount' => '170000', 'reference' => 'HOAN-1', 'note' => 'Chuyển khoản hoàn ký quỹ'])->assertCreated()->assertJsonPath('data.balance', '0.00');
        $this->postJson($url, ['amount' => '170000', 'reference' => 'HOAN-2', 'note' => 'Chuyển khoản hoàn ký quỹ'])->assertConflict();
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->admin->id, 'action' => 'deposit.refunded']);
        $this->assertSame(1, $this->seller->notifications()->where('type', 'DEPOSIT_REFUNDED')->count());
        $this->getJson('/api/v1/admin/deposits/refunds')->assertOk()->assertJsonCount(0, 'data');
        $this->login($this->seller);
        $this->postJson('/api/v1/admin/deposits/'.$this->shop->id.'/refund', ['amount' => '1', 'reference' => 'X', 'note' => 'Không được phép'])->assertForbidden();

        // Reopening: the deposit again (an official shop); the fee is already paid.
        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertConflict()->assertJsonPath('code', 'DEPOSIT_REQUIRED');
        $this->deposit('200000.00');
        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertOk()->assertJsonPath('data.status', 'ACTIVE');
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->seller->id, 'action' => 'shop.reopened']);
        $this->assertSame(ProductStatus::HIDDEN, $listing->fresh()->status);
    }

    public function test_a_debt_larger_than_the_deposit_stays_with_the_account_and_blocks_reopening(): void
    {
        $this->official();
        $fees = app(PlatformFeeService::class);
        $this->travelTo('2026-10-01 03:00:00');
        $this->deposit('200000.00');
        $this->settle('10000000.00');
        $this->login($this->seller);
        $this->postJson('/api/v1/seller/shop/close', ['expected_status' => 'ACTIVE', 'reason' => 'Chuyển sang bán nơi khác'])->assertOk();
        $this->travelTo('2026-10-17 03:00:00');
        $this->assertSame(0, $fees->enforce()['refunds_due']);
        // 300,000 owed, 200,000 deposit: 100,000 still owed by the account; nothing to refund.
        $this->assertSame('0.00', ShopDepositService::balance($this->shop->id));
        $this->assertSame('100000.00', CommissionService::position($this->shop->id)['fee']);
        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertConflict()->assertJsonPath('code', 'FEE_DEBT')->assertJsonPath('fee_owed', '100000.00');
        $this->pay($this->shop, '100000.00', 'CK-NO');
        $this->login($this->seller);
        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertConflict()->assertJsonPath('code', 'DEPOSIT_REQUIRED');
        $this->deposit('200000.00');
        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertOk();
        // A personal seller with nothing owed reopens at once.
        $personal = Shop::factory()->create(['status' => ShopStatus::CLOSED, 'closed_at' => now()]);
        $this->login($personal->owner);
        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertOk();
    }

    public function test_a_due_cod_fee_is_offset_against_zalopay_money_not_yet_paid_out(): void
    {
        $this->official();
        // Too new for the trusted badge in these periods.
        $this->shop->forceFill(['created_at' => '2026-10-01 00:00:00'])->save();
        $fees = app(PlatformFeeService::class);
        $this->travelTo('2026-10-15 03:00:00');
        $this->settle('1000000.00');
        $this->settle('10000.00', PaymentMethod::ZALOPAY);
        $this->assertSame(['payout' => '9700.00', 'fee' => '30000.00', 'balance' => '-20300.00'], CommissionService::position($this->shop->id));

        // The reminder asks only for what the ZaloPay money will not cover.
        $this->travelTo('2026-11-07 03:00:00');
        $this->assertSame($this->counts(['reminded' => 1]), $fees->enforce());
        $this->assertStringContainsString('20.300 ₫', $this->seller->notifications()->where('type', 'FEE_DUE')->first()->data['message']);

        // On the due day (Vietnam time) the fee is offset once: fee paid and payout made, no money moved.
        $this->travelTo('2026-11-09 16:59:00');
        $this->assertSame(0, $fees->offsetDue());
        $this->travelTo('2026-11-09 17:00:00');
        $this->assertSame($this->counts(['offset' => 1]), $fees->enforce());
        $this->assertSame($this->counts(), $fees->enforce());
        $this->assertSame(['9700.00', '-9700.00'], SellerLedgerEntry::where('reference', 'CAN-TRU-202611')->orderBy('id')->pluck('amount')->all());
        $this->assertSame(['payout' => '0.00', 'fee' => '20300.00', 'balance' => '-20300.00'], CommissionService::position($this->shop->id));
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'action' => 'ledger.fee_offset']);
        $this->assertSame(1, $this->seller->notifications()->where('type', 'FEE_OFFSET')->count());

        // ZaloPay money earned later pays the overdue rest too.
        $this->travelTo('2026-11-15 03:00:00');
        $this->settle('10000.00', PaymentMethod::ZALOPAY);
        $this->assertSame($this->counts(['offset' => 1, 'reminded' => 1]), $fees->enforce());
        $this->assertSame('10600.00', PlatformFeeService::overdue($this->shop->id));

        // A fee the ZaloPay money covers in full is never overdue.
        $this->pay($this->shop, '10600.00', 'CK-REST');
        $this->settle('1000000.00');
        $this->settle('2000000.00', PaymentMethod::ZALOPAY);
        $this->travelTo('2026-12-10 03:00:00');
        $this->assertSame(1, $fees->offsetDue());
        $this->travelTo('2026-12-11 03:00:00');
        $this->assertSame('0.00', PlatformFeeService::overdue($this->shop->id));
        $this->assertSame(0, $fees->enforce()['reminded']);
    }

    public function test_an_owner_who_owes_the_fee_cannot_open_another_shop(): void
    {
        $this->official();
        $this->settle('1000000.00');
        $this->actingAs($this->seller, 'web');
        $this->postJson('/api/v1/shops', ['name' => 'Gian Hang Moi'])->assertConflict();
        // Not even once the shop is gone: the debt stays with the account.
        $this->shop->delete();
        Auth::forgetGuards();
        $this->actingAs($this->seller->fresh(), 'web');
        $this->postJson('/api/v1/shops', ['name' => 'Gian Hang Moi'])->assertConflict();
        $this->assertSame('30000.00', CommissionService::position($this->shop->id)['fee']);
    }

    public function test_the_trusted_badge_needs_the_last_periods_paid_on_time(): void
    {
        $this->official();
        $fees = app(PlatformFeeService::class);
        $this->shop->forceFill(['created_at' => '2026-08-01 00:00:00'])->save();
        $late = Shop::factory()->official()->create(['status' => ShopStatus::ACTIVE, 'created_at' => '2026-08-01 00:00:00']);
        $quiet = Shop::factory()->create(['status' => ShopStatus::ACTIVE, 'created_at' => '2026-08-01 00:00:00']);
        $young = Shop::factory()->create(['status' => ShopStatus::ACTIVE, 'created_at' => '2026-10-20 00:00:00']);

        $this->travelTo('2026-09-15 03:00:00');
        $this->settle('1000000.00');
        $this->settle('1000000.00', shop: $late);
        $this->travelTo('2026-10-05 03:00:00');
        $this->pay($this->shop, '30000.00', 'CK-9A');
        $this->pay($late, '30000.00', 'CK-9B');
        $this->travelTo('2026-10-15 03:00:00');
        $this->settle('500000.00');
        $this->settle('500000.00', shop: $late);
        // 23:59 on 10 November in Vietnam is in time, 00:00 on the 11th is not.
        $this->travelTo('2026-11-10 16:59:00');
        $this->pay($this->shop, '15000.00', 'CK-10A');
        $this->travelTo('2026-11-10 17:00:00');
        $this->pay($late, '15000.00', 'CK-10B');

        // Periods: September and October. A period without any fee counts; a shop too new for both does not.
        $this->travelTo('2026-11-15 03:00:00');
        $this->assertSame(2, $fees->refreshTrust());
        $this->assertSame([true, false, true, false], [$this->shop->fresh()->trusted_at !== null, $late->fresh()->trusted_at !== null, $quiet->fresh()->trusted_at !== null, $young->fresh()->trusted_at !== null]);
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertOk()->assertJsonPath('data.is_trusted', true);
        $this->getJson('/api/v1/shops/'.$late->slug)->assertOk()->assertJsonPath('data.is_trusted', false);
        Product::factory()->create(['shop_id' => $this->shop->id, 'status' => ProductStatus::ACTIVE]);
        $this->getJson('/api/v1/products')->assertOk()->assertJsonPath('data.0.shop.is_trusted', true);

        // A November fee unpaid by 10 December takes the badge away.
        $this->travelTo('2026-11-20 03:00:00');
        $this->settle('1000000.00');
        $this->travelTo('2026-12-11 03:00:00');
        $this->assertSame($this->counts(['reminded' => 1, 'trusted' => 2]), $fees->enforce());
        // Periods now: October and November. The late October payment still counts against the other shop.
        $this->assertSame([false, false, true, true], [$this->shop->fresh()->trusted_at !== null, $late->fresh()->trusted_at !== null, $quiet->fresh()->trusted_at !== null, $young->fresh()->trusted_at !== null]);
    }
}
