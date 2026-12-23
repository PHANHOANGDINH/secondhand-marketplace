<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\ShopStatus;
use App\Models\AssistantNudge;
use App\Models\AuctionCredit;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\ListingBoost;
use App\Models\Product;
use App\Models\Report;
use App\Models\ServicePackage;
use App\Models\ServicePayment;
use App\Models\ServicePurchase;
use App\Models\ServiceRefund;
use App\Models\Shop;
use App\Models\User;
use App\Services\ListingBoostService;
use App\Services\ListingStats;
use App\Services\ShopSanctionService;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Paid listing services: buying through ZaloPay, what each package gives, bumps, order of lists, sanctions, figures. */
class ListingServicesTest extends TestCase
{
    use RefreshDatabase;
    use SanctionsShops;

    private User $seller;

    private Shop $shop;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['zalopay.app_id' => '123456', 'zalopay.key1' => bin2hex(random_bytes(32)), 'zalopay.key2' => bin2hex(random_bytes(32)), 'zalopay.create_url' => 'https://sb-openapi.zalopay.vn/v2/create',
            'zalopay.query_url' => 'https://sb-openapi.zalopay.vn/v2/query', 'zalopay.refund_url' => 'https://sb-openapi.zalopay.vn/v2/refund', 'zalopay.service_redirect_url' => 'http://localhost:5173/seller/services', 'zalopay.callback_url' => null, 'zalopay.expire_seconds' => 900]);
        $this->gateway();
        $this->travelTo(now()->startOfSecond());
        $this->seller = User::factory()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE]);
        $this->category = Category::factory()->create();
    }

    private function gateway(array $query = ['return_code' => 3, 'is_processing' => true], array $create = ['return_code' => 1, 'order_url' => 'https://sbgateway.zalopay.vn/openinapp?token=service'],
        array $refund = ['return_code' => 1, 'return_message' => 'Giao dịch thành công', 'refund_id' => 990001]): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['*/v2/create' => Http::response($create), '*/v2/query' => Http::response($query), '*/v2/refund' => Http::response($refund)]);
    }

    /** Yêu cầu hoàn tiền đã gửi ZaloPay. */
    private function refundCalls(): int
    {
        return count(Http::recorded(fn ($request) => str_ends_with($request->url(), '/v2/refund')));
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'ADMIN']);
        $this->login($admin);

        return $admin;
    }

    private function refund(ListingBoost|ServicePurchase $what, array $over = []): TestResponse
    {
        $purchase = $what instanceof ListingBoost ? $what->purchase : $what;

        return $this->postJson("/api/v1/admin/service-purchases/{$purchase->id}/refund", ['expected_status' => 'PAID', 'reason' => 'Người bán mua nhầm gói', ...$over]);
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function listing(array $over = [], ?Shop $shop = null): Product
    {
        return Product::factory()->active()->create(['shop_id' => ($shop ?? $this->shop)->id, 'category_id' => $this->category->id, 'stock_quantity' => 2, ...$over]);
    }

    private function package(string $code): ServicePackage
    {
        return ServicePackage::where('code', $code)->firstOrFail();
    }

    private function order(string $code, ?Product $product = null, array $over = []): TestResponse
    {
        $this->login($this->seller);
        $package = $this->package($code);

        return $this->postJson('/api/v1/seller/services/purchases', ['service_package_id' => $package->id, 'product_id' => $product?->id, 'expected_price' => $package->price, ...$over]);
    }

    private function zalopayCalls(ServicePurchase $purchase, array $changes = []): TestResponse
    {
        $payment = $purchase->payment()->firstOrFail();
        $data = json_encode(['app_id' => $payment->gateway_app_id, 'app_trans_id' => $payment->transaction_reference, 'app_user' => 'seller-'.$payment->user_id, 'app_time' => $payment->gateway_app_time,
            'amount' => (int) $payment->amount, 'zp_trans_id' => 700000 + $payment->id, ...$changes], JSON_THROW_ON_ERROR);

        return $this->postJson('/api/v1/payments/zalopay/callback', ['data' => $data, 'mac' => hash_hmac('sha256', $data, config('zalopay.key2')), 'type' => 1]);
    }

    /** Buys and pays: the running service. */
    private function buy(string $code, ?Product $product = null): ListingBoost
    {
        $id = $this->order($code, $product)->assertCreated()->json('data.id');
        $this->zalopayCalls(ServicePurchase::findOrFail($id))->assertOk()->assertJsonPath('return_code', 1);

        return ListingBoost::where('service_purchase_id', $id)->firstOrFail();
    }

    private function assertAt(CarbonInterface $expected, ?CarbonInterface $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertSame($expected->format('Y-m-d H:i:s'), $actual->format('Y-m-d H:i:s'));
    }

    /** @return list<int> the ids of the public list, in order */
    private function ids(array $query = []): array
    {
        return array_map('intval', array_column($this->getJson('/api/v1/products?'.http_build_query($query))->assertOk()->json('data'), 'id'));
    }

    public function test_the_first_packages_are_on_sale_with_the_prices_agreed(): void
    {
        $this->login($this->seller);
        $rows = collect($this->getJson('/api/v1/seller/services/packages')->assertOk()->json('data'));
        $this->assertSame(['BUMP_1' => '10000.00', 'BUMP_3' => '25000.00', 'PRIORITY_3' => '30000.00', 'PRIORITY_7' => '60000.00', 'HIGHLIGHT_7' => '50000.00', 'PRO_30' => '199000.00', 'PRO_90' => '549000.00', 'PRO_180' => '999000.00',
            'MALL_SILVER_30' => '399000.00', 'MALL_SILVER_90' => '1098000.00', 'MALL_SILVER_180' => '2010000.00', 'MALL_GOLD_30' => '699000.00', 'MALL_GOLD_90' => '1929000.00', 'MALL_GOLD_180' => '3522000.00',
            'AUCTION_1' => '20000.00'], $rows->pluck('price', 'code')->all());
        $this->package('BUMP_1')->update(['is_active' => false]);
        $this->assertNotContains('BUMP_1', collect($this->getJson('/api/v1/seller/services/packages')->json('data'))->pluck('code'));
        $this->order('BUMP_1', $this->listing())->assertConflict();
    }

    public function test_nothing_runs_until_zalopay_confirms_and_a_repeated_callback_activates_once(): void
    {
        $product = $this->listing();
        $this->order('PRIORITY_3', $product)->assertCreated()->assertJsonPath('data.status', 'PENDING')->assertJsonPath('data.order_url', 'https://sbgateway.zalopay.vn/openinapp?token=service');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v2/create') && $request['amount'] == 30000 && $request['app_user'] === 'seller-'.$this->seller->id && str_contains($request['embed_data'], '/seller/services?purchase='));
        // ZaloPay refuses an app_trans_id over 40 characters; "_DV" sends the callback to the service purchases.
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v2/create') && preg_match('/^\d{6}_DV[0-9a-f]{31}$/D', $request['app_trans_id']) === 1 && strlen($request['app_trans_id']) === 40);
        $purchase = ServicePurchase::sole();
        $this->assertSame(0, ListingBoost::count());
        // Wrong money, a wrong account or a false signature give nothing.
        $this->zalopayCalls($purchase, ['amount' => 1])->assertJsonPath('return_code', -1);
        $this->zalopayCalls($purchase, ['app_user' => 'seller-999999'])->assertJsonPath('return_code', -1);
        $this->postJson('/api/v1/payments/zalopay/callback', ['data' => '{}', 'mac' => str_repeat('0', 64), 'type' => 1])->assertJsonPath('return_code', -1);
        $this->assertSame(0, ListingBoost::count());

        $this->zalopayCalls($purchase)->assertJsonPath('return_code', 1);
        $this->zalopayCalls($purchase)->assertJsonPath('return_code', 2);
        $this->gateway(['return_code' => 1, 'amount' => 30000, 'zp_trans_id' => 700000 + $purchase->payment_id]);
        $this->login($this->seller);
        $this->postJson("/api/v1/seller/services/purchases/{$purchase->id}/query")->assertOk()->assertJsonPath('data.status', 'PAID');
        $this->zalopayCalls($purchase, ['zp_trans_id' => 5])->assertJsonPath('return_code', -1);
        $boost = ListingBoost::sole();
        $this->assertSame(['ACTIVE', $product->id], [$boost->status, $boost->product_id]);
        $this->assertAt(now(), $boost->starts_at);
        $this->assertAt(now()->addDays(3), $boost->ends_at);
        $this->assertSame(1, $this->seller->notifications()->where('type', 'SERVICE_ACTIVATED')->count());
        $this->assertSame(1, AuditLog::where('action', 'service.paid')->count());
        $this->assertSame([ServicePurchase::PAID, ServicePayment::PAID], [$purchase->fresh()->status, $purchase->payment()->value('status')]);
    }

    public function test_the_query_after_returning_activates_too_and_only_the_buyer_may_ask(): void
    {
        $id = $this->order('HIGHLIGHT_7', $this->listing())->json('data.id');
        $this->gateway(['return_code' => 1, 'amount' => 50000, 'zp_trans_id' => 42]);
        $this->login(User::factory()->create());
        $this->postJson("/api/v1/seller/services/purchases/$id/query")->assertNotFound();
        $this->login($this->seller);
        $this->postJson("/api/v1/seller/services/purchases/$id/query")->assertOk()->assertJsonPath('data.status', 'PAID');
        $this->assertAt(now()->addDays(7), ListingBoost::sole()->ends_at);
    }

    public function test_reconciling_activates_a_purchase_whose_page_was_closed_and_fails_the_unpaid_one(): void
    {
        $paid = $this->order('BUMP_1', $this->listing())->json('data.id');
        $this->gateway(['return_code' => 1, 'amount' => 10000, 'zp_trans_id' => 77]);
        $this->artisan('zalopay:reconcile')->assertSuccessful();
        $this->assertSame(ServicePurchase::PAID, ServicePurchase::find($paid)->status);
        $this->gateway();
        $unpaid = $this->order('BUMP_1', $this->listing())->json('data.id');
        $this->gateway(['return_code' => 2, 'is_processing' => false]);
        $this->travel(20)->minutes();
        $this->artisan('zalopay:reconcile')->assertSuccessful();
        $this->assertSame(ServicePurchase::FAILED, ServicePurchase::find($unpaid)->status);
        // Money that arrives late still gives what was paid for.
        $this->zalopayCalls(ServicePurchase::find($unpaid))->assertJsonPath('return_code', 1);
        $this->assertSame(ServicePurchase::PAID, ServicePurchase::find($unpaid)->status);
        $this->assertSame(2, ListingBoost::count());
    }

    public function test_a_purchase_never_sent_to_zalopay_ends_after_its_fifteen_minutes(): void
    {
        $id = $this->order('BUMP_1', $this->listing())->json('data.id');
        // As if the request broke off before ZaloPay was asked.
        ServicePayment::whereKey(ServicePurchase::findOrFail($id)->payment_id)->update(['gateway_requested_at' => null, 'order_url' => null]);
        $this->travel(14)->minutes();
        $this->artisan('zalopay:reconcile')->assertSuccessful();
        $this->assertSame(ServicePurchase::PENDING, ServicePurchase::find($id)->status);
        $this->travel(2)->minutes();
        $this->artisan('zalopay:reconcile')->assertSuccessful();
        $this->assertSame([ServicePurchase::FAILED, ServicePayment::FAILED], [ServicePurchase::find($id)->status, ServicePayment::whereKey(ServicePurchase::find($id)->payment_id)->value('status')]);
        $this->assertTrue(AuditLog::where('action', 'service.payment_failed')->where('entity_id', $id)->exists());
    }

    public function test_a_pending_purchase_is_given_back_and_a_gateway_refusal_fails_it(): void
    {
        $product = $this->listing();
        $first = $this->order('BUMP_1', $product)->json('data.id');
        $this->assertSame($first, $this->order('BUMP_1', $product)->json('data.id'));
        $this->assertNotSame($first, $this->order('BUMP_3', $product)->json('data.id'));
        $this->gateway(create: ['return_code' => 2]);
        $this->order('PRIORITY_7', $product)->assertStatus(502);
        $this->assertSame(ServicePurchase::FAILED, ServicePurchase::latest('id')->first()->status);
    }

    public function test_the_listing_must_be_the_sellers_own_and_on_sale(): void
    {
        $other = Shop::factory()->create(['status' => ShopStatus::ACTIVE]);
        $this->order('BUMP_1', $this->listing([], $other))->assertStatus(422);
        $this->order('BUMP_1')->assertStatus(422);
        $this->order('BUMP_1', $this->listing(['status' => 'HIDDEN']))->assertConflict();
        $this->shop->update(['status' => ShopStatus::CLOSED]);
        $this->order('BUMP_1', $this->listing())->assertConflict();
        $this->assertSame(0, ServicePurchase::count());
        Auth::forgetGuards();
        $this->app['session']->flush();
        $this->getJson('/api/v1/seller/services')->assertUnauthorized();
    }

    public function test_a_price_change_is_refused_with_409_and_never_changes_what_was_bought(): void
    {
        $product = $this->listing();
        $id = $this->order('PRIORITY_3', $product)->json('data.id');
        $this->package('PRIORITY_3')->update(['price' => '99000.00', 'duration_days' => 1, 'name' => 'Tên mới', 'benefits' => 'Khác']);
        $this->order('PRIORITY_3', $product, ['expected_price' => '30000.00'])->assertConflict();
        // The order placed before keeps the price, name and days it was sold with.
        $this->zalopayCalls(ServicePurchase::find($id))->assertJsonPath('return_code', 1);
        $this->assertAt(now()->addDays(3), ListingBoost::sole()->ends_at);
        $row = $this->getJson('/api/v1/seller/services')->assertOk()->json('data.purchases.0');
        $this->assertSame(['30000.00', 'Tin Ưu Tiên 3 ngày', 3], [$row['amount'], $row['package']['name'], $row['package']['duration_days']]);
        $this->assertStringNotContainsString('Khác', $row['package']['benefits']);
    }

    public function test_one_bump_moves_the_listing_to_the_top_of_its_category_at_once(): void
    {
        $old = $this->listing(['created_at' => now()->subDays(9)]);
        $new = $this->listing(['created_at' => now()->subHour()]);
        $this->assertSame([$new->id, $old->id], $this->ids(['category' => $this->category->id]));
        $updated = $old->fresh()->updated_at;
        $boost = $this->buy('BUMP_1', $old);
        $this->assertSame([$old->id, $new->id], $this->ids(['category' => $this->category->id]));
        $this->assertSame([ListingBoost::EXPIRED, 0, null], [$boost->status, $boost->remaining_bumps, $boost->next_bump_at]);
        $this->assertTrue($updated->equalTo($old->fresh()->updated_at), 'A bump is not an edit of the listing.');
        $this->artisan('services:run')->assertSuccessful();
        $this->assertSame(1, AuditLog::where('action', 'boost.bumped')->count());
    }

    public function test_the_scheduler_bumps_exactly_as_many_times_as_bought(): void
    {
        $product = $this->listing();
        $start = now()->copy();
        $boost = $this->buy('BUMP_3', $product);
        $this->assertSame([2, 1440], [$boost->remaining_bumps, $boost->bump_every_minutes]);
        $this->assertAt($start->copy()->addDay(), $boost->next_bump_at);
        $bumps = fn (): int => AuditLog::where('action', 'boost.bumped')->count();
        $this->travel(23)->hours();
        $this->artisan('services:run');
        $this->assertSame(1, $bumps());
        $this->travel(1)->hours();
        $this->artisan('services:run');
        $this->artisan('services:run');
        $this->assertSame(2, $bumps());
        $this->assertAt($start->copy()->addDay(), $product->fresh()->bumped_at);
        // Down for days: one bump, not the missed ones at once.
        $this->travel(5)->days();
        $this->artisan('services:run');
        $this->artisan('services:run');
        $this->assertSame(3, $bumps());
        $this->assertSame([ListingBoost::EXPIRED, 0], [$boost->fresh()->status, $boost->fresh()->remaining_bumps]);
        $this->travel(5)->days();
        $this->artisan('services:run');
        $this->assertSame(3, $bumps());
        $this->assertSame(1, $this->seller->notifications()->where('type', 'SERVICE_ENDED')->count());
    }

    public function test_a_listing_not_on_sale_keeps_its_bumps_until_it_is(): void
    {
        $product = $this->listing();
        $boost = $this->buy('BUMP_3', $product);
        $product->update(['status' => 'HIDDEN']);
        $this->travel(2)->days();
        $this->artisan('services:run');
        $this->assertSame(2, $boost->fresh()->remaining_bumps);
        $product->update(['status' => 'ACTIVE']);
        $this->artisan('services:run');
        $this->assertSame(1, $boost->fresh()->remaining_bumps);
    }

    public function test_a_bump_renews_a_listing_and_newer_listings_pass_it_again(): void
    {
        $old = $this->listing(['created_at' => now()->subDays(9)]);
        $middle = $this->listing(['created_at' => now()->subDays(2)]);
        $this->travel(1)->minutes();
        $this->buy('BUMP_1', $old);
        $this->assertSame([$old->id, $middle->id], $this->ids(['category' => $this->category->id]));
        // Posted after the bump: in front of it, as any newer listing.
        $this->travel(1)->hours();
        $newest = $this->listing(['created_at' => now()]);
        $this->assertSame([$newest->id, $old->id, $middle->id], $this->ids(['category' => $this->category->id]));
        // No time limit: weeks later the bump still counts as the moment it was renewed.
        $this->travel(30)->days();
        $this->assertSame([$newest->id, $old->id, $middle->id], $this->ids());
    }

    public function test_priority_leads_then_the_last_bump_then_the_newest_within_the_filters(): void
    {
        $priority = $this->listing(['name' => 'Máy ảnh cũ', 'price' => '900.00', 'created_at' => now()->subDays(8)]);
        $bumpedFirst = $this->listing(['price' => '500.00', 'created_at' => now()->subDays(7)]);
        $bumpedLast = $this->listing(['price' => '400.00', 'created_at' => now()->subDays(6)]);
        $older = $this->listing(['price' => '300.00', 'created_at' => now()->subDays(5)]);
        $newer = $this->listing(['price' => '200.00', 'created_at' => now()->subDays(4)]);
        $this->buy('BUMP_1', $bumpedFirst);
        $this->travel(1)->minutes();
        $this->buy('BUMP_1', $bumpedLast);
        $this->buy('PRIORITY_3', $priority);
        $this->assertSame([$priority->id, $bumpedLast->id, $bumpedFirst->id, $newer->id, $older->id], $this->ids(['category' => $this->category->id]));
        // Another order asked for: only the priority area stays in front.
        $this->assertSame([$priority->id, $newer->id, $older->id, $bumpedLast->id, $bumpedFirst->id], $this->ids(['sort' => 'price_asc']));
        // Paid or not, a listing must match the filters.
        $this->assertNotContains($priority->id, $this->ids(['max_price' => '600']));
        $this->assertSame([], $this->ids(['category' => Category::factory()->create()->id]));
        $this->assertSame([$priority->id], $this->ids(['q' => 'máy ảnh', 'sort' => 'relevance']));
        $rows = collect($this->getJson('/api/v1/products')->json('data'))->keyBy('id');
        $this->assertTrue($rows[$priority->id]['is_priority']);
        $this->assertFalse($rows[$newer->id]['is_priority']);
        $this->travel(3)->days();
        $this->assertSame([$bumpedLast->id, $bumpedFirst->id, $newer->id, $older->id, $priority->id], $this->ids());
    }

    public function test_a_highlight_is_marked_for_its_days_and_ends(): void
    {
        $product = $this->listing();
        $this->buy('HIGHLIGHT_7', $product);
        $flag = fn (): bool => $this->getJson('/api/v1/products/'.$product->slug)->assertOk()->json('data.is_highlighted');
        $this->assertTrue($flag());
        $this->travel(6)->days();
        $this->assertTrue($flag());
        $this->travel(1)->days();
        $this->assertFalse($flag());
        $this->artisan('services:run');
        $this->assertSame(ListingBoost::EXPIRED, ListingBoost::sole()->status);
    }

    public function test_the_same_service_bought_again_runs_after_the_first(): void
    {
        $product = $this->listing();
        $first = $this->buy('PRIORITY_3', $product);
        $second = $this->buy('PRIORITY_7', $product);
        $this->assertAt($first->ends_at, $second->starts_at);
        $this->assertAt(now()->addDays(10), $second->ends_at);
        $this->assertAt(now(), $this->buy('PRIORITY_3', $this->listing())->starts_at);
    }

    public function test_a_pro_shop_has_its_label_cover_introduction_and_report_while_it_runs(): void
    {
        Storage::fake('public');
        $this->login($this->seller);
        $this->patchJson('/api/v1/seller/services/introduction', ['introduction' => 'Chào bạn'])->assertForbidden();
        $this->postJson('/api/v1/seller/services/cover', ['avatar' => UploadedFile::fake()->image('a.jpg', 600, 400)])->assertForbidden();
        $this->getJson('/api/v1/seller/services/report')->assertForbidden();
        $this->assertSame([], Storage::disk('public')->allFiles());
        $product = $this->listing();
        $this->buy('PRO_30');
        $this->login($this->seller);
        $this->patchJson('/api/v1/seller/services/introduction', ['introduction' => 'Chào bạn'])->assertOk();
        $this->postJson('/api/v1/seller/services/cover', ['avatar' => UploadedFile::fake()->image('a.jpg', 600, 400)])->assertOk();
        $path = $this->shop->fresh()->cover_path;
        $size = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([1500, 500], [$size[0], $size[1]]);
        DB::table('product_daily_stats')->insert(['product_id' => $product->id, 'day' => ListingStats::today()->toDateString(), 'views' => 5, 'clicks' => 2]);
        $this->getJson('/api/v1/seller/services/report?days=7')->assertOk()->assertJsonPath('data.listings.0', ['id' => (string) $product->id, 'name' => $product->name, 'slug' => $product->slug, 'status' => 'ACTIVE', 'views' => 5, 'clicks' => 2]);
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertJsonPath('data.is_pro', true)->assertJsonPath('data.introduction', 'Chào bạn');
        $this->assertNotNull($this->getJson('/api/v1/shops/'.$this->shop->slug)->json('data.cover_url'));
        $this->getJson('/api/v1/products/'.$product->slug)->assertJsonPath('data.shop.is_pro', true);
        $this->getJson('/api/v1/shops')->assertJsonPath('data.0.is_pro', true);
        $this->travel(30)->days();
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertJsonPath('data.is_pro', false)->assertJsonPath('data.introduction', null)->assertJsonPath('data.cover_url', null);
        $this->assertSame('Chào bạn', $this->shop->fresh()->introduction);
        $this->login($this->seller);
        $this->deleteJson('/api/v1/seller/services/cover')->assertOk();
        Storage::disk('public')->assertMissing($path);
    }

    public function test_a_longer_pro_package_runs_its_own_days_with_five_free_bumps_each_month(): void
    {
        $this->assertSame([['PRO_30', 30, 5], ['PRO_90', 90, 5], ['PRO_180', 180, 5]], ServicePackage::where('type', 'PRO_SHOP')->where('mall_tier', 'BRONZE')->orderBy('sort_order')->get()
            ->map(fn (ServicePackage $row): array => [$row->code, $row->duration_days, $row->free_bumps_per_month])->all());
        $this->assertStringContainsString('rẻ hơn 16%', $this->package('PRO_180')->benefits);
        $boost = $this->buy('PRO_180');
        $this->assertSame(180, (int) round($boost->starts_at->diffInDays($boost->ends_at)));
        $this->login($this->seller);
        $this->travel(179)->days();
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertJsonPath('data.is_pro', true);
        $this->postJson('/api/v1/seller/services/free-bump', ['product_id' => $this->listing()->id])->assertOk()->assertJsonPath('data.free_bumps.allowance', 5);
        $this->travel(2)->days();
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertJsonPath('data.is_pro', false);
    }

    public function test_a_sanctioned_shop_cannot_buy_and_its_services_pause_then_run_on(): void
    {
        foreach (['DEMOTE', 'HIDE', 'LOCK'] as $type) {
            $shop = Shop::factory()->create(['status' => ShopStatus::ACTIVE]);
            $this->sanction($shop, $type);
            $this->assertTrue(ListingBoostService::blocked($shop));
        }
        $product = $this->listing();
        $priority = $this->buy('PRIORITY_3', $product);
        $queued = $this->buy('PRIORITY_3', $product);
        $bump = $this->buy('BUMP_3', $product);
        $ends = [$priority->ends_at, $queued->ends_at, $bump->next_bump_at];
        // One day in, a report ends with "Giảm đề xuất" for 5 days.
        $this->travel(12)->hours();
        $admin = User::factory()->admin()->create();
        $report = Report::factory()->create(['target_type' => 'SHOP', 'target_id' => $this->shop->id, 'status' => 'PENDING']);
        app(ShopSanctionService::class)->decide($admin, $report, ['expected_status' => 'PENDING', 'decision' => 'DEMOTE', 'reason' => 'Vi phạm quy chế', 'days' => 5]);
        $this->assertSame([ListingBoost::PAUSED], ListingBoost::distinct()->pluck('status')->all());
        $this->assertFalse($this->getJson('/api/v1/products/'.$product->slug)->json('data.is_priority'));
        $this->order('BUMP_1', $product)->assertConflict();
        $this->getJson('/api/v1/seller/services')->assertJsonPath('data.refusal', 'Gian hàng đang bị chế tài nên chưa mua được dịch vụ.');
        $this->travel(4)->days();
        $this->artisan('services:run');
        $this->assertSame(2, $bump->fresh()->remaining_bumps);
        // The sanction ends: everything runs on with the time that was left.
        $this->travel(1)->days();
        $this->artisan('sanctions:lift')->assertSuccessful();
        foreach ([$priority, $queued] as $index => $boost) {
            $this->assertSame(ListingBoost::ACTIVE, $boost->fresh()->status);
            $this->assertAt($ends[$index]->copy()->addDays(5), $boost->fresh()->ends_at);
        }
        $this->assertAt($priority->fresh()->ends_at, $queued->fresh()->starts_at);
        $this->assertAt($ends[2]->copy()->addDays(5), $bump->fresh()->next_bump_at);
        $this->assertTrue($this->getJson('/api/v1/products/'.$product->slug)->json('data.is_priority'));
        $this->order('BUMP_1', $product)->assertCreated();
    }

    public function test_a_locked_shop_pauses_and_reopening_runs_on_and_a_warning_changes_nothing(): void
    {
        $boost = $this->buy('PRIORITY_7', $this->listing());
        $this->sanction($this->shop, 'WARNING');
        $this->sanction($this->shop, 'REMOVE_BADGE');
        $this->artisan('services:run');
        $this->assertSame(ListingBoost::ACTIVE, $boost->fresh()->status);
        $this->login(User::factory()->admin()->create());
        $this->patchJson("/api/v1/admin/shops/{$this->shop->id}/status", ['expected_status' => 'ACTIVE', 'status' => 'SUSPENDED', 'reason' => 'Bán hàng giả'])->assertOk();
        $this->assertSame(ListingBoost::PAUSED, $boost->fresh()->status);
        $this->travel(30)->days();
        $this->artisan('services:run');
        $this->assertSame(ListingBoost::PAUSED, $boost->fresh()->status);
        $this->patchJson("/api/v1/admin/shops/{$this->shop->id}/status", ['expected_status' => 'SUSPENDED', 'status' => 'ACTIVE', 'reason' => 'Đã khắc phục'])->assertOk();
        $this->assertSame(ListingBoost::ACTIVE, $boost->fresh()->status);
        $this->assertAt($boost->ends_at->copy()->addDays(30), $boost->fresh()->ends_at);
    }

    public function test_money_arriving_during_a_sanction_gives_a_paused_service(): void
    {
        $product = $this->listing();
        $purchase = ServicePurchase::findOrFail($this->order('BUMP_1', $product)->json('data.id'));
        $sanction = $this->sanction($this->shop, 'HIDE', 2);
        $this->zalopayCalls($purchase)->assertJsonPath('return_code', 1);
        $this->assertSame([ListingBoost::PAUSED, 1], [ListingBoost::sole()->status, ListingBoost::sole()->remaining_bumps]);
        $this->assertNull($product->fresh()->bumped_at);
        $this->travelTo($sanction->ends_at->copy()->addMinute());
        $this->artisan('services:run');
        $this->assertNotNull($product->fresh()->bumped_at);
        $this->assertSame(ListingBoost::EXPIRED, ListingBoost::sole()->status);
    }

    public function test_views_and_clicks_count_once_a_visitor_and_never_the_seller(): void
    {
        // Midday in Vietnam: the 31 minutes below stay within one day of the daily stats.
        $this->travelTo(now()->setTimezone('Asia/Ho_Chi_Minh')->setTime(12, 0)->utc());
        $product = $this->listing();
        $counts = fn (): array => array_values((array) (DB::table('product_daily_stats')->where('product_id', $product->id)->first(['views', 'clicks']) ?? [0, 0]));
        $this->login($this->seller);
        $this->getJson('/api/v1/products/'.$product->slug)->assertOk();
        $this->postJson("/api/v1/products/{$product->id}/click")->assertNoContent();
        $this->assertSame([0, 0], $counts());
        $this->login(User::factory()->create());
        $this->getJson('/api/v1/products/'.$product->slug);
        $this->getJson('/api/v1/products/'.$product->slug);
        $this->postJson("/api/v1/products/{$product->id}/click")->assertNoContent();
        $this->assertSame([1, 1], $counts());
        $this->travel(31)->minutes();
        $this->getJson('/api/v1/products/'.$product->slug);
        $this->login(User::factory()->create());
        $this->getJson('/api/v1/products/'.$product->slug);
        $this->assertSame([3, 1], $counts());
        $this->postJson('/api/v1/products/999999/click')->assertNotFound();
    }

    public function test_the_seller_sees_the_figures_before_and_during_a_service(): void
    {
        $product = $this->listing();
        $today = ListingStats::today();
        foreach (range(1, 7) as $ago) {
            DB::table('product_daily_stats')->insert(['product_id' => $product->id, 'day' => $today->subDays($ago)->toDateString(), 'views' => 2, 'clicks' => 1]);
        }
        $this->buy('PRIORITY_7', $product);
        DB::table('product_daily_stats')->insert(['product_id' => $product->id, 'day' => $today->toDateString(), 'views' => 12, 'clicks' => 6]);
        $this->login($this->seller);
        $effect = $this->getJson('/api/v1/seller/services')->assertOk()->json('data.boosts.0.effect');
        $this->assertEquals(['before' => ['views' => 2, 'clicks' => 1, 'days' => 7], 'during' => ['views' => 12, 'clicks' => 6, 'days' => 1]], $effect);
    }

    public function test_passi_invites_a_seller_to_bump_a_quiet_listing_once_a_week(): void
    {
        $quiet = $this->listing(['published_at' => now()->subDays(8)]);
        $this->listing(['published_at' => now()->subDays(2)]);
        $busy = $this->listing(['published_at' => now()->subDays(20)]);
        $run = function (): int {
            $this->artisan('assistant:services')->assertSuccessful();

            return AssistantNudge::where('type', 'service_bump')->count();
        };
        // Nothing can be said before views were counted for the whole period.
        $this->assertSame(0, $run());
        DB::table('product_daily_stats')->insert([['product_id' => $busy->id, 'day' => ListingStats::today()->subDays(7)->toDateString(), 'views' => 30], ['product_id' => $quiet->id, 'day' => ListingStats::today()->subDay()->toDateString(), 'views' => 3]]);
        $sanction = $this->sanction($this->shop);
        $this->assertSame(0, $run());
        $sanction->delete();
        $this->assertSame(1, $run());
        $this->login($this->seller);
        $nudge = $this->getJson('/api/v1/assistant/nudges/pending')->assertOk()->json('data.0');
        $this->assertStringContainsString('mới có 3 lượt xem trong 7 ngày qua', $nudge['message']);
        $this->assertSame('/seller/services?product='.$quiet->id, $nudge['replies'][0]['to']);
        $this->travel(3)->days();
        $this->assertSame(1, $run());
        $this->travel(5)->days();
        $this->assertSame(2, $run());
        $this->travel(8)->days();
        $this->buy('PRIORITY_3', $quiet);
        ListingBoost::query()->update(['ends_at' => now()->addDays(3)]);
        $this->assertSame(0, AssistantNudge::where('type', 'service_bump')->where('created_at', '>=', now()->subDay())->where('payload->product_id', (string) $quiet->id)->count());
    }

    public function test_orders_still_pay_no_fee_next_to_the_services(): void
    {
        $this->buy('PRO_30');
        $this->assertDatabaseCount('seller_ledger_entries', 0);
        $this->assertSame(0, DB::table('payments')->where('method', PaymentMethod::ZALOPAY)->count());
    }

    public function test_an_administrator_refunds_a_service_not_started_once_through_zalopay(): void
    {
        $product = $this->listing();
        $running = $this->buy('PRIORITY_3', $product);
        $queued = $this->buy('PRIORITY_3', $product);
        $after = $this->buy('PRIORITY_7', $product);
        $this->assertAt(now()->addDays(3), $queued->starts_at);
        $this->assertAt(now()->addDays(6), $after->fresh()->starts_at);
        $this->login($this->seller);
        $this->refund($queued)->assertForbidden();
        $admin = $this->admin();
        $this->refund($queued, ['reason' => ''])->assertJsonValidationErrors('reason');
        $this->refund($queued, ['expected_status' => 'PENDING'])->assertConflict();
        $this->refund($running)->assertConflict()->assertJsonPath('message', 'Dịch vụ đã chạy nên không hoàn tiền.');
        $this->assertSame(0, $this->refundCalls());

        $this->refund($queued)->assertOk()->assertJsonPath('data.purchase_status', 'REFUNDED')->assertJsonPath('data.refund.status', 'DONE')->assertJsonPath('data.refund.method', 'ZALOPAY');
        $payment = $queued->purchase->payment;
        Http::assertSent(function ($request) use ($payment): bool {
            if (! str_ends_with($request->url(), '/v2/refund')) {
                return false;
            }
            $mac = hash_hmac('sha256', implode('|', [$request['app_id'], $request['zp_trans_id'], $request['amount'], $request['description'], $request['timestamp']]), config('zalopay.key1'));

            return $request['zp_trans_id'] === $payment->gateway_transaction_id && $request['amount'] == 30000 && hash_equals($mac, $request['mac'])
                && preg_match('/^\d{6}_123456_DV\d+$/', $request['m_refund_id']) === 1;
        });
        // Repeated: nothing more is refunded.
        $this->refund($queued)->assertOk()->assertJsonPath('data.purchase_status', 'REFUNDED');
        $this->refund($queued, ['expected_status' => 'REFUNDED'])->assertOk();
        $this->assertSame(1, $this->refundCalls());
        $this->assertSame([ListingBoost::EXPIRED, ServicePurchase::REFUNDED], [$queued->fresh()->status, $queued->purchase->fresh()->status]);
        // The service queued after it moves forward by its length; the running one goes on.
        $this->assertAt(now()->addDays(3), $after->fresh()->starts_at);
        $this->assertSame(ListingBoost::ACTIVE, $running->fresh()->status);
        $this->assertSame(1, $this->seller->notifications()->where('type', 'SERVICE_REFUNDED')->count());
        $log = AuditLog::where('action', 'service.refunded')->sole();
        $this->assertSame([$admin->id, 'PAID', 'REFUNDED'], [$log->actor_id, $log->from_status, $log->to_status]);
        // Refunded money is not revenue.
        $this->getJson('/api/v1/admin/finance')->assertJsonPath('data.services.revenue', '90000.00');
        $rows = collect($this->getJson('/api/v1/admin/service-purchases')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame([false, true], [$rows[(string) $running->service_purchase_id]['refundable'], $rows[(string) $after->service_purchase_id]['refundable']]);
        $this->assertSame('DONE', $rows[(string) $queued->service_purchase_id]['refund']['status']);
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/services')->assertJsonPath('data.purchases.1.status', 'REFUNDED')->assertJsonPath('data.purchases.1.refund.status', 'DONE');
    }

    public function test_a_bump_is_refunded_only_before_its_first_bump_and_without_zalopay_it_is_paid_back_by_hand(): void
    {
        $product = $this->listing();
        $bumped = $this->buy('BUMP_3', $product);
        // Paid while the listing is hidden: the bump waits for it to be on sale again.
        $id = $this->order('BUMP_1', $product)->assertCreated()->json('data.id');
        $product->update(['status' => 'HIDDEN']);
        $this->zalopayCalls(ServicePurchase::findOrFail($id))->assertJsonPath('return_code', 1);
        $waiting = ListingBoost::where('service_purchase_id', $id)->firstOrFail();
        $this->assertSame(1, $waiting->remaining_bumps);
        $this->admin();
        $this->refund($bumped)->assertConflict();
        config(['zalopay.refund_url' => null]);
        $this->refund($waiting)->assertUnprocessable();
        $this->assertSame(1, $waiting->fresh()->remaining_bumps);
        $this->refund($waiting, ['manual' => true])->assertOk()->assertJsonPath('data.refund.method', 'MANUAL')->assertJsonPath('data.refund.status', 'DONE');
        $this->assertSame(0, $this->refundCalls());
        $this->assertSame([ListingBoost::EXPIRED, 0], [$waiting->fresh()->status, $waiting->fresh()->remaining_bumps]);
        // Back on sale: the refunded bump is never made.
        $product->update(['status' => 'ACTIVE']);
        $this->travel(2)->days();
        $this->artisan('services:run');
        $this->assertSame(0, $waiting->fresh()->remaining_bumps);
        $this->assertSame(1, $bumped->fresh()->remaining_bumps);
    }

    public function test_money_for_a_listing_taken_down_meanwhile_is_refunded_by_the_platform(): void
    {
        $product = $this->listing();
        $id = $this->order('HIGHLIGHT_7', $product)->assertCreated()->json('data.id');
        $this->admin();
        $this->patchJson("/api/v1/admin/products/{$product->id}/status", ['expected_status' => 'ACTIVE', 'status' => 'REJECTED', 'reason' => 'Hàng cấm'])->assertOk();
        $purchase = ServicePurchase::findOrFail($id);
        $this->zalopayCalls($purchase)->assertJsonPath('return_code', 1);
        $this->zalopayCalls($purchase)->assertJsonPath('return_code', 2);
        $this->assertSame([0, ServicePurchase::PAID, ServiceRefund::PENDING], [ListingBoost::count(), $purchase->fresh()->status, ServiceRefund::sole()->status]);
        $this->assertSame(1, $this->seller->notifications()->where('type', 'SERVICE_REFUND_STARTED')->count());
        // ZaloPay refuses once: tried again later with a new m_refund_id, then it is done.
        $this->gateway(refund: ['return_code' => 2, 'return_message' => 'Giao dịch thất bại']);
        $this->artisan('services:run')->assertSuccessful();
        $refund = ServiceRefund::sole();
        $this->assertSame([ServiceRefund::FAILED, null, 1], [$refund->status, $refund->refund_reference, $refund->attempts]);
        $this->artisan('services:run');
        $this->assertSame(0, $this->refundCalls() - 1);
        $this->gateway(refund: ['return_code' => 3, 'return_message' => 'Đang xử lý']);
        $this->travel(11)->minutes();
        $this->artisan('services:run');
        $refund->refresh();
        $this->assertSame([ServiceRefund::DONE, 2, 'ZaloPay đang xử lý'], [$refund->status, $refund->attempts, $refund->gateway_message]);
        $this->assertStringEndsWith('R2', $refund->refund_reference);
        $this->assertNull($refund->requested_by);
        $this->assertSame(ServicePurchase::REFUNDED, $purchase->fresh()->status);
        $this->assertSame(1, $this->seller->notifications()->where('type', 'SERVICE_REFUNDED')->count());
        $this->artisan('services:run');
        $this->assertSame(1, $this->refundCalls());
    }

    public function test_taking_a_listing_down_refunds_only_its_services_not_started(): void
    {
        $product = $this->listing();
        $running = $this->buy('PRIORITY_3', $product);
        $queued = $this->buy('PRIORITY_7', $product);
        $bump = $this->buy('BUMP_3', $product);
        $this->admin();
        $this->patchJson("/api/v1/admin/products/{$product->id}/status", ['expected_status' => 'ACTIVE', 'status' => 'REJECTED', 'reason' => 'Hàng cấm'])->assertOk();
        $this->assertSame([ListingBoost::EXPIRED, ListingBoost::ACTIVE, ListingBoost::ACTIVE], [$queued->fresh()->status, $running->fresh()->status, $bump->fresh()->status]);
        $this->artisan('services:run');
        $this->assertSame([ServicePurchase::REFUNDED, ServicePurchase::PAID, ServicePurchase::PAID], [$queued->purchase->fresh()->status, $running->purchase->fresh()->status, $bump->purchase->fresh()->status]);
        $this->assertSame(1, ServiceRefund::count());
        $this->assertSame(1, $this->refundCalls());
    }

    public function test_a_pro_shop_gets_free_bumps_each_month_that_do_not_carry_over(): void
    {
        $this->travelTo(now()->setTimezone('Asia/Ho_Chi_Minh')->setDate(2026, 12, 10)->setTime(12, 0)->utc());
        $product = $this->listing(['created_at' => now()->subDays(5)]);
        $newer = $this->listing(['created_at' => now()->subDay()]);
        $this->login($this->seller);
        $this->postJson('/api/v1/seller/services/free-bump', ['product_id' => $product->id])->assertConflict();
        $this->getJson('/api/v1/seller/services')->assertJsonPath('data.shop.free_bumps', null);
        $this->buy('PRO_30');
        // A later change of the package does not change what was bought.
        $this->package('PRO_30')->update(['free_bumps_per_month' => 8]);
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/services')->assertJsonPath('data.shop.free_bumps', ['month' => '2026-12', 'allowance' => 5, 'used' => 0, 'left' => 5]);
        $this->postJson('/api/v1/seller/services/free-bump', ['product_id' => $product->id])->assertOk()->assertJsonPath('data.free_bumps.left', 4);
        $this->assertSame([$product->id, $newer->id], $this->ids(['category' => $this->category->id]));
        $this->postJson('/api/v1/seller/services/free-bump', ['product_id' => $this->listing([], Shop::factory()->create())->id])->assertUnprocessable();
        $hidden = $this->listing(['status' => 'HIDDEN']);
        $this->postJson('/api/v1/seller/services/free-bump', ['product_id' => $hidden->id])->assertConflict();
        foreach (range(1, 4) as $ignored) {
            $this->postJson('/api/v1/seller/services/free-bump', ['product_id' => $newer->id])->assertOk();
        }
        $this->postJson('/api/v1/seller/services/free-bump', ['product_id' => $newer->id])->assertConflict()->assertJsonPath('message', 'Bạn đã dùng hết lượt đẩy miễn phí của tháng này.');
        $this->assertSame(5, AuditLog::where('action', 'boost.free_bump')->count());
        // A new month (Vietnam time): 5 again, the unused ones of before are not added.
        $this->travelTo(now()->setTimezone('Asia/Ho_Chi_Minh')->setDate(2027, 1, 1)->setTime(0, 5)->utc());
        $this->getJson('/api/v1/seller/services')->assertJsonPath('data.shop.free_bumps.left', 5)->assertJsonPath('data.shop.free_bumps.month', '2027-01');
        // Once the Pro shop is over there are none.
        $this->travel(30)->days();
        $this->getJson('/api/v1/seller/services')->assertJsonPath('data.shop.free_bumps', null);
        $this->postJson('/api/v1/seller/services/free-bump', ['product_id' => $product->id])->assertConflict();
    }

    /** Mở phiên đấu giá cho một tin; bắt đầu sau `$minutes` phút (âm: đang diễn ra). */
    private function openAuction(Product $product, int $minutes = 60): TestResponse
    {
        $this->login($this->seller);

        return $this->postJson('/api/v1/seller/auctions', ['product_id' => $product->id, 'start_price' => '100000.00', 'bid_increment' => '10000.00',
            'starts_at' => now()->addMinutes($minutes)->toISOString(), 'ends_at' => now()->addDays(2)->toISOString()]);
    }

    /** @return array{month: string, free_left: int, paid_left: int, paid_expires_at: ?string} */
    private function credits(): array
    {
        $this->login($this->seller);

        return $this->getJson('/api/v1/seller/auctions')->assertOk()->json('credits');
    }

    /** Mua và trả tiền một lượt mở phiên. */
    private function buyCredit(): ServicePurchase
    {
        $id = $this->order('AUCTION_1', $this->listing())->assertCreated()->assertJsonPath('data.product', null)->json('data.id');
        $this->zalopayCalls(ServicePurchase::findOrFail($id))->assertOk()->assertJsonPath('return_code', 1);

        return ServicePurchase::findOrFail($id);
    }

    public function test_a_shop_opens_one_auction_free_a_month_and_gets_it_back_when_cancelled_before_it_opens(): void
    {
        $this->travelTo('2026-12-10 03:00:00');
        [$first, $second] = [$this->listing(), $this->listing()];
        $this->assertSame(['month' => '2026-12', 'free_left' => 1, 'paid_left' => 0, 'paid_expires_at' => null], $this->credits());
        $scheduled = $this->openAuction($first)->assertCreated()->json('data.id');
        $this->assertSame(0, $this->credits()['free_left']);
        $this->openAuction($second)->assertConflict()->assertJsonPath('message', 'Bạn đã dùng lượt mở phiên miễn phí của tháng này. Hãy mua thêm lượt để mở phiên khác.');

        // Cancelled before it opened: the credit comes back.
        $this->postJson("/api/v1/seller/auctions/{$scheduled}/cancel")->assertOk();
        $this->assertSame(1, $this->credits()['free_left']);
        $this->assertTrue(AuditLog::where('action', 'auction_credit.released')->exists());
        // Cancelled after it opened: the credit stays used.
        $live = $this->openAuction($second, -1)->assertCreated()->assertJsonPath('data.status', 'LIVE')->json('data.id');
        $this->postJson("/api/v1/seller/auctions/{$live}/cancel")->assertOk();
        $this->assertSame(0, $this->credits()['free_left']);
        $this->openAuction($first)->assertConflict();

        // A new month in Vietnam (17:00 UTC on the last day): one free again, nothing carried over.
        $this->travelTo('2026-12-31 17:00:00');
        $this->assertSame(['2027-01', 1], [$this->credits()['month'], $this->credits()['free_left']]);
        $this->openAuction($first)->assertCreated();
        $this->openAuction($second)->assertConflict();
        $this->assertSame(['2026-12', '2027-01'], AuctionCredit::where('kind', 'FREE')->orderBy('month')->pluck('month')->all());
    }

    public function test_more_auctions_are_bought_one_at_a_time_and_used_after_the_free_one_within_their_days(): void
    {
        $this->travelTo('2026-12-10 03:00:00');
        $purchase = $this->buyCredit();
        $credit = AuctionCredit::where('service_purchase_id', $purchase->id)->firstOrFail();
        $this->assertSame(['PAID', null], [$credit->kind, $credit->auction_id]);
        $this->assertAt(now()->addDays(30), $credit->expires_at);
        $this->assertDatabaseMissing('listing_boosts', ['service_purchase_id' => $purchase->id]);
        $notice = $this->seller->notifications()->where('type', 'SERVICE_ACTIVATED')->firstOrFail();
        $this->assertSame('/seller/auctions', $notice->data['target_route']);
        $this->assertSame(['free_left' => 1, 'paid_left' => 1], array_intersect_key($this->getJson('/api/v1/seller/services')->assertOk()->json('data.shop.auction_credits'), ['free_left' => 1, 'paid_left' => 1]));

        // The free one first, then the one bought, then none.
        [$one, $two, $three] = [$this->listing(), $this->listing(), $this->listing()];
        $first = $this->openAuction($one)->assertCreated()->json('data.id');
        $this->assertSame('FREE', AuctionCredit::where('auction_id', $first)->value('kind'));
        $second = $this->openAuction($two)->assertCreated()->json('data.id');
        $this->assertSame($credit->id, AuctionCredit::where('auction_id', $second)->value('id'));
        $this->openAuction($three)->assertConflict();

        // A credit bought and not used within its days is gone.
        $this->buyCredit();
        $this->assertSame(1, $this->credits()['paid_left']);
        $this->travel(31)->days();
        $this->assertSame(0, $this->credits()['paid_left']);
    }

    public function test_an_auction_credit_is_refunded_only_while_unused_and_the_refund_takes_it_back(): void
    {
        $this->travelTo('2026-12-10 03:00:00');
        $unused = $this->buyCredit();
        $this->admin();
        $this->refund($unused)->assertOk()->assertJsonPath('data.purchase_status', 'REFUNDED');
        $this->assertSame(1, $this->refundCalls());
        $this->assertNotNull(AuctionCredit::where('service_purchase_id', $unused->id)->value('revoked_at'));
        $this->assertSame(0, $this->credits()['paid_left']);

        $used = $this->buyCredit();
        $this->openAuction($this->listing())->assertCreated();
        $this->openAuction($this->listing())->assertCreated();
        $this->admin();
        $row = collect($this->getJson('/api/v1/admin/service-purchases?month=2026-12')->assertOk()->json('data'))->firstWhere('id', (string) $used->id);
        $this->assertSame(['USED', false], [$row['credit_status'], $row['refundable']]);
        $this->refund($used)->assertConflict()->assertJsonPath('message', 'Lượt mở phiên đã được dùng hoặc đã hết hạn nên không hoàn tiền.');
        $this->assertSame(1, $this->refundCalls());
    }

    public function test_a_free_auction_credit_given_back_in_the_next_month_stays_in_its_own_month(): void
    {
        // 22:00 on 31/12 in Vietnam: the auction takes December's free credit and opens at 01:00 on 1/1.
        $this->travelTo('2026-12-31 15:00:00');
        [$one, $two, $three] = [$this->listing(), $this->listing(), $this->listing()];
        $december = $this->openAuction($one, 180)->assertCreated()->assertJsonPath('data.status', 'SCHEDULED')->json('data.id');
        $this->assertSame('2026-12', AuctionCredit::where('auction_id', $december)->value('month'));

        // 00:30 on 1/1, before it opens, it is cancelled: the credit goes back to December, not to January.
        $this->travelTo('2026-12-31 17:30:00');
        $this->postJson("/api/v1/seller/auctions/{$december}/cancel")->assertOk();
        $this->assertSame(['month' => '2027-01', 'free_left' => 1], array_intersect_key($this->credits(), ['month' => 1, 'free_left' => 1]));
        $credit = AuctionCredit::where('kind', 'FREE')->where('month', '2026-12')->sole();
        $this->assertSame([null, null], [$credit->auction_id, $credit->used_at]);
        $this->assertTrue(AuditLog::where('action', 'auction_credit.released')->where('entity_id', $credit->id)->exists());

        // January has its own one; December's is not used again.
        $this->openAuction($two)->assertCreated();
        $this->openAuction($three)->assertConflict();
        $this->assertSame(0, $this->credits()['free_left']);
        $this->assertNull($credit->fresh()->auction_id);
    }

    public function test_sample_purchases_made_without_zalopay_are_kept_but_never_counted_in_revenue_or_statistics(): void
    {
        $this->travelTo('2026-12-10 03:00:00');
        $price = $this->package('BUMP_1')->price;
        $real = $this->buy('BUMP_1', $this->listing());
        $sample = $this->buy('BUMP_1', $this->listing());
        // As the sample data was made: a MAU_ reference, marked as sample.
        $sample->purchase->payment->forceFill(['transaction_reference' => 'MAU_261210_'.$this->shop->id.'_1', 'is_sample' => true])->save();
        // Not paid yet (no callback, no query answer), and paid then refunded: neither is revenue.
        $this->order('HIGHLIGHT_7', $this->listing())->assertCreated();
        $this->buy('PRIORITY_7', $this->listing())->purchase->forceFill(['status' => ServicePurchase::REFUNDED])->save();

        $this->admin();
        $this->getJson('/api/v1/admin/finance?month=2026-12')->assertOk()
            ->assertJsonPath('data.services.revenue', $price)->assertJsonPath('data.services.purchases', 1)
            ->assertJsonPath('data.services.packages.0.count', 1)->assertJsonPath('data.services.packages.0.revenue', $price)
            ->assertJsonPath('data.services.days.9.count', 1)->assertJsonPath('data.services.months.11.revenue', $price)
            ->assertJsonPath('data.services.buyers', 1)->assertJsonPath('data.services.bumped_listings', 1);
        $types = collect($this->getJson('/api/v1/admin/finance?month=2026-12')->json('data.services.types'))->keyBy('type');
        $this->assertSame(['BUMP', 'PRIORITY', 'HIGHLIGHT', 'PRO_SHOP', 'AUCTION'], $types->keys()->all());
        $this->assertSame([1, $price], [$types['BUMP']['count'], $types['BUMP']['revenue']]);
        $this->assertSame([0, '0.00', 0, '0.00'], [$types['PRIORITY']['count'], $types['PRIORITY']['revenue'], $types['HIGHLIGHT']['count'], $types['HIGHLIGHT']['revenue']]);
        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonPath('data.service_revenue_month', $price)
            ->assertJsonPath('data.service_purchases_month', 1)->assertJsonPath('data.service_revenue_series.11.count', 1);
        // The records stay: both purchases are still listed, and both bumps still run.
        $listed = collect($this->getJson('/api/v1/admin/service-purchases?month=2026-12')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains((string) $real->service_purchase_id, $listed);
        $this->assertContains((string) $sample->service_purchase_id, $listed);
        $this->assertSame(4, ServicePayment::count());
    }

    public function test_passi_offers_another_listing_after_an_unanswered_one_paid_first_and_never_twice_a_visit(): void
    {
        $plain = $this->listing(['name' => 'Máy ảnh thường', 'price' => '500000.00']);
        $paid = $this->listing(['name' => 'Máy ảnh ưu tiên', 'price' => '900000.00']);
        $looked = $this->listing(['name' => 'Món đang xem']);
        $this->buy('PRIORITY_3', $paid);
        $this->login(User::factory()->create());
        $ask = fn (string $session, array $body = []) => $this->withHeaders(['X-Assistant-Session' => $session])->postJson('/api/v1/assistant/nudges', ['type' => 'product_spotlight', ...$body]);

        // On a product page: never the one on screen; the paid listing first, said to be one.
        $first = $ask('session-0000000000000001', ['slug' => $looked->slug])->assertCreated()->assertJsonPath('data.type', 'product_spotlight')
            ->assertJsonPath('data.message', 'Tin ưu tiên: “Máy ảnh ưu tiên”, đang bán 900.000 ₫. Bạn xem thử nhé?');
        $this->assertSame('/products/'.$paid->slug, $first->json('data.replies.0.to'));
        $ask('session-0000000000000001', ['slug' => $looked->slug])->assertCreated()->assertJsonPath('data.message', 'Bạn xem thử “Máy ảnh thường” nhé, đang bán 500.000 ₫.');
        // Nothing offered twice in a visit.
        $ask('session-0000000000000001', ['slug' => $looked->slug])->assertNoContent();
        $ask('session-0000000000000002')->assertCreated()->assertJsonPath('data.message', 'Tin ưu tiên: “Máy ảnh ưu tiên”, đang bán 900.000 ₫. Bạn xem thử nhé?');
        $this->assertSame(0, AssistantNudge::where('type', 'product_spotlight')->whereNull('shown_at')->count());
        $this->assertNotNull($plain->id);
    }

    /** Một gian hàng khác mua gói Mall `$code`; người bán và gian hàng của bài test giữ nguyên. */
    private function mallShop(?string $code, array $over = []): Shop
    {
        [$seller, $shop] = [$this->seller, $this->shop];
        $this->seller = User::factory()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE, ...$over]);
        if ($code !== null) {
            $this->buy($code);
        }
        $other = $this->shop;
        [$this->seller, $this->shop] = [$seller, $shop];

        return $other;
    }

    public function test_the_pro_packages_are_mall_dong_beside_mall_bac_and_mall_vang(): void
    {
        $rows = ServicePackage::where('type', 'PRO_SHOP')->orderBy('sort_order')->get();
        $this->assertSame(['PRO_30' => 'BRONZE', 'PRO_90' => 'BRONZE', 'PRO_180' => 'BRONZE', 'MALL_SILVER_30' => 'SILVER', 'MALL_SILVER_90' => 'SILVER', 'MALL_SILVER_180' => 'SILVER',
            'MALL_GOLD_30' => 'GOLD', 'MALL_GOLD_90' => 'GOLD', 'MALL_GOLD_180' => 'GOLD'], $rows->mapWithKeys(fn (ServicePackage $row): array => [$row->code => $row->mall_tier->value])->all());
        $this->assertSame(['Mall Đồng 30 ngày', 15, 30], [$this->package('PRO_30')->name, $this->package('MALL_SILVER_90')->free_bumps_per_month, $this->package('MALL_GOLD_180')->free_bumps_per_month]);
        $this->assertStringContainsString('rẻ hơn 16%', $this->package('MALL_GOLD_180')->benefits);
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/services/packages')->assertOk()->assertJsonFragment(['code' => 'MALL_GOLD_30', 'mall_tier' => 'GOLD']);
    }

    public function test_a_higher_mall_tier_runs_at_once_and_the_lower_one_runs_on_afterwards_with_its_days(): void
    {
        $bronze = $this->buy('PRO_30');
        $this->assertSame('BRONZE', $bronze->mall_tier->value);
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertJsonPath('data.is_pro', true)->assertJsonPath('data.mall_tier', 'BRONZE');
        $this->travel(10)->days();
        // The same tier waits for the one running, as before.
        $queued = $this->buy('PRO_90');
        $this->assertAt($bronze->ends_at, $queued->starts_at);
        $gold = $this->buy('MALL_GOLD_30');
        $this->assertAt(now(), $gold->starts_at);
        $this->assertAt(now()->addDays(30), $gold->ends_at);
        // Every Mall Đồng day not used yet moves behind Mall Vàng: none is lost.
        $this->assertAt($bronze->starts_at, $bronze->fresh()->starts_at);
        $this->assertAt($bronze->ends_at->copy()->addDays(30), $bronze->fresh()->ends_at);
        $this->assertAt($queued->starts_at->copy()->addDays(30), $queued->fresh()->starts_at);
        $this->assertAt($queued->ends_at->copy()->addDays(30), $queued->fresh()->ends_at);
        $this->assertSame(2, AuditLog::where('action', 'boost.mall_deferred')->count());
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertJsonPath('data.mall_tier', 'GOLD');
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/services')->assertJsonPath('data.shop.mall_tier', 'GOLD')->assertJsonPath('data.shop.free_bumps.allowance', 30);
        // A lower tier bought now waits for Mall Vàng; Mall Đồng moves behind it too.
        $silver = $this->buy('MALL_SILVER_30');
        $this->assertAt($gold->ends_at, $silver->starts_at);
        $this->assertAt($bronze->ends_at->copy()->addDays(60), $bronze->fresh()->ends_at);
        $this->assertSame(['GOLD', 'GOLD'], [$gold->fresh()->mall_tier->value, ListingBoostService::runningPro($this->shop)->mall_tier->value]);

        $this->travel(30)->days();
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertJsonPath('data.mall_tier', 'SILVER');
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/services')->assertJsonPath('data.shop.free_bumps.allowance', 15);
        $this->travel(30)->days();
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertJsonPath('data.mall_tier', 'BRONZE');
        // 20 + 90 days of Mall Đồng were left when Mall Vàng was bought.
        $this->travelTo($queued->fresh()->ends_at->copy()->subMinute());
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertJsonPath('data.mall_tier', 'BRONZE');
        $this->travel(2)->minutes();
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertJsonPath('data.is_pro', false)->assertJsonPath('data.mall_tier', null);
        $this->assertAt($gold->starts_at->copy()->addDays(30 + 30 + 20 + 90), $queued->fresh()->ends_at);
    }

    public function test_mall_vang_then_mall_bac_listings_lead_and_the_lists_filter_mall_and_trusted_shops(): void
    {
        $gold = $this->mallShop('MALL_GOLD_30', ['name' => 'Tiệm Vàng']);
        $silver = $this->mallShop('MALL_SILVER_30', ['name' => 'Tiệm Bạc', 'trusted_at' => now()]);
        $bronze = $this->mallShop('PRO_30', ['name' => 'Tiệm Đồng']);
        $plain = $this->shop;
        $plain->forceFill(['name' => 'Tiệm Thường', 'trusted_at' => now()])->save();
        $priority = $this->listing(['created_at' => now()->subDays(9)], $plain);
        $this->buy('PRIORITY_3', $priority);
        $newest = $this->listing(['created_at' => now()->subHour()], $plain);
        $ofBronze = $this->listing(['created_at' => now()->subHours(2)], $bronze);
        $ofSilver = $this->listing(['created_at' => now()->subHours(3)], $silver);
        $ofGold = $this->listing(['created_at' => now()->subHours(4)], $gold);
        $category = ['category' => $this->category->id];

        // A priority listing first, then Mall Vàng, Mall Bạc, then by renewal (Mall Đồng ranks as any shop).
        $this->assertSame([$priority->id, $ofGold->id, $ofSilver->id, $newest->id, $ofBronze->id], $this->ids($category));
        $this->assertSame([$ofGold->id, $ofSilver->id, $ofBronze->id], $this->ids([...$category, 'mall' => 1]));
        $this->assertSame([$priority->id, $ofSilver->id, $newest->id], $this->ids([...$category, 'trusted' => 1]));
        $this->assertSame([$ofSilver->id], $this->ids([...$category, 'mall' => 1, 'trusted' => 1]));
        $this->getJson('/api/v1/products?'.http_build_query([...$category, 'mall' => 'x']))->assertJsonValidationErrors('mall');
        $cards = collect($this->getJson('/api/v1/products?'.http_build_query($category))->json('data'))->keyBy('id');
        $this->assertSame(['GOLD', 'SILVER', 'BRONZE', null], [$cards[$ofGold->id]['shop']['mall_tier'], $cards[$ofSilver->id]['shop']['mall_tier'], $cards[$ofBronze->id]['shop']['mall_tier'], $cards[$newest->id]['shop']['mall_tier']]);

        $names = fn (array $query): array => collect($this->getJson('/api/v1/shops?'.http_build_query(['search' => 'Tiệm', ...$query]))->assertOk()->json('data'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['Tiệm Bạc', 'Tiệm Vàng', 'Tiệm Đồng'], $names(['mall' => 1]));
        $this->assertSame(['Tiệm Bạc', 'Tiệm Thường'], $names(['trusted' => 1]));
        $this->assertSame(['Tiệm Bạc'], $names(['mall' => 1, 'trusted' => 1]));
        $this->getJson('/api/v1/shops/'.$gold->slug)->assertJsonPath('data.mall_tier', 'GOLD');
        // Once Mall Vàng is over its listings rank as any other.
        $this->travel(31)->days();
        $this->assertNotContains($ofGold->id, $this->ids([...$category, 'mall' => 1]));
    }

    public function test_mall_bac_and_mall_vang_shops_open_more_auctions_free_each_month(): void
    {
        $this->travelTo('2026-12-10 03:00:00');
        $this->buy('MALL_SILVER_30');
        $this->assertSame(2, $this->credits()['free_left']);
        $this->buy('MALL_GOLD_30');
        $this->assertSame(4, $this->credits()['free_left']);
        $opened = array_map(fn (): string => (string) $this->openAuction($this->listing())->assertCreated()->json('data.id'), range(1, 4));
        $this->assertSame(0, $this->credits()['free_left']);
        $this->openAuction($this->listing())->assertConflict();
        // Given back before it opened: that slot is used again.
        $this->postJson("/api/v1/seller/auctions/{$opened[1]}/cancel")->assertOk();
        $this->assertSame(1, $this->credits()['free_left']);
        $this->openAuction($this->listing())->assertCreated();
        $this->assertSame([0, 1, 2, 3], AuctionCredit::where('kind', 'FREE')->orderBy('slot')->pluck('slot')->all());
        // Next month Mall Vàng is over and Mall Bạc runs: 2 free, not carried over.
        $this->travelTo('2027-01-10 03:00:00');
        $this->assertSame(['2027-01', 2], [$this->credits()['month'], $this->credits()['free_left']]);
    }

    public function test_passi_introduces_a_mall_vang_shops_listing_first(): void
    {
        $paid = $this->listing(['name' => 'Máy ảnh ưu tiên']);
        $this->buy('PRIORITY_3', $paid);
        $gold = $this->listing(['name' => 'Máy ảnh Mall Vàng', 'created_at' => now()->subDays(3)], $this->mallShop('MALL_GOLD_30'));
        $this->login(User::factory()->create());
        $ask = fn () => $this->withHeaders(['X-Assistant-Session' => 'session-0000000000000003'])->postJson('/api/v1/assistant/nudges', ['type' => 'product_spotlight'])->assertCreated();
        $this->assertSame('/products/'.$gold->slug, $ask()->json('data.replies.0.to'));
        $this->assertSame('/products/'.$paid->slug, $ask()->json('data.replies.0.to'));
    }
}
