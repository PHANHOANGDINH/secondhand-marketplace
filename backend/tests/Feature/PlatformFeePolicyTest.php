<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\PlatformFeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** Phí lũy tiến theo tháng, miễn phí gian hàng mới, cấn trừ phí đến hạn và huy hiệu uy tín. */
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
        config(['marketplace.platform_fee_rate' => '0.03', 'marketplace.fee_free_monthly_threshold' => '2000000', 'marketplace.fee_new_shop_free_months' => 3,
            'marketplace.fee_overdue_steps' => '0,7,15,30', 'marketplace.trusted_shop_periods' => 2]);
        $this->seller = User::factory()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE, 'created_at' => '2026-01-01 00:00:00']);
        $this->admin = User::factory()->admin()->create();
    }

    /** A shop order completed past its return window, settled now. */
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
        return [...['offset' => 0, 'reminded' => 0, 'blocked' => 0, 'hidden' => 0, 'locked' => 0, 'trusted' => 0], ...$counts];
    }

    public function test_only_the_part_of_monthly_revenue_above_the_free_threshold_pays_the_fee(): void
    {
        $this->travelTo('2026-10-15 03:00:00');
        $below = $this->settle('1500000.00');
        $this->assertSame(['0.0300', '0.00'], [$below->commission_rate, $below->commission]);
        // Exactly at the threshold: still free.
        $this->assertSame('0.00', $this->settle('500000.00')->commission);
        // Above it: the whole order pays.
        $this->assertSame('30000.00', $this->settle('1000000.00')->commission);

        // A new month starts again from zero; an order across the threshold pays only on the part above it.
        $this->travelTo('2026-11-03 03:00:00');
        $this->assertSame('0.00', $this->settle('1800000.00')->commission);
        $across = $this->settle('400000.00');
        $this->assertSame(['6000.00', '-6000.00'], [$across->commission, $across->amount]);

        // Months follow Vietnam time: 00:30 on 1 December there is still 30 November in UTC.
        $this->travelTo('2026-11-30 17:30:00');
        $this->assertSame('0.00', $this->settle('1000000.00')->commission);
        $this->assertSame('36000.00', CommissionService::position($this->shop->id)['fee']);
    }

    public function test_a_new_shop_pays_no_fee_on_orders_completed_in_its_first_months(): void
    {
        config(['marketplace.fee_free_monthly_threshold' => '0']);
        $this->shop->forceFill(['created_at' => '2026-07-15 03:00:00'])->save();
        $this->travelTo('2026-10-20 03:00:00');

        $free = $this->settle('1000000.00', completedAt: '2026-10-10 03:00:00');
        $this->assertSame(['0.0000', '0.00', '0.00'], [$free->commission_rate, $free->commission, $free->amount]);
        $online = $this->settle('1000000.00', PaymentMethod::ZALOPAY, completedAt: '2026-10-14 03:00:00');
        $this->assertSame(['0.00', '1000000.00'], [$online->commission, $online->amount]);
        $this->assertSame('30000.00', $this->settle('1000000.00', completedAt: '2026-10-16 03:00:00')->commission);

        $this->actingAs($this->seller, 'web');
        $this->getJson('/api/v1/seller/finance')->assertOk()->assertJsonPath('data.policy.new_shop_free_months', 3)
            ->assertJsonPath('data.policy.free_monthly_threshold', '0.00')->assertJsonPath('data.policy.new_shop_free_until', '2026-10-15T03:00:00.000000Z');
    }

    public function test_a_due_cod_fee_is_offset_against_zalopay_money_not_yet_paid_out(): void
    {
        config(['marketplace.fee_free_monthly_threshold' => '0', 'marketplace.fee_new_shop_free_months' => 0]);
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
        config(['marketplace.fee_free_monthly_threshold' => '0', 'marketplace.fee_new_shop_free_months' => 0]);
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
        config(['marketplace.fee_free_monthly_threshold' => '0', 'marketplace.fee_new_shop_free_months' => 0]);
        $fees = app(PlatformFeeService::class);
        $this->shop->forceFill(['created_at' => '2026-08-01 00:00:00'])->save();
        $late = Shop::factory()->create(['status' => ShopStatus::ACTIVE, 'created_at' => '2026-08-01 00:00:00']);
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
