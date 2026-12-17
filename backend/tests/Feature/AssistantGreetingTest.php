<?php

namespace Tests\Feature;

use App\Enums\AuctionStatus;
use App\Enums\ShopStatus;
use App\Models\AssistantNudge;
use App\Models\Auction;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Passi chào khi vào sàn và mời theo ngữ cảnh: mẫu câu, mỗi phiên, giới hạn, khách, không gọi Gemini. */
class AssistantGreetingTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->travelTo('2026-12-01 01:30:00');
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->shop = Shop::factory()->create(['name' => 'Tiệm Cũ', 'status' => ShopStatus::ACTIVE]);
        $this->category = Category::factory()->create(['name' => 'Máy ảnh']);
    }

    protected function tearDown(): void
    {
        // Greetings and invitations are templates: Gemini is never called for them.
        Http::assertNothingSent();
        parent::tearDown();
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function product(array $attributes = [], ?Shop $shop = null): Product
    {
        return Product::factory()->active()->create(['shop_id' => ($shop ?? $this->shop)->id, 'category_id' => $this->category->id, 'name' => 'Máy ảnh phim', 'price' => '1000000.00', 'stock_quantity' => 5, ...$attributes]);
    }

    private function greet(string $session, ?string $guest = 'guest-key-000000000001'): TestResponse
    {
        return $this->withHeaders(['X-Assistant-Session' => $session, 'X-Guest-Key' => $guest ?? ''])->getJson('/api/v1/assistant/greeting');
    }

    private function ask(string $session, array $body, ?string $guest = 'guest-key-000000000001'): TestResponse
    {
        return $this->withHeaders(['X-Assistant-Session' => $session, 'X-Guest-Key' => $guest ?? ''])->postJson('/api/v1/assistant/nudges', $body);
    }

    public function test_a_first_time_guest_is_welcomed_once_a_session_then_offers_by_the_time_of_day(): void
    {
        $welcome = $this->greet('session-0000000000000001')->assertCreated()->assertJsonPath('data.type', 'greet_new')
            ->assertJsonPath('data.message', 'Chào bạn! Mình là trợ lý của sàn. Bạn đang tìm món gì? Mình gợi ý giúp nhé.');
        $this->assertSame(['Xem món mới', 'Tìm theo ngân sách', 'Mình muốn bán đồ'], array_column($welcome->json('data.replies'), 'label'));
        $this->assertSame(['/products?sort=newest', '/products?sort=price_asc', '/seller/shop'], array_column($welcome->json('data.replies'), 'to'));
        $this->assertNotNull(AssistantNudge::sole()->shown_at);
        $this->assertNull(AssistantNudge::sole()->user_id);
        // Once a session; no session key, no greeting.
        $this->greet('session-0000000000000001')->assertNoContent();
        $this->withHeaders(['X-Assistant-Session' => ''])->getJson('/api/v1/assistant/greeting')->assertNoContent();

        // The same guest in a new session is no longer new: customer offers, greeted by the time of day (08:30 here).
        Voucher::factory()->create();
        Voucher::factory()->create(['visibility' => Voucher::PRIVATE]);
        $this->greet('session-0000000000000002')->assertCreated()->assertJsonPath('data.type', 'greet_offers')
            ->assertJsonPath('data.message', 'Chào buổi sáng! Hôm nay có 1 ưu đãi khách hàng, bạn xem thử không?');
        $this->travelTo('2026-12-01 12:30:00');
        $this->greet('session-0000000000000003')->assertCreated()->assertJsonPath('data.message', 'Chào buổi tối! Hôm nay có 1 ưu đãi khách hàng, bạn xem thử không?');
    }

    public function test_a_guest_closes_a_greeting_with_its_own_key_and_that_kind_rests_for_a_day(): void
    {
        Voucher::factory()->create();
        $this->greet('session-0000000000000001')->assertCreated();
        $id = $this->greet('session-0000000000000002')->assertCreated()->assertJsonPath('data.type', 'greet_offers')->json('data.id');
        $this->withHeaders(['X-Guest-Key' => 'guest-key-999999999999'])->patchJson('/api/v1/assistant/nudges/'.$id, ['event' => 'dismissed'])->assertNotFound();
        $this->withHeaders(['X-Guest-Key' => 'guest-key-000000000001'])->patchJson('/api/v1/assistant/nudges/'.$id, ['event' => 'dismissed'])->assertOk();
        $this->greet('session-0000000000000003')->assertNoContent();
        $this->travel(24)->hours();
        $this->travel(1)->minute();
        $this->greet('session-0000000000000004')->assertCreated()->assertJsonPath('data.type', 'greet_offers');
    }

    public function test_a_returning_user_hears_about_the_item_seen_last_and_new_similar_listings(): void
    {
        $user = User::factory()->create(['name' => 'Lan']);
        $seen = $this->product();
        $this->login($user);
        $this->getJson('/api/v1/products/'.$seen->slug)->assertOk();
        $this->travel(2)->hours();
        $this->product(['name' => 'Máy ảnh số', 'published_at' => now()]);
        $this->product(['name' => 'Ống kính', 'published_at' => now()]);

        $back = $this->greet('session-0000000000000001', null)->assertCreated()->assertJsonPath('data.type', 'greet_return')
            ->assertJsonPath('data.message', 'Chào Lan, món “Máy ảnh phim” vẫn còn đó, thêm 2 món tương tự mới đăng.');
        $this->assertSame('/products/'.$seen->slug, $back->json('data.replies.0.to'));
        $this->assertSame('Gợi ý khác', $back->json('data.replies.1.label'));
        $this->assertStringContainsString('“Máy ảnh phim”', $back->json('data.replies.1.question'));
        $this->assertSame($user->id, AssistantNudge::sole()->user_id);

        // A shop demoted for an overdue fee is not offered: nothing else to say, so no greeting.
        $this->shop->forceFill(['fee_demoted_at' => now()])->save();
        $this->greet('session-0000000000000002', null)->assertNoContent();
        // The account switch turns greetings off.
        $this->shop->forceFill(['fee_demoted_at' => null])->save();
        $user->forceFill(['proactive_suggestions' => false])->save();
        $this->login($user->fresh());
        $this->greet('session-0000000000000003', null)->assertNoContent();
    }

    public function test_auctions_opening_today_are_announced_naming_the_one_the_user_looked_at(): void
    {
        $other = Shop::factory()->create(['status' => ShopStatus::ACTIVE, 'fee_demoted_at' => now()]);
        $make = fn (Product $product, string $start): Auction => Auction::factory()->create(['product_id' => $product->id, 'status' => AuctionStatus::SCHEDULED, 'starts_at' => $start, 'ends_at' => '2026-12-01 23:00:00']);
        $first = $make($this->product(['name' => 'Đồng hồ cổ']), '2026-12-01 05:00:00');
        $looked = $make($this->product(['name' => 'Bình gốm']), '2026-12-01 08:00:00');
        // Tomorrow (Vietnam time) and a demoted shop's auction are not counted.
        $make($this->product(['name' => 'Ngày mai']), '2026-12-01 18:00:00');
        $make($this->product(['name' => 'Bị hạ hạng'], $other), '2026-12-01 06:00:00');

        $guest = $this->greet('session-0000000000000001')->assertCreated();
        $this->greet('session-0000000000000002')->assertCreated()->assertJsonPath('data.type', 'greet_auctions')
            ->assertJsonPath('data.message', 'Sắp có 2 phiên đấu giá mở trong hôm nay, sớm nhất là “Đồng hồ cổ” lúc 12:00.')
            ->assertJsonPath('data.replies', [['label' => 'Xem lịch đấu giá', 'to' => '/auctions']]);
        $this->assertSame('greet_new', $guest->json('data.type'));

        $user = User::factory()->create();
        $this->login($user);
        $this->getJson('/api/v1/products/'.$looked->product->slug)->assertOk();
        $this->greet('session-0000000000000003', null)->assertCreated()->assertJsonPath('data.type', 'greet_auctions')
            ->assertJsonPath('data.message', 'Sắp có 2 phiên đấu giá mở trong hôm nay, có món “Bình gốm” bạn từng xem.')
            ->assertJsonPath('data.replies.1', ['label' => 'Nhắc tôi', 'action' => 'remind', 'auction_id' => (string) $looked->id]);
        $this->assertNotSame((string) $first->id, (string) $looked->id);
    }

    public function test_three_invitations_a_session_and_the_greeting_does_not_count(): void
    {
        $this->login(User::factory()->create());
        $this->product();
        $this->greet('session-0000000000000001', null)->assertCreated();
        foreach (['a', 'b', 'c'] as $keyword) {
            $this->ask('session-0000000000000001', ['type' => 'search_empty', 'keyword' => $keyword], null)->assertCreated();
        }
        $this->ask('session-0000000000000001', ['type' => 'search_empty', 'keyword' => 'd'], null)->assertNoContent();
        $this->ask('session-0000000000000002', ['type' => 'search_empty', 'keyword' => 'e'], null)->assertCreated();
    }

    public function test_product_pages_compare_with_the_average_and_announce_an_upcoming_auction(): void
    {
        foreach (range(1, 3) as $i) {
            $this->product(['name' => 'Máy '.$i]);
        }
        $cheap = $this->product(['name' => 'Máy rẻ', 'price' => '800000.00']);
        $this->ask('session-0000000000000001', ['type' => 'product_dwell', 'slug' => $cheap->slug])->assertCreated()
            ->assertJsonPath('data.message', 'Món “Máy rẻ” đang rẻ hơn 20% so với giá trung bình trên sàn. Bạn muốn mình so kỹ hơn không?');

        $soon = $this->product(['name' => 'Bình gốm']);
        $auction = Auction::factory()->create(['product_id' => $soon->id, 'status' => AuctionStatus::SCHEDULED, 'start_price' => '500000.00', 'current_price' => '500000.00', 'bid_increment' => '10000.00', 'starts_at' => '2026-12-01 05:00:00', 'ends_at' => '2026-12-01 09:00:00']);
        $this->ask('session-0000000000000001', ['type' => 'auction_upcoming', 'slug' => $soon->slug])->assertCreated()
            ->assertJsonPath('data.message', 'Món này sẽ lên sàn đấu giá lúc 12:00, giá khởi điểm 500.000 ₫.')
            ->assertJsonPath('data.replies', [['label' => 'Xem phiên', 'to' => '/auctions/'.$auction->id]]);
        $this->login(User::factory()->create());
        $this->ask('session-0000000000000002', ['type' => 'auction_upcoming', 'slug' => $soon->slug], null)->assertCreated()
            ->assertJsonPath('data.replies.0', ['label' => 'Nhắc tôi', 'action' => 'remind', 'auction_id' => (string) $auction->id]);
        // No auction coming: nothing to say. A demoted shop's listing: never offered.
        $this->ask('session-0000000000000002', ['type' => 'auction_upcoming', 'slug' => $cheap->slug], null)->assertNoContent();
        $this->shop->forceFill(['fee_demoted_at' => now()])->save();
        $this->ask('session-0000000000000003', ['type' => 'product_dwell', 'slug' => $cheap->slug], null)->assertNoContent();
    }

    public function test_the_cart_invites_to_combine_one_shop_and_mentions_vouchers_that_apply(): void
    {
        $user = User::factory()->create();
        $inCart = $this->product();
        $this->product(['name' => 'Ống kính']);
        $this->product(['name' => 'Chân máy']);
        CartItem::factory()->create(['cart_id' => Cart::factory()->create(['user_id' => $user->id])->id, 'product_id' => $inCart->id]);
        Voucher::factory()->create(['min_order' => '0.00']);
        // Guests have no cart.
        $this->ask('session-0000000000000001', ['type' => 'cart_combine'])->assertNoContent();
        $this->login($user);
        $this->ask('session-0000000000000001', ['type' => 'cart_combine'], null)->assertCreated()
            ->assertJsonPath('data.message', 'Gian hàng Tiệm Cũ còn 2 món khác, thêm vào giỏ để gộp một đơn nhé. Bạn cũng có 1 mã giảm giá dùng được cho giỏ này.')
            ->assertJsonPath('data.replies.0', ['label' => 'Xem gian hàng', 'to' => '/shops/'.$this->shop->slug]);
    }
}
