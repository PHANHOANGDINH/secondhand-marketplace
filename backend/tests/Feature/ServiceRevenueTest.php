<?php

namespace Tests\Feature;

use App\Enums\ShopStatus;
use App\Models\ListingBoost;
use App\Models\Product;
use App\Models\ServicePackage;
use App\Models\ServicePayment;
use App\Models\ServicePurchase;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** What the platform earns: listing services, by package, by Vietnam day and month. */
class ServiceRevenueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function purchase(string $code, Shop $shop, string $paidAt, string $status = ServicePurchase::PAID): ServicePurchase
    {
        static $number = 0;
        $number++;
        $package = ServicePackage::where('code', $code)->firstOrFail();
        $pending = $status === ServicePurchase::PENDING;
        // paid_at is set only by the payment confirmation (forceFill), as in ServicePurchaseService.
        $payment = (new ServicePayment)->forceFill(['user_id' => $shop->owner_id, 'amount' => $package->price, 'status' => $pending ? 'PENDING' : 'PAID', 'transaction_reference' => 'test-'.$number, 'gateway_app_id' => 1, 'gateway_app_time' => 1,
            'paid_at' => $pending ? null : $paidAt, 'expires_at' => now()]);
        $payment->save();
        $product = $package->type->forListing() ? Product::factory()->create(['shop_id' => $shop->id]) : null;

        return ServicePurchase::create(['user_id' => $shop->owner_id, 'shop_id' => $shop->id, 'service_package_id' => $package->id, 'product_id' => $product?->id, 'amount' => $package->price, 'payment_id' => $payment->id, 'status' => $status, 'snapshot' => $package->snapshot()]);
    }

    public function test_the_report_counts_paid_services_by_package_and_vietnam_day(): void
    {
        $this->travelTo('2026-12-20 05:00:00');
        [$one, $two] = Shop::factory()->count(2)->create(['status' => ShopStatus::ACTIVE]);
        Shop::factory()->count(2)->create(['status' => ShopStatus::ACTIVE]);
        $bump = $this->purchase('BUMP_1', $one, '2026-12-05 16:59:59');
        $this->purchase('BUMP_1', $one, '2026-12-05 17:00:00');
        $this->purchase('PRO_30', $one, '2026-12-10 03:00:00');
        $this->purchase('BUMP_3', $two, '2026-12-10 03:00:00', ServicePurchase::REFUNDED);
        $this->purchase('BUMP_3', $two, '2026-12-10 03:00:00', ServicePurchase::PENDING);
        // 1 December in Vietnam is still November in UTC.
        $this->purchase('PRIORITY_3', $one, '2026-11-30 17:00:00');
        $this->purchase('PRIORITY_7', $two, '2026-11-30 16:59:59');
        ListingBoost::create(['product_id' => $bump->product_id, 'shop_id' => $one->id, 'service_package_id' => $bump->service_package_id, 'service_purchase_id' => $bump->id, 'type' => 'BUMP', 'status' => ListingBoost::EXPIRED, 'starts_at' => now(), 'remaining_bumps' => 0]);
        // A price or name changed later does not rewrite what was earned.
        ServicePackage::where('code', 'BUMP_1')->firstOrFail()->update(['price' => '99000.00', 'name' => 'Tên khác']);

        $this->actingAs(User::factory()->create(['role' => 'ADMIN']), 'web');
        $data = $this->getJson('/api/v1/admin/finance?month=2026-12')->assertOk()->json('data.services');
        $this->assertSame(['249000.00', 4], [$data['revenue'], $data['purchases']]);
        $this->assertSame([['PRO_30', '199000.00', 1], ['PRIORITY_3', '30000.00', 1], ['BUMP_1', '20000.00', 2]], array_map(fn (array $row): array => [$row['code'], $row['revenue'], $row['count']], $data['packages']));
        $this->assertNotSame('Tên khác', collect($data['packages'])->firstWhere('code', 'BUMP_1')['name']);
        $days = array_column($data['days'], 'revenue', 'period');
        $this->assertCount(31, $days);
        $this->assertSame(['30000.00', '10000.00', '10000.00', '199000.00', '0.00'], [$days['2026-12-01'], $days['2026-12-05'], $days['2026-12-06'], $days['2026-12-10'], $days['2026-12-31']]);
        $months = array_column($data['months'], 'revenue', 'period');
        $this->assertSame(['2026-01', '60000.00', '249000.00'], [array_key_first($months), $months['2026-11'], $months['2026-12']]);
        $this->assertSame([1, 1, 4, '25.0'], [$data['bumped_listings'], $data['buyers'], $data['sellers'], $data['buyer_share']]);
        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonPath('data.service_revenue_month', '249000.00')->assertJsonCount(12, 'data.service_revenue_series');

        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs(User::factory()->create(), 'web');
        $this->getJson('/api/v1/admin/finance')->assertForbidden();
    }
}
