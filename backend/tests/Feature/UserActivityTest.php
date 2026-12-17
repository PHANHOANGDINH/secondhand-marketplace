<?php

namespace Tests\Feature;

use App\Enums\ShopSanctionType;
use App\Enums\ShopStatus;
use App\Enums\UserActivityAction;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\ShopSanction;
use App\Models\User;
use App\Models\UserActivity;
use App\Services\UserActivityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lưu 10 thao tác gần nhất và "Gợi ý cho bạn". */
class UserActivityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->user = User::factory()->create();
    }

    private function shop(array $attributes = []): Shop
    {
        return Shop::factory()->create(['status' => ShopStatus::ACTIVE, ...$attributes]);
    }

    private function product(Shop $shop, Category $category, string $price, array $attributes = []): Product
    {
        return Product::factory()->active()->create(['shop_id' => $shop->id, 'category_id' => $category->id, 'price' => $price, 'stock_quantity' => 3, ...$attributes]);
    }

    /** @return list<string> the user's actions, newest first */
    private function trail(): array
    {
        return UserActivity::where('user_id', $this->user->id)->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (UserActivity $row): string => $row->action->value.':'.($row->keyword ?? $row->target_id))->all();
    }

    public function test_the_eleventh_action_pushes_out_the_oldest_and_a_user_keeps_at_most_ten(): void
    {
        $service = app(UserActivityService::class);
        for ($i = 1; $i <= 11; $i++) {
            $this->travelTo(now()->addSecond());
            $service->record($this->user, UserActivityAction::SEARCH, keyword: "tu khoa {$i}");
        }
        $trail = $this->trail();
        $this->assertCount(10, $trail);
        $this->assertSame('search:tu khoa 11', $trail[0]);
        $this->assertSame('search:tu khoa 2', $trail[9]);
        // Another user's history is untouched.
        $other = User::factory()->create();
        $service->record($other, UserActivityAction::VIEW_SHOP, 5);
        $this->assertSame(10, UserActivity::where('user_id', $this->user->id)->count());
        $this->assertSame(1, UserActivity::where('user_id', $other->id)->count());
    }

    public function test_the_same_action_twice_in_a_row_only_refreshes_its_time(): void
    {
        $service = app(UserActivityService::class);
        $this->travelTo('2026-12-01 10:00:00');
        $service->record($this->user, UserActivityAction::VIEW_PRODUCT, 7);
        $this->travelTo('2026-12-01 10:05:00');
        $service->record($this->user, UserActivityAction::VIEW_PRODUCT, 7);
        $this->assertSame(['view_product:7'], $this->trail());
        $this->assertSame('2026-12-01 10:05:00', UserActivity::first()->updated_at->format('Y-m-d H:i:s'));
        // Not the one just before: a new row. Spaces in a keyword do not make a new search.
        $service->record($this->user, UserActivityAction::ADD_TO_CART, 7);
        $service->record($this->user, UserActivityAction::VIEW_PRODUCT, 7);
        $service->record($this->user, UserActivityAction::SEARCH, keyword: ' máy  ảnh ');
        $service->record($this->user, UserActivityAction::SEARCH, keyword: 'máy ảnh');
        $service->record($this->user, UserActivityAction::SEARCH, keyword: '   ');
        $service->record(null, UserActivityAction::VIEW_SHOP, 3);
        $this->assertSame(['search:máy ảnh', 'view_product:7', 'add_to_cart:7', 'view_product:7'], $this->trail());
    }

    public function test_viewing_searching_and_adding_to_cart_are_recorded_at_once(): void
    {
        $category = Category::factory()->create();
        $shop = $this->shop();
        $product = $this->product($shop, $category, '500000.00');
        $own = $this->product($this->shop(['owner_id' => $this->user->id]), $category, '500000.00');

        // Guests leave no trace.
        $this->getJson('/api/v1/products/'.$product->slug)->assertOk();
        $this->assertSame(0, UserActivity::count());

        $this->actingAs($this->user, 'web');
        $this->getJson('/api/v1/products/'.$product->slug)->assertOk();
        $this->getJson('/api/v1/products/'.$own->slug)->assertOk();
        $this->getJson('/api/v1/shops/'.$shop->slug)->assertOk();
        $this->getJson('/api/v1/products?q=đèn+bàn')->assertOk();
        $this->getJson('/api/v1/products?q=đèn+bàn&page=2')->assertOk();
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertCreated();
        $this->assertSame(['add_to_cart:'.$product->id, 'search:đèn bàn', 'view_shop:'.$shop->id, 'view_product:'.$product->id], $this->trail());
    }

    public function test_suggestions_follow_the_last_item_and_searches_and_never_repeat_what_was_seen(): void
    {
        $cameras = Category::factory()->create(['name' => 'Máy ảnh']);
        $lamps = Category::factory()->create(['name' => 'Nội thất']);
        $seenShop = $this->shop();
        $plain = $this->shop();
        $trusted = $this->shop(['trusted_at' => now()]);
        $seen = $this->product($seenShop, $cameras, '1000000.00', ['name' => 'Máy ảnh phim']);
        $near = $this->product($plain, $cameras, '1100000.00', ['name' => 'Ống kính cũ']);
        $nearTrusted = $this->product($trusted, $cameras, '1100000.00', ['name' => 'Thân máy cũ']);
        $tooDear = $this->product($plain, $cameras, '5000000.00', ['name' => 'Máy ảnh số']);
        $lamp = $this->product($plain, $lamps, '1000000.00', ['name' => 'Đèn bàn gỗ']);
        $this->product($plain, $lamps, '200000.00', ['name' => 'Ghế nhựa']);
        $sold = $this->product($plain, $cameras, '1000000.00', ['name' => 'Máy ảnh hết hàng', 'stock_quantity' => 0]);

        $this->actingAs($this->user, 'web');
        $this->getJson('/api/v1/products?q=đèn')->assertOk();
        $this->getJson('/api/v1/products/'.$seen->slug)->assertOk();
        $this->getJson('/api/v1/shops/'.$seenShop->slug)->assertOk();

        $response = $this->getJson('/api/v1/suggestions/for-you?limit=4')->assertOk()->assertJsonPath('data.personalized', true);
        $ids = array_map('intval', array_column($response->json('data.products'), 'id'));
        // Same category and price range first (the trusted shop a little ahead), then the searched keyword.
        $this->assertSame([$nearTrusted->id, $near->id, $lamp->id], array_slice($ids, 0, 3));
        $this->assertNotContains($seen->id, $ids);
        $this->assertNotContains($sold->id, $ids);
        $this->assertNotContains($tooDear->id, array_slice($ids, 0, 3));
        $this->assertSame((string) $seenShop->id, $response->json('data.shops.0.id'));
        $this->assertTrue($response->json('data.products.0.shop.is_trusted'));
    }

    public function test_guests_and_users_without_actions_get_best_sellers_then_the_newest(): void
    {
        $category = Category::factory()->create();
        $shop = $this->shop();
        $old = $this->product($shop, $category, '300000.00', ['published_at' => now()->subDays(20)]);
        $newest = $this->product($shop, $category, '300000.00', ['published_at' => now()]);
        $bestSeller = $this->product($shop, $category, '300000.00', ['published_at' => now()->subDays(40)]);
        OrderItem::factory()->create(['shop_order_id' => ShopOrder::factory()->completed()->create(['shop_id' => $shop->id])->id, 'product_id' => $bestSeller->id, 'quantity' => 2]);

        $guest = $this->getJson('/api/v1/suggestions/for-you')->assertOk()->assertJsonPath('data.personalized', false);
        $this->assertSame([$bestSeller->id, $newest->id, $old->id], array_slice(array_map('intval', array_column($guest->json('data.products'), 'id')), 0, 3));
        $this->assertSame((string) $shop->id, $guest->json('data.shops.0.id'));

        $this->actingAs($this->user, 'web');
        $fresh = $this->getJson('/api/v1/suggestions/for-you')->assertOk()->assertJsonPath('data.personalized', false);
        $this->assertSame($guest->json('data.products.0.id'), $fresh->json('data.products.0.id'));
    }

    public function test_a_shop_under_a_demote_sanction_comes_after_the_others_until_it_ends(): void
    {
        $cameras = Category::factory()->create(['name' => 'Máy ảnh']);
        $seenShop = $this->shop();
        $sanctioned = $this->shop();
        $plain = $this->shop();
        $seen = $this->product($seenShop, $cameras, '1000000.00');
        // Same score: the newer listing would come first, so the sanctioned shop's one is the newer.
        $further = $this->product($plain, $cameras, '1200000.00');
        $closest = $this->product($sanctioned, $cameras, '1000000.00');
        ShopSanction::create(['shop_id' => $sanctioned->id, 'type' => ShopSanctionType::DEMOTE, 'reason' => 'Không hoàn tiền',
            'starts_at' => now(), 'ends_at' => now()->addDays(3), 'created_by' => User::factory()->admin()->create()->id]);

        $this->actingAs($this->user, 'web');
        $this->getJson('/api/v1/products/'.$seen->slug)->assertOk();
        $ids = fn (): array => array_slice(array_map('intval', array_column($this->getJson('/api/v1/suggestions/for-you?limit=4')->assertOk()->json('data.products'), 'id')), 0, 2);
        $this->assertSame([$further->id, $closest->id], $ids());

        // Once the sanction ends, the closest listing comes first again.
        $this->travel(4)->days();
        $this->artisan('sanctions:lift')->assertSuccessful();
        $this->assertSame([$closest->id, $further->id], $ids());
    }

    public function test_a_shop_demoted_for_an_overdue_fee_comes_after_the_others_but_stays_listed(): void
    {
        $cameras = Category::factory()->create(['name' => 'Máy ảnh']);
        $seenShop = $this->shop();
        $demoted = $this->shop(['fee_demoted_at' => now()->subDay()]);
        $plain = $this->shop();
        $seen = $this->product($seenShop, $cameras, '1000000.00');
        // The demoted shop's listing is the closest in price and would come first otherwise.
        $closest = $this->product($demoted, $cameras, '1000000.00');
        $further = $this->product($plain, $cameras, '1200000.00');

        $this->actingAs($this->user, 'web');
        $this->getJson('/api/v1/products/'.$seen->slug)->assertOk();
        $this->getJson('/api/v1/shops/'.$demoted->slug)->assertOk();
        $this->getJson('/api/v1/shops/'.$demoted->slug)->assertOk();

        $response = $this->getJson('/api/v1/suggestions/for-you?limit=4')->assertOk();
        $ids = array_map('intval', array_column($response->json('data.products'), 'id'));
        $this->assertSame([$further->id, $closest->id], array_slice($ids, 0, 2));
        // The demoted shop was looked at most, yet it comes after the shops that are not demoted.
        $shops = array_column($response->json('data.shops'), 'id');
        $this->assertContains((string) $demoted->id, $shops);
        $this->assertSame((string) $demoted->id, end($shops));

        // Guests too: the newest listing of a demoted shop comes after an older one of another shop.
        $category = Category::factory()->create();
        $newest = $this->product($demoted, $category, '300000.00', ['published_at' => now()]);
        $older = $this->product($plain, $category, '300000.00', ['published_at' => now()->subDays(3)]);
        auth('web')->logout();
        $guest = array_map('intval', array_column($this->getJson('/api/v1/suggestions/for-you?limit=24')->assertOk()->json('data.products'), 'id'));
        $this->assertLessThan(array_search($newest->id, $guest, true), array_search($older->id, $guest, true));
    }
}
