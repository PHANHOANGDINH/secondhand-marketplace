<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Models\Address;
use App\Models\AuditLog;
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
use App\Services\AssistantNudgeService;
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
 * Hai hạng người bán, ký quỹ trả trước, trừ phí dần, đóng/mở lại gian hàng và huy hiệu uy tín.
 *
 * Personal sellers pay nothing; reaching the monthly threshold makes a shop official: a deposit within the grace
 * days, from which each later order's fee is taken. Below the low mark the platform tops it up from the shop's
 * ZaloPay money; if that is not enough the seller tops it up within the grace days, or the shop takes no new orders.
 * A closed shop's deposit is held, then what is left refunded.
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
            'marketplace.shop_deposit_low' => '50000', 'marketplace.shop_deposit_grace_days' => 7, 'marketplace.shop_deposit_refund_hold_days' => 15,
            'marketplace.trusted_shop_periods' => 3,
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

    /** The shop, official long ago: the rate on every order. */
    private function official(): void
    {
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

    private function counts(array $counts = []): array
    {
        return [...['released' => 0, 'official' => 0, 'charged' => 0, 'deposit_blocked' => 0, 'refunds_due' => 0, 'trusted' => 0], ...$counts];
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
            ->assertJsonPath('data.deposit.shortfall', '200000.00')->assertJsonPath('data.shop.taking_orders', true)->assertJsonPath('data.policy.official_threshold', '2000000.00')
            ->assertJsonPath('data.policy.deposit_low', '50000.00');

        // Within the grace days orders still come; one minute after, no new order at all (never locked).
        $this->travelTo('2026-10-27 02:59:00');
        $this->assertSame(0, $fees->enforce()['deposit_blocked']);
        $this->checkout()->assertCreated();
        $this->travelTo('2026-10-27 03:00:00');
        $this->assertSame($this->counts(['deposit_blocked' => 1]), $fees->enforce());
        $this->assertSame($this->counts(), $fees->enforce());
        $this->assertSame(ShopStatus::ACTIVE, $this->shop->fresh()->status);
        $this->assertSame(1, $this->seller->notifications()->where('type', 'DEPOSIT_ORDERS_BLOCKED')->count());
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'entity_id' => $this->shop->id, 'action' => 'shop.deposit_orders_blocked']);
        $this->checkout()->assertConflict()->assertJsonPath('code', 'SHOP_NOT_TAKING_ORDERS');
        $this->checkout('ZALOPAY')->assertConflict()->assertJsonPath('code', 'SHOP_NOT_TAKING_ORDERS');
        // Its products stay on show; Passi does not offer it.
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertOk();
        $this->assertFalse(AssistantNudgeService::promotable($this->shop->id));

        // Less than the shortfall is refused; the deposit through ZaloPay brings the orders back. A repeated callback adds nothing.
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
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $shop->id, 'action' => 'shop.deposit_orders_restored']);
        $this->checkout()->assertCreated();
        $this->login($this->seller);
        $this->postJson('/api/v1/seller/deposits', ['amount' => '200000'])->assertConflict();
    }

    public function test_the_fee_applies_to_orders_completed_after_becoming_official_and_is_taken_from_the_deposit(): void
    {
        $this->shop->forceFill(['official_at' => '2026-03-15 00:00:00'])->save();
        $this->travelTo('2026-10-20 03:00:00');
        $this->deposit('200000.00');
        // Before becoming official: no fee. From then on (no free months): the rate, out of the deposit at once.
        $before = $this->settle('1000000.00', completedAt: '2026-03-14 23:59:59');
        $this->assertSame(['0.0000', '0.00'], [$before->commission_rate, $before->commission]);
        $entry = $this->settle('1000000.00', completedAt: '2026-03-15 00:00:00');
        $this->assertSame(['0.0300', '30000.00'], [$entry->commission_rate, $entry->commission]);
        $this->assertSame('170000.00', ShopDepositService::balance($this->shop->id));
        $offset = ShopDepositEntry::where('type', ShopDepositEntry::OFFSET)->sole();
        $this->assertSame(['-30000.00', 'PHI-'.$entry->shop_order_id], [$offset->amount, $offset->reference]);
        $this->assertSame('30000.00', SellerLedgerEntry::where('type', SellerLedgerEntry::PAYMENT)->where('reference', $offset->reference)->sole()->amount);
        // ZaloPay the same way: the platform pays the whole revenue.
        $online = $this->settle('1000000.00', PaymentMethod::ZALOPAY, completedAt: '2026-10-01 00:00:00');
        $this->assertFalse($online->fee_withheld);
        $this->assertSame(['payout' => '1000000.00', 'fee' => '0.00', 'balance' => '1000000.00'], CommissionService::position($this->shop->id));
        $this->assertSame('140000.00', ShopDepositService::balance($this->shop->id));
        // Above the low mark: nothing to top up yet.
        $this->assertNull($this->shop->fresh()->deposit_due_at);
    }

    public function test_below_the_low_mark_zalopay_money_tops_the_deposit_up_else_the_seller_must_within_the_grace_days(): void
    {
        $this->official();
        $fees = app(PlatformFeeService::class);
        $this->travelTo('2026-10-01 03:00:00');
        $this->deposit('200000.00');
        $this->travelTo('2026-10-15 03:00:00');
        // 150,000: down to exactly the low mark, still fine.
        $this->settle('5000000.00');
        $this->assertSame('50000.00', ShopDepositService::balance($this->shop->id));
        $this->assertNull($this->shop->fresh()->deposit_due_at);
        // 30,000 more: 20,000 left and no ZaloPay money to top it up: back to 200,000 within 7 days.
        $this->settle('1000000.00');
        $this->assertSame('20000.00', ShopDepositService::balance($this->shop->id));
        $shop = $this->shop->fresh();
        $this->assertSame('2026-10-22 03:00:00', $shop->deposit_due_at->format('Y-m-d H:i:s'));
        $this->assertSame(1, $this->seller->notifications()->where('type', 'DEPOSIT_REQUIRED')->count());
        $this->assertStringContainsString('180.000 ₫', $this->seller->notifications()->where('type', 'DEPOSIT_REQUIRED')->sole()->data['message']);

        // A ZaloPay order: its fee (3,000) is taken, then its money tops the deposit up (no money leaves the platform).
        $this->settle('100000.00', PaymentMethod::ZALOPAY);
        $this->assertSame('117000.00', ShopDepositService::balance($this->shop->id));
        $transfer = ShopDepositEntry::where('type', ShopDepositEntry::TRANSFER)->sole();
        $this->assertSame('100000.00', $transfer->amount);
        $this->assertSame('-100000.00', SellerLedgerEntry::where('reference', $transfer->reference)->sole()->amount);
        $this->assertSame(['payout' => '0.00', 'fee' => '0.00', 'balance' => '0.00'], CommissionService::position($this->shop->id));
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'action' => 'deposit.topped_from_payout']);
        $this->assertSame(1, $this->seller->notifications()->where('type', 'DEPOSIT_TRANSFER')->count());
        // Still short of 200,000: the deadline stands.
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertJsonPath('data.deposit.shortfall', '83000.00')->assertJsonPath('data.deposit.balance', '117000.00')
            ->assertJsonPath('data.deposit.entries.0.type', 'TRANSFER')->assertJsonPath('data.deposit.entries.0.balance_after', '117000.00');
        $this->travelTo('2026-10-22 03:00:00');
        $this->assertSame(1, $fees->enforce()['deposit_blocked']);
        $this->assertNotNull($this->shop->fresh()->deposit_cod_blocked_at);
        $this->checkout('ZALOPAY')->assertConflict()->assertJsonPath('code', 'SHOP_NOT_TAKING_ORDERS');
        $this->travelTo('2026-10-23 03:00:00');
        $this->deposit('83000.00');
        $this->assertSame('200000.00', ShopDepositService::balance($this->shop->id));
        $this->assertNull($this->shop->fresh()->deposit_cod_blocked_at);
        $this->checkout()->assertCreated();
    }

    public function test_closing_holds_the_deposit_then_refunds_what_is_left_and_reopening_needs_the_deposit(): void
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

        // Held 15 days; the fee was taken at settlement, so 170,000 waits for an administrator.
        $this->travelTo('2026-10-30 02:59:00');
        $this->assertSame(0, $fees->enforce()['refunds_due']);
        $this->travelTo('2026-10-30 03:00:00');
        $this->assertSame(1, $fees->enforce()['refunds_due']);
        $this->assertSame(1, $fees->enforce()['refunds_due']);
        $this->assertSame(1, ShopDepositEntry::where('type', ShopDepositEntry::OFFSET)->count());
        $this->assertSame('170000.00', ShopDepositService::balance($this->shop->id));
        $this->assertSame(1, $this->admin->notifications()->where('type', 'ADMIN_DEPOSIT_REFUND')->count());

        // The administrator refunds exactly the balance, by hand.
        $this->login($this->admin);
        $this->getJson('/api/v1/admin/deposits/refunds')->assertOk()->assertJsonPath('data.0.shop.id', (string) $this->shop->id)->assertJsonPath('data.0.balance', '170000.00')
            ->assertJsonMissingPath('data.0.fee_owed');
        $url = '/api/v1/admin/deposits/'.$this->shop->id.'/refund';
        $this->postJson($url, ['amount' => '200000', 'reference' => 'HOAN-1', 'note' => 'Chuyển khoản hoàn ký quỹ'])->assertConflict();
        $this->postJson($url, ['amount' => '170000', 'reference' => 'HOAN-1', 'note' => 'Chuyển khoản hoàn ký quỹ'])->assertCreated()->assertJsonPath('data.balance', '0.00');
        $this->postJson($url, ['amount' => '170000', 'reference' => 'HOAN-2', 'note' => 'Chuyển khoản hoàn ký quỹ'])->assertConflict();
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->admin->id, 'action' => 'deposit.refunded']);
        $this->assertSame(1, $this->seller->notifications()->where('type', 'DEPOSIT_REFUNDED')->count());
        $this->getJson('/api/v1/admin/deposits/refunds')->assertOk()->assertJsonCount(0, 'data');
        $this->login($this->seller);
        $this->postJson('/api/v1/admin/deposits/'.$this->shop->id.'/refund', ['amount' => '1', 'reference' => 'X', 'note' => 'Không được phép'])->assertForbidden();

        // Reopening an official shop: the deposit again.
        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertConflict()->assertJsonPath('code', 'DEPOSIT_REQUIRED');
        $this->deposit('200000.00');
        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertOk()->assertJsonPath('data.status', 'ACTIVE');
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->seller->id, 'action' => 'shop.reopened']);
        $this->assertSame(ProductStatus::HIDDEN, $listing->fresh()->status);
    }

    public function test_a_fee_larger_than_the_deposit_takes_it_below_zero_until_zalopay_money_or_a_top_up_covers_it(): void
    {
        $this->official();
        $fees = app(PlatformFeeService::class);
        $this->travelTo('2026-10-01 03:00:00');
        $this->deposit('200000.00');
        // 300,000 from 200,000: −100,000, never a debt in the ledger.
        $this->settle('10000000.00');
        $this->assertSame('-100000.00', ShopDepositService::balance($this->shop->id));
        $this->assertSame('0.00', CommissionService::position($this->shop->id)['fee']);
        // A ZaloPay order's money covers part of it.
        $this->settle('50000.00', PaymentMethod::ZALOPAY);
        $this->assertSame('-51500.00', ShopDepositService::balance($this->shop->id));
        $this->assertSame('0.00', CommissionService::position($this->shop->id)['payout']);
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertJsonPath('data.deposit.shortfall', '251500.00');
        $this->postJson('/api/v1/seller/shop/close', ['expected_status' => 'ACTIVE', 'reason' => 'Chuyển sang bán nơi khác'])->assertOk();
        // Held, then nothing to refund.
        $this->travelTo('2026-10-17 03:00:00');
        $this->assertSame(0, $fees->enforce()['refunds_due']);
        // Reopening needs the deposit back at 200,000.
        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertConflict()->assertJsonPath('code', 'DEPOSIT_REQUIRED')->assertJsonPath('deposit_missing', '251500.00');
        $this->deposit('251500.00');
        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertOk();
        $this->assertSame('200000.00', ShopDepositService::balance($this->shop->id));
        // A personal seller reopens at once.
        $personal = Shop::factory()->create(['status' => ShopStatus::CLOSED, 'closed_at' => now()]);
        $this->login($personal->owner);
        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertOk();
    }

    public function test_an_owner_keeps_one_shop_even_once_it_is_deleted(): void
    {
        $this->actingAs($this->seller, 'web');
        $this->postJson('/api/v1/shops', ['name' => 'Gian Hang Moi'])->assertConflict();
        $this->shop->delete();
        Auth::forgetGuards();
        $this->actingAs($this->seller->fresh(), 'web');
        $this->postJson('/api/v1/shops', ['name' => 'Gian Hang Moi'])->assertConflict();
    }

    public function test_the_trusted_badge_needs_three_months_without_an_overdue_top_up(): void
    {
        $fees = app(PlatformFeeService::class);
        $this->travelTo('2026-11-15 03:00:00');
        $this->shop->forceFill(['created_at' => '2026-08-01 00:00:00'])->save();
        $late = Shop::factory()->official()->create(['status' => ShopStatus::ACTIVE, 'created_at' => '2026-08-01 00:00:00']);
        $longAgo = Shop::factory()->official()->create(['status' => ShopStatus::ACTIVE, 'created_at' => '2026-01-01 00:00:00']);
        $blocked = Shop::factory()->official()->create(['status' => ShopStatus::ACTIVE, 'created_at' => '2026-01-01 00:00:00', 'deposit_cod_blocked_at' => now()]);
        $young = Shop::factory()->create(['status' => ShopStatus::ACTIVE, 'created_at' => '2026-10-20 00:00:00']);
        // A top-up gone overdue on 1 October (within the three months), one in July (before them).
        AuditLog::create(['entity_type' => 'shops', 'entity_id' => $late->id, 'action' => 'shop.deposit_orders_blocked', 'request_id' => (string) Str::uuid(), 'created_at' => '2026-10-01 03:00:00']);
        AuditLog::create(['entity_type' => 'shops', 'entity_id' => $longAgo->id, 'action' => 'shop.deposit_cod_blocked', 'request_id' => (string) Str::uuid(), 'created_at' => '2026-07-01 03:00:00']);

        $this->assertSame(2, $fees->refreshTrust());
        $trusted = fn (): array => array_map(fn (Shop $shop): bool => $shop->fresh()->trusted_at !== null, [$this->shop, $late, $longAgo, $blocked, $young]);
        $this->assertSame([true, false, true, false, false], $trusted());
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertOk()->assertJsonPath('data.is_trusted', true);
        $this->getJson('/api/v1/shops/'.$late->slug)->assertOk()->assertJsonPath('data.is_trusted', false);
        Product::factory()->create(['shop_id' => $this->shop->id, 'status' => ProductStatus::ACTIVE]);
        $this->getJson('/api/v1/products')->assertOk()->assertJsonPath('data.0.shop.is_trusted', true);

        // Three months on, the October lapse no longer counts and the young shop is old enough.
        $this->travelTo('2027-01-21 03:00:00');
        $this->assertSame(4, $fees->enforce()['trusted']);
        $this->assertSame([true, true, true, false, true], $trusted());
    }
}
