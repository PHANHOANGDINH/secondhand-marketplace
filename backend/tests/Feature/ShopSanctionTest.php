<?php

namespace Tests\Feature;

use App\Enums\ShopStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Report;
use App\Models\ReturnRequest;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\ShopReview;
use App\Models\ShopSanction;
use App\Models\User;
use App\Services\AssistantNudgeService;
use App\Services\OrderLocks;
use App\Services\ProductQuery;
use App\Services\TrustedShopService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Reports about a shop, with the reporter's order and photos; an administrator decides a sanction. */
class ShopSanctionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $buyer;

    private User $admin;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        Storage::fake('local');
        $this->owner = User::factory()->create();
        $this->buyer = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->owner->id, 'status' => ShopStatus::ACTIVE, 'created_at' => now()->subYear()]);
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function order(User $buyer, ?Shop $shop = null): ShopOrder
    {
        $order = Order::factory()->create(['buyer_id' => $buyer->id]);

        return ShopOrder::factory()->create(['order_id' => $order->id, 'shop_id' => ($shop ?? $this->shop)->id]);
    }

    private function report(array $data = [], ?Shop $shop = null): TestResponse
    {
        return $this->post('/api/v1/reports', ['target_type' => 'SHOP', 'target_id' => ($shop ?? $this->shop)->id, 'reason' => 'SCAM', 'description' => 'Không hoàn tiền dù đã nhận lại hàng.', ...$data]);
    }

    /** A pending report by the buyer, decided by the administrator. */
    private function decide(string $decision, array $data = []): TestResponse
    {
        $this->login($this->buyer);
        $id = $this->report()->assertCreated()->json('data.id');
        $this->login($this->admin);

        return $this->postJson('/api/v1/admin/reports/'.$id.'/decide', ['expected_status' => 'PENDING', 'decision' => $decision, 'reason' => 'Đã xem tin nhắn và nhật ký đơn.', ...$data]);
    }

    private function lift(): void
    {
        $this->artisan('sanctions:lift')->assertSuccessful();
    }

    public function test_only_a_buyer_of_the_shop_may_attach_an_order_or_a_return(): void
    {
        $mine = $this->order($this->buyer);
        $someoneElses = $this->order(User::factory()->create());
        $elsewhere = $this->order($this->buyer, Shop::factory()->create(['status' => ShopStatus::ACTIVE]));
        $this->login($this->buyer);

        $this->report(['shop_order_id' => $someoneElses->id])->assertUnprocessable()->assertJsonValidationErrors(['shop_order_id']);
        $this->report(['shop_order_id' => $elsewhere->id])->assertUnprocessable()->assertJsonValidationErrors(['shop_order_id']);
        $this->post('/api/v1/reports', ['target_type' => 'PRODUCT', 'target_id' => 1, 'reason' => 'SCAM', 'shop_order_id' => $mine->id])->assertUnprocessable()->assertJsonValidationErrors(['shop_order_id']);
        $this->assertDatabaseCount('reports', 0);

        $item = OrderItem::factory()->create(['shop_order_id' => $mine->id]);
        $return = ReturnRequest::create(['order_item_id' => $item->id, 'shop_order_id' => $mine->id, 'buyer_id' => $this->buyer->id, 'shop_id' => $this->shop->id, 'status' => 'REJECTED',
            'reason' => 'NOT_AS_DESCRIBED', 'description' => 'Hàng bị nứt màn hình.', 'evidence' => [], 'quantity' => 1, 'item_amount' => '100000.00', 'fee_payer' => 'SELLER',
            'fee_amount' => '0.00', 'refund_amount' => '100000.00', 'refund_account' => 'VCB 1', 'respond_by' => now()->addDay()]);
        $id = $this->report(['return_request_id' => $return->id, 'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')]])->assertCreated()
            ->assertJsonPath('data.shop_order_id', (string) $mine->id)->assertJsonPath('data.return_request_id', (string) $return->id)->assertJsonCount(2, 'data.evidence')->json('data.id');
        $this->get('/api/v1/reports/'.$id.'/evidence/1')->assertOk();
        $this->login($this->owner);
        $this->get('/api/v1/reports/'.$id.'/evidence/1')->assertNotFound();
        $this->login($this->admin);
        $this->get('/api/v1/reports/'.$id.'/evidence/0')->assertOk();
        $this->getJson('/api/v1/admin/reports/'.$id.'/context')->assertOk()->assertJsonPath('data.shop.id', (string) $this->shop->id)
            ->assertJsonPath('data.order.id', (string) $mine->id)->assertJsonPath('data.return.id', (string) $return->id);
    }

    public function test_reports_are_limited_per_day_and_after_many_dismissed(): void
    {
        config(['moderation.reports_per_day' => 2, 'moderation.false_reports_limit' => 2]);
        $shops = Shop::factory()->count(3)->create(['status' => ShopStatus::ACTIVE]);
        $this->login($this->buyer);
        $this->report([], $shops[0])->assertCreated();
        $this->report([], $shops[1])->assertCreated();
        $this->report([], $shops[2])->assertStatus(429)->assertJsonPath('code', 'REPORT_DAILY_LIMIT');

        $this->travel(1)->days();
        Report::query()->update(['status' => 'DISMISSED', 'handled_at' => now()]);
        $this->report([], $shops[2])->assertStatus(429)->assertJsonPath('code', 'REPORTS_LIMITED');
        $this->travel(31)->days();
        $this->report([], $shops[2])->assertCreated();
    }

    public function test_a_decision_needs_the_expected_status_a_reason_and_days_where_they_apply(): void
    {
        $this->decide('DEMOTE')->assertUnprocessable()->assertJsonValidationErrors(['days']);
        $id = Report::sole()->id;
        $this->postJson('/api/v1/admin/reports/'.$id.'/decide', ['expected_status' => 'PENDING', 'decision' => 'WARNING', 'reason' => ''])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->postJson('/api/v1/admin/reports/'.$id.'/decide', ['expected_status' => 'PENDING', 'decision' => 'LOCK', 'reason' => 'Lừa đảo', 'days' => 3])->assertUnprocessable()->assertJsonValidationErrors(['days']);
        $this->postJson('/api/v1/admin/reports/'.$id.'/decide', ['expected_status' => 'IN_REVIEW', 'decision' => 'DISMISS', 'reason' => 'Không đủ căn cứ'])->assertConflict();
        // A report about a shop ends with a decision, not a bare status change.
        $this->patchJson('/api/v1/admin/reports/'.$id.'/status', ['expected_status' => 'PENDING', 'status' => 'DISMISSED'])->assertConflict();

        $this->postJson('/api/v1/admin/reports/'.$id.'/decide', ['expected_status' => 'PENDING', 'decision' => 'DISMISS', 'reason' => 'Không đủ căn cứ'])->assertOk()->assertJsonPath('data.status', 'DISMISSED');
        $this->postJson('/api/v1/admin/reports/'.$id.'/decide', ['expected_status' => 'PENDING', 'decision' => 'DISMISS', 'reason' => 'Không đủ căn cứ'])->assertConflict();
        $this->assertDatabaseCount('shop_sanctions', 0);
        $this->assertSame('REPORT_RESULT', $this->buyer->notifications()->sole()->type);
        $this->assertSame('SHOP_REPORT_DISMISSED', $this->owner->notifications()->sole()->type);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'reports', 'entity_id' => $id, 'action' => 'report.decided', 'to_status' => 'DISMISSED']);
    }

    public function test_a_warning_is_recorded_and_told_but_changes_nothing_and_is_not_appealed(): void
    {
        $this->decide('WARNING')->assertOk()->assertJsonPath('data.status', 'RESOLVED');
        $sanction = ShopSanction::sole();
        $this->assertNull($sanction->ends_at);
        $this->assertFalse(Shop::demoted()->whereKey($this->shop->id)->exists());
        $this->assertSame('SHOP_SANCTIONED', $this->owner->notifications()->sole()->type);
        $this->login($this->owner);
        $this->getJson('/api/v1/seller/shop/appeal')->assertJsonPath('data.sanctions.0.type', 'WARNING')->assertJsonPath('data.sanctions.0.can_appeal', false);
        $this->postJson('/api/v1/seller/shop/appeals', ['message' => 'Xin gỡ cảnh cáo này vì chúng tôi đã hoàn tiền đầy đủ.', 'sanction_id' => $sanction->id])->assertConflict();
    }

    public function test_demotion_ranks_the_shop_lower_and_keeps_it_out_of_passi_until_it_ends(): void
    {
        $this->decide('DEMOTE', ['days' => 3])->assertOk();
        $this->assertTrue(Shop::demoted()->whereKey($this->shop->id)->exists());
        $this->assertFalse(AssistantNudgeService::promotable($this->shop->id));
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertOk();

        $this->travel(3 * 24 * 60 + 1)->minutes();
        $this->lift();
        $this->assertFalse(Shop::demoted()->whereKey($this->shop->id)->exists());
        $this->assertNotNull(ShopSanction::sole()->lifted_at);
        $this->assertSame(1, $this->owner->notifications()->where('type', 'SHOP_SANCTION_LIFTED')->count());
    }

    public function test_badge_removal_holds_through_the_trust_refresh_until_it_ends(): void
    {
        config(['marketplace.trusted_shop' => ['orders' => 1, 'rating' => '4.5', 'reviews' => 1, 'open_days' => 30, 'clean_days' => 90]]);
        $this->order($this->buyer)->forceFill(['status' => 'COMPLETED', 'completed_at' => now()])->save();
        ShopReview::factory()->create(['shop_id' => $this->shop->id]);
        app(TrustedShopService::class)->refresh();
        $this->assertNotNull($this->shop->fresh()->trusted_at);
        $this->decide('REMOVE_BADGE', ['days' => 5])->assertOk();
        $this->assertNull($this->shop->fresh()->trusted_at);
        app(TrustedShopService::class)->refresh();
        $this->assertNull($this->shop->fresh()->trusted_at);

        // Lifted when it ends, but the badge comes back only after ninety days without a sanction.
        $this->travel(6)->days();
        $this->lift();
        app(TrustedShopService::class)->refresh();
        $this->assertNull($this->shop->fresh()->trusted_at);
        $this->travel(91)->days();
        app(TrustedShopService::class)->refresh();
        $this->assertNotNull($this->shop->fresh()->trusted_at);
    }

    public function test_hiding_takes_the_shop_and_its_listings_off_the_public_pages_until_it_ends(): void
    {
        $product = Product::factory()->active()->create(['shop_id' => $this->shop->id]);
        $this->decide('HIDE', ['days' => 2])->assertOk();
        $this->assertNotNull($this->shop->fresh()->sanction_hidden_at);
        $this->assertSame(ShopStatus::ACTIVE, $this->shop->fresh()->status);
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertNotFound();
        $this->assertFalse(app(ProductQuery::class)->publicVisible()->whereKey($product->id)->exists());
        // No new orders, and Passi does not invite to it.
        $this->assertFalse(app(OrderLocks::class)->eligible($this->shop->fresh(), $this->owner, app(OrderLocks::class)->categories(), (int) $product->category_id));
        $this->assertFalse(AssistantNudgeService::promotable($this->shop->id));

        $this->travel(2 * 24 * 60 + 1)->minutes();
        $this->lift();
        $this->assertNull($this->shop->fresh()->sanction_hidden_at);
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertOk();
        $this->assertTrue(app(ProductQuery::class)->publicVisible()->whereKey($product->id)->exists());
        $this->assertTrue(app(OrderLocks::class)->eligible($this->shop->fresh(), $this->owner, app(OrderLocks::class)->categories(), (int) $product->category_id));
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'shop_sanctions', 'action' => 'shop.sanction_lifted', 'actor_id' => null]);
    }

    public function test_a_lock_suspends_the_shop_and_one_upheld_appeal_reopens_it(): void
    {
        $this->decide('LOCK')->assertOk();
        $this->assertSame(ShopStatus::SUSPENDED, $this->shop->fresh()->status);
        $sanction = ShopSanction::sole();

        $this->login($this->owner);
        $this->getJson('/api/v1/seller/shop/appeal')->assertJsonPath('data.can_appeal', false)->assertJsonPath('data.sanctions.0.can_appeal', true);
        // The lock is appealed through its sanction, once.
        $this->postJson('/api/v1/seller/shop/appeals', ['message' => 'Chúng tôi đã hoàn tiền cho người mua, xin xem lại.'])->assertConflict();
        $appeal = $this->postJson('/api/v1/seller/shop/appeals', ['message' => 'Chúng tôi đã hoàn tiền cho người mua, xin xem lại.', 'sanction_id' => $sanction->id])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/seller/shop/appeals', ['message' => 'Gửi lại lần nữa để được xem xét sớm hơn ạ.', 'sanction_id' => $sanction->id])->assertConflict();

        $this->login($this->admin);
        $this->getJson('/api/v1/admin/shop-appeals')->assertJsonPath('data.0.sanction.type', 'LOCK');
        $this->postJson('/api/v1/admin/shop-appeals/'.$appeal.'/decide', ['expected_status' => 'PENDING', 'decision' => 'APPROVED', 'reason' => 'Đã có chứng từ hoàn tiền'])->assertOk();
        $this->assertSame(ShopStatus::ACTIVE, $this->shop->fresh()->status);
        $this->assertNotNull($sanction->fresh()->lifted_at);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'shops', 'entity_id' => $this->shop->id, 'action' => 'shop.moderated', 'to_status' => 'ACTIVE']);
    }

    public function test_a_rejected_appeal_leaves_the_sanction_and_cannot_be_sent_again(): void
    {
        $this->decide('HIDE', ['days' => 10])->assertOk();
        $sanction = ShopSanction::sole();
        $this->login($this->owner);
        $appeal = $this->postJson('/api/v1/seller/shop/appeals', ['message' => 'Đơn hàng đó đã được hoàn tiền đầy đủ rồi ạ.', 'sanction_id' => $sanction->id])->assertCreated()->json('data.id');
        $this->login($this->admin);
        $this->postJson('/api/v1/admin/shop-appeals/'.$appeal.'/decide', ['expected_status' => 'PENDING', 'decision' => 'REJECTED', 'reason' => 'Chưa có chứng từ'])->assertOk();
        $this->assertNull($sanction->fresh()->lifted_at);
        $this->assertNotNull($this->shop->fresh()->sanction_hidden_at);
        $this->login($this->owner);
        $this->getJson('/api/v1/seller/shop/appeal')->assertJsonPath('data.sanctions.0.appeal.status', 'REJECTED')->assertJsonPath('data.sanctions.0.can_appeal', false);
        $this->postJson('/api/v1/seller/shop/appeals', ['message' => 'Xin xem lại một lần nữa giúp chúng tôi.', 'sanction_id' => $sanction->id])->assertConflict();
    }
}
