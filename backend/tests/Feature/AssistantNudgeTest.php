<?php

namespace Tests\Feature;

use App\Enums\AssistantNudgeType;
use App\Enums\PaymentMethod;
use App\Enums\ProductStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Enums\UserActivityAction;
use App\Events\AssistantNudgeCreated;
use App\Models\AssistantNudge;
use App\Models\Auction;
use App\Models\Bid;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use App\Models\UserActivity;
use App\Services\AssistantNudgeService;
use App\Services\AuctionNotificationService;
use App\Services\CommissionService;
use App\Services\PlatformFeeService;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Gợi ý chủ động của Passi: kích hoạt, chống làm phiền, công tắc, phát sau commit. */
class AssistantNudgeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $seller;

    private Shop $shop;

    private Category $category;

    /** @var list<AssistantNudgeCreated> */
    private array $broadcast = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->user = User::factory()->create();
        $this->seller = User::factory()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE]);
        $this->category = Category::factory()->create(['name' => 'Máy ảnh']);
        Event::listen(AssistantNudgeCreated::class, fn (AssistantNudgeCreated $event) => $this->broadcast[] = $event);
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function product(array $attributes = []): Product
    {
        return Product::factory()->active()->create(['shop_id' => $this->shop->id, 'category_id' => $this->category->id, 'name' => 'Máy ảnh phim', 'price' => '1000000.00', 'stock_quantity' => 5, ...$attributes]);
    }

    private function nudges(User $user, AssistantNudgeType $type): int
    {
        return AssistantNudge::where('user_id', $user->id)->where('type', $type)->count();
    }

    public function test_the_browser_asks_for_simple_rule_nudges_shown_at_once(): void
    {
        $product = $this->product();
        $this->login($this->user);
        $dwell = $this->postJson('/api/v1/assistant/nudges', ['type' => 'product_dwell', 'slug' => $product->slug])->assertCreated()
            ->assertJsonPath('data.type', 'product_dwell')->assertJsonCount(2, 'data.replies');
        $this->assertStringContainsString('“Máy ảnh phim”', $dwell->json('data.message'));
        $this->assertStringContainsString('1.000.000 ₫', $dwell->json('data.replies.0.question'));
        $this->assertNotNull(AssistantNudge::first()->shown_at);
        $this->postJson('/api/v1/assistant/nudges', ['type' => 'search_empty', 'keyword' => 'đèn dầu cổ'])->assertCreated()
            ->assertJsonPath('data.replies.0.label', 'Gợi ý từ khóa khác');
        // Not enough similar items yet: no price hint rather than a guess.
        $this->postJson('/api/v1/assistant/nudges', ['type' => 'price_hint', 'category_id' => $this->category->id, 'price' => '900000', 'name' => 'Máy ảnh cơ'])->assertNoContent();
        foreach (['800000.00', '1000000.00', '1200000.00'] as $price) {
            $this->product(['price' => $price]);
        }
        $hint = $this->postJson('/api/v1/assistant/nudges', ['type' => 'price_hint', 'category_id' => $this->category->id, 'price' => '2000000', 'name' => 'Máy ảnh cơ'])->assertCreated();
        $this->assertStringContainsString('đang cao hơn', $hint->json('data.message'));
        // Server-side types cannot be asked for, unknown products give nothing.
        $this->postJson('/api/v1/assistant/nudges', ['type' => 'outbid'])->assertUnprocessable();
        $this->postJson('/api/v1/assistant/nudges', ['type' => 'product_dwell', 'slug' => 'khong-co'])->assertNoContent();
        $this->assertSame([], $this->broadcast);
    }

    public function test_closing_or_putting_off_a_type_rests_it_for_twenty_four_hours(): void
    {
        $this->travelTo('2026-12-01 08:00:00');
        $this->login($this->user);
        $id = $this->postJson('/api/v1/assistant/nudges', ['type' => 'search_empty', 'keyword' => 'a'])->assertCreated()->json('data.id');
        $this->patchJson('/api/v1/assistant/nudges/'.$id, ['event' => 'dismissed'])->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson('/api/v1/assistant/nudges', ['type' => 'search_empty', 'keyword' => 'b'])->assertNoContent();
        // Another type is not affected; nor is the same type from the server.
        $this->postJson('/api/v1/assistant/nudges', ['type' => 'product_dwell', 'slug' => $this->product()->slug])->assertCreated();
        $this->travelTo('2026-12-02 07:59:00');
        $this->postJson('/api/v1/assistant/nudges', ['type' => 'search_empty', 'keyword' => 'c'])->assertNoContent();
        $this->travelTo('2026-12-02 08:00:01');
        $this->postJson('/api/v1/assistant/nudges', ['type' => 'search_empty', 'keyword' => 'd'])->assertCreated();
    }

    public function test_the_account_switch_turns_every_proactive_nudge_off(): void
    {
        $this->login($this->user);
        $this->getJson('/api/v1/profile')->assertOk()->assertJsonPath('data.proactive_suggestions', true);
        $this->patchJson('/api/v1/profile', ['proactive_suggestions' => false])->assertOk()->assertJsonPath('data.proactive_suggestions', false);
        $this->login($this->user->fresh());
        $this->postJson('/api/v1/assistant/nudges', ['type' => 'search_empty', 'keyword' => 'a'])->assertNoContent();
        $this->assertNull(app(AssistantNudgeService::class)->push($this->user->id, AssistantNudgeType::PRICE_DROP, ['name' => 'x', 'price' => '1.00', 'old_price' => '2.00'], 'k'));
        $this->getJson('/api/v1/assistant/nudges/pending')->assertOk()->assertJsonPath('data', []);
        $this->assertSame(0, AssistantNudge::count());
        $this->assertSame([], $this->broadcast);
    }

    public function test_server_nudges_are_broadcast_only_after_the_transaction_commits_and_once_per_event(): void
    {
        $service = app(AssistantNudgeService::class);
        $payload = ['slug' => 'a', 'name' => 'Đèn', 'price' => '1.00', 'old_price' => '2.00'];
        DB::transaction(function () use ($service, $payload): void {
            $service->push($this->user->id, AssistantNudgeType::PRICE_DROP, $payload, 'price:1');
            $this->assertSame([], $this->broadcast);
        });
        $this->assertCount(1, $this->broadcast);
        $this->assertSame('private-user.'.$this->user->id, $this->broadcast[0]->broadcastOn()[0]->name);
        $this->assertSame('price_drop', $this->broadcast[0]->broadcastWith()['type']);
        try {
            DB::transaction(function () use ($service, $payload): void {
                $service->push($this->user->id, AssistantNudgeType::PRICE_DROP, $payload, 'price:2');
                throw new \RuntimeException('rolled back');
            });
        } catch (\RuntimeException) {
        }
        $this->assertCount(1, $this->broadcast);
        $this->assertSame(1, AssistantNudge::count());
        // The same event again: nothing new.
        $this->assertNull($service->push($this->user->id, AssistantNudgeType::PRICE_DROP, $payload, 'price:1'));

        // Undelivered server nudges wait for the next page; shown ones do not come back; only the owner can mark.
        $this->login($this->user);
        $id = $this->getJson('/api/v1/assistant/nudges/pending')->assertOk()->assertJsonCount(1, 'data')->json('data.0.id');
        $this->patchJson('/api/v1/assistant/nudges/'.$id, ['event' => 'clicked'])->assertOk();
        $nudge = AssistantNudge::find($id);
        $this->assertNotNull($nudge->shown_at);
        $this->assertNotNull($nudge->clicked_at);
        $this->getJson('/api/v1/assistant/nudges/pending')->assertOk()->assertJsonPath('data', []);
        $this->login($this->seller);
        $this->patchJson('/api/v1/assistant/nudges/'.$id, ['event' => 'dismissed'])->assertNotFound();
    }

    public function test_price_drops_low_stock_and_new_listings_reach_people_who_showed_interest(): void
    {
        $product = $this->product();
        $cart = Cart::factory()->create(['user_id' => $this->user->id]);
        CartItem::factory()->create(['cart_id' => $cart->id, 'product_id' => $product->id]);
        $viewer = User::factory()->create();
        UserActivity::create(['user_id' => $viewer->id, 'action' => UserActivityAction::VIEW_PRODUCT, 'target_id' => $product->id]);
        $products = app(ProductService::class);

        $products->update($this->seller, $product, ['price' => '900000']);
        $this->assertSame([1, 1, 0], [$this->nudges($this->user, AssistantNudgeType::PRICE_DROP), $this->nudges($viewer, AssistantNudgeType::PRICE_DROP), $this->nudges($this->seller, AssistantNudgeType::PRICE_DROP)]);
        $products->update($this->seller, $product->fresh(), ['price' => '950000']);
        $this->assertSame(1, $this->nudges($this->user, AssistantNudgeType::PRICE_DROP));
        $products->update($this->seller, $product->fresh(), ['stock_quantity' => 2, 'expected_updated_at' => $product->fresh()->updated_at->toISOString()]);
        $this->assertSame(1, $this->nudges($this->user, AssistantNudgeType::LOW_STOCK));
        $this->assertStringContainsString('chỉ còn 2 món', $this->broadcast[array_key_last($this->broadcast)]->broadcastWith()['message']);

        // Two items of a category viewed: a new listing there is worth a word.
        $other = $this->product(['name' => 'Ống kính']);
        UserActivity::create(['user_id' => $viewer->id, 'action' => UserActivityAction::VIEW_PRODUCT, 'target_id' => $other->id]);
        $draft = $this->product(['name' => 'Máy ảnh số', 'status' => ProductStatus::DRAFT, 'published_at' => null]);
        $products->action($this->seller, $draft, 'submit');
        $this->assertSame([1, 0], [$this->nudges($viewer, AssistantNudgeType::NEW_IN_CATEGORY), $this->nudges($this->user, AssistantNudgeType::NEW_IN_CATEGORY)]);
    }

    public function test_being_outbid_keeps_the_notification_and_adds_a_nudge(): void
    {
        $auction = Auction::factory()->create(['product_id' => $this->product()->id]);
        $previous = Bid::factory()->create(['auction_id' => $auction->id, 'user_id' => $this->user->id, 'amount' => '1100000.00']);
        $newBid = Bid::factory()->create(['auction_id' => $auction->id, 'amount' => '1200000.00']);
        app(AuctionNotificationService::class)->outbid($auction->load('product'), $newBid, $previous);
        $this->assertSame(1, $this->user->notifications()->where('type', 'OUTBID')->count());
        $this->assertSame(1, $this->nudges($this->user, AssistantNudgeType::OUTBID));
        $this->assertStringContainsString('1.200.000 ₫', $this->broadcast[0]->broadcastWith()['message']);
        // Outbidding oneself is not news.
        app(AuctionNotificationService::class)->outbid($auction, $newBid, $newBid);
        $this->assertSame(1, AssistantNudge::where('type', AssistantNudgeType::OUTBID)->count());
    }

    public function test_a_cart_left_for_a_day_gets_one_nudge_per_change(): void
    {
        $this->travelTo('2026-12-01 08:00:00');
        $cart = Cart::factory()->create(['user_id' => $this->user->id]);
        $item = CartItem::factory()->create(['cart_id' => $cart->id, 'product_id' => $this->product()->id]);
        $this->travelTo('2026-12-02 07:59:00');
        $this->artisan('assistant:nudge-carts')->expectsOutputToContain('0 nudged')->assertSuccessful();
        $this->travelTo('2026-12-02 08:01:00');
        $this->artisan('assistant:nudge-carts')->expectsOutputToContain('1 nudged')->assertSuccessful();
        $this->artisan('assistant:nudge-carts')->expectsOutputToContain('0 nudged')->assertSuccessful();
        $this->assertStringContainsString('Máy ảnh phim', $this->broadcast[0]->broadcastWith()['replies'][0]['question']);
        $item->forceFill(['quantity' => 2])->save();
        $this->travelTo('2026-12-03 08:02:00');
        $this->assertSame(1, app(AssistantNudgeService::class)->abandonedCarts());
    }

    public function test_sellers_hear_about_the_official_threshold_coming_up_and_the_deposit_never_a_fee_due(): void
    {
        config(['marketplace.official_shop_revenue_threshold' => '2000000']);
        $this->travelTo('2026-10-15 03:00:00');
        $settle = function (string $subtotal): void {
            $order = Order::factory()->create(['subtotal' => $subtotal, 'discount_amount' => '0.00', 'payment_method' => PaymentMethod::COD]);
            $part = ShopOrder::factory()->create(['order_id' => $order->id, 'shop_id' => $this->shop->id, 'subtotal' => $subtotal, 'discount_amount' => '0.00', 'discount_shop' => '0.00', 'discount_platform' => '0.00']);
            $part->forceFill(['status' => ShopOrderStatus::COMPLETED, 'completed_at' => now()->subDays(4)])->save();
            app(CommissionService::class)->settleDue();
        };
        $fees = app(PlatformFeeService::class);
        $settle('1500000.00');
        $fees->enforce();
        $this->assertSame(0, $this->nudges($this->seller, AssistantNudgeType::FEE_THRESHOLD));
        // 1.7M of a personal seller's month is past 80 % of the 2M threshold: one word, once a month.
        $settle('200000.00');
        $fees->enforce();
        $fees->enforce();
        $this->assertSame(1, $this->nudges($this->seller, AssistantNudgeType::FEE_THRESHOLD));
        $question = app(AssistantNudgeService::class)->present(AssistantNudge::where('type', AssistantNudgeType::FEE_THRESHOLD)->sole())['replies'][0]['question'];
        $this->assertStringContainsString('ký quỹ 200.000 ₫', $question);
        // Official from now on: the deposit is asked for, once; each later fee comes out of it.
        $settle('300000.00');
        $fees->enforce();
        $this->assertNotNull($this->shop->fresh()->official_at);
        $this->assertSame(1, $this->nudges($this->seller, AssistantNudgeType::DEPOSIT_LOW));
        $this->travelTo('2026-10-25 03:00:00');
        $settle('1000000.00');

        // Nothing is ever owed, so there is no fee to remind of.
        $this->travelTo('2026-11-07 03:00:00');
        $fees->enforce();
        $fees->enforce();
        $this->assertSame(0, $this->nudges($this->seller, AssistantNudgeType::FEE_DUE));
        $this->assertSame(0, $this->seller->notifications()->where('type', 'FEE_DUE')->count());
        $this->assertSame(1, $this->nudges($this->seller, AssistantNudgeType::DEPOSIT_LOW));
    }

    public function test_shown_invitations_are_looked_up_by_person_or_guest_kind_and_time(): void
    {
        $indexes = collect(Schema::getIndexes('assistant_nudges'))->keyBy('name');
        $this->assertSame(['user_id', 'type', 'shown_at'], $indexes['assistant_nudges_user_type_shown_index']['columns']);
        $this->assertSame(['guest_key', 'type', 'shown_at'], $indexes['assistant_nudges_guest_type_shown_index']['columns']);
    }
}
