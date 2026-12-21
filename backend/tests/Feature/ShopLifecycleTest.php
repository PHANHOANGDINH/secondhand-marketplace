<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Enums\ReviewStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopAppeal;
use App\Models\ShopOrder;
use App\Models\ShopReview;
use App\Models\ShopSanction;
use App\Models\User;
use App\Services\TrustedShopService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** One shop per owner, closing and reopening it, and the trusted badge. */
class ShopLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['marketplace.trusted_shop' => ['orders' => 5, 'rating' => '4.5', 'reviews' => 2, 'open_days' => 30, 'clean_days' => 90]]);
        $this->seller = User::factory()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE, 'created_at' => '2026-01-01 00:00:00']);
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    public function test_a_seller_closes_the_shop_once_nothing_is_open_and_reopens_it_free(): void
    {
        $listing = Product::factory()->active()->create(['shop_id' => $this->shop->id]);
        $open = ShopOrder::factory()->create(['shop_id' => $this->shop->id]);
        $this->login($this->seller);
        $close = ['expected_status' => 'ACTIVE', 'reason' => 'Nghỉ bán một thời gian'];
        $this->postJson('/api/v1/seller/shop/close', $close)->assertConflict()->assertJsonPath('code', 'SHOP_HAS_OPEN_WORK')->assertJsonPath('unfinished.orders', 1);
        $open->forceFill(['status' => ShopOrderStatus::CANCELLED])->save();
        $this->postJson('/api/v1/seller/shop/close', [...$close, 'expected_status' => 'CLOSED'])->assertUnprocessable();
        $this->postJson('/api/v1/seller/shop/close', $close)->assertOk();
        $this->assertSame(ShopStatus::CLOSED, $this->shop->fresh()->status);
        $this->assertSame(ProductStatus::HIDDEN, $listing->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->seller->id, 'entity_id' => $this->shop->id, 'action' => 'shop.closed']);
        $this->assertStringNotContainsString('ý quỹ', $this->seller->notifications()->where('type', 'SHOP_CLOSED')->sole()->data['message']);
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertNotFound();
        $this->postJson('/api/v1/seller/shop/close', $close)->assertConflict();

        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertOk()->assertJsonPath('data.status', 'ACTIVE');
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->seller->id, 'action' => 'shop.reopened']);
        $this->assertSame(ProductStatus::HIDDEN, $listing->fresh()->status);
        $this->postJson('/api/v1/seller/shop/reopen', ['expected_status' => 'CLOSED'])->assertConflict();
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

    /** A shop with this many completed orders and these shop review ratings. */
    private function shopWith(int $orders, array $ratings, array $data = []): Shop
    {
        $shop = Shop::factory()->create(['status' => ShopStatus::ACTIVE, 'created_at' => '2026-01-01 00:00:00', ...$data]);
        ShopOrder::factory()->count($orders)->create(['shop_id' => $shop->id])->each(fn (ShopOrder $part) => $part->forceFill(['status' => ShopOrderStatus::COMPLETED, 'completed_at' => now()])->save());
        foreach ($ratings as $rating) {
            ShopReview::factory()->create(['shop_id' => $shop->id, 'rating' => $rating]);
        }

        return $shop;
    }

    private function trusted(Shop $shop): bool
    {
        return $shop->fresh()->trusted_at !== null;
    }

    public function test_the_trusted_badge_needs_orders_reviews_and_age_and_no_money(): void
    {
        $this->travelTo('2026-11-15 03:00:00');
        $good = $this->shopWith(5, [5, 4]);
        $fewOrders = $this->shopWith(4, [5, 5]);
        $lowRating = $this->shopWith(5, [5, 4, 4]);
        $oneReview = $this->shopWith(5, [5]);
        $young = $this->shopWith(5, [5, 5], ['created_at' => '2026-10-20 00:00:00']);
        $closed = $this->shopWith(5, [5, 5], ['status' => ShopStatus::CLOSED, 'trusted_at' => now()]);
        $hiddenReview = $this->shopWith(5, [5]);
        ShopReview::factory()->create(['shop_id' => $hiddenReview->id, 'rating' => 5, 'status' => ReviewStatus::HIDDEN]);

        $this->artisan('shops:refresh-trust')->expectsOutput('Trusted shops: 1')->assertSuccessful();
        $this->assertTrue($this->trusted($good));
        foreach ([$fewOrders, $lowRating, $oneReview, $young, $closed, $hiddenReview, $this->shop] as $shop) {
            $this->assertFalse($this->trusted($shop));
        }
        $this->getJson('/api/v1/shops/'.$good->slug)->assertOk()->assertJsonPath('data.is_trusted', true);

        // Thirty days open on 19 November; a bad review takes the badge away again.
        $this->travelTo('2026-11-19 03:00:00');
        ShopReview::factory()->create(['shop_id' => $good->id, 'rating' => 1]);
        app(TrustedShopService::class)->refresh();
        $this->assertSame([true, false], [$this->trusted($young), $this->trusted($good)]);
    }

    public function test_a_sanction_in_the_last_ninety_days_keeps_the_badge_away_unless_an_appeal_overturned_it(): void
    {
        $this->travelTo('2026-11-15 03:00:00');
        $admin = User::factory()->admin()->create();
        $sanction = fn (Shop $shop, string $type, string $from, ?string $to = null): ShopSanction => ShopSanction::create(['shop_id' => $shop->id, 'type' => $type, 'reason' => 'Vi phạm', 'starts_at' => $from, 'ends_at' => $to, 'created_by' => $admin->id]);
        $warned = $this->shopWith(5, [5, 5]);
        $sanction($warned, 'WARNING', '2026-10-01 00:00:00');
        $longAgo = $this->shopWith(5, [5, 5]);
        $sanction($longAgo, 'WARNING', '2026-08-01 00:00:00');
        $sanction($longAgo, 'HIDE', '2026-07-01 00:00:00', '2026-08-10 00:00:00');
        $ended = $this->shopWith(5, [5, 5]);
        $sanction($ended, 'DEMOTE', '2026-07-01 00:00:00', '2026-09-01 00:00:00');
        $overturned = $this->shopWith(5, [5, 5]);
        $row = $sanction($overturned, 'HIDE', '2026-11-01 00:00:00', '2026-12-01 00:00:00');
        $row->forceFill(['lifted_at' => now(), 'lifted_by' => $admin->id, 'lift_reason' => 'Chấp nhận kháng nghị'])->save();
        ShopAppeal::create(['shop_id' => $overturned->id, 'owner_id' => $overturned->owner_id, 'sanction_id' => $row->id, 'status' => 'APPROVED', 'message' => 'Đã xử lý']);

        app(TrustedShopService::class)->refresh();
        $this->assertSame([false, true, false, true], array_map($this->trusted(...), [$warned, $longAgo, $ended, $overturned]));
    }
}
