<?php

namespace Tests\Feature;

use App\Enums\AuctionStatus;
use App\Enums\ShopStatus;
use App\Events\AssistantNudgeCreated;
use App\Models\AssistantNudge;
use App\Models\Auction;
use App\Models\AuctionWatcher;
use App\Models\Bid;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** "Nhắc tôi" phiên đấu giá sắp mở, và lời mời phiên quan tâm sắp kết thúc. */
class AuctionReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Auction $auction;

    /** @var list<AssistantNudgeCreated> */
    private array $broadcast = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 10:00:00');
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->seller = User::factory()->create();
        $shop = Shop::factory()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE]);
        $product = Product::factory()->active()->create(['shop_id' => $shop->id, 'name' => 'Bình gốm', 'stock_quantity' => 1]);
        $this->auction = Auction::factory()->create(['product_id' => $product->id, 'seller_id' => $this->seller->id, 'status' => AuctionStatus::SCHEDULED,
            'start_price' => '500000.00', 'current_price' => '500000.00', 'bid_increment' => '10000.00', 'starts_at' => '2026-12-01 11:00:00', 'ends_at' => '2026-12-01 12:00:00']);
        Event::listen(AssistantNudgeCreated::class, fn (AssistantNudgeCreated $event) => $this->broadcast[] = $event);
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function tick(): void
    {
        $this->artisan('auctions:sync --limit=100')->assertSuccessful();
        $this->artisan('assistant:auctions --limit=100')->assertSuccessful();
    }

    private function notices(User $user, string $type): int
    {
        return $user->notifications()->where('type', $type)->count();
    }

    public function test_an_upcoming_auction_takes_no_bid_before_it_opens(): void
    {
        $this->login(User::factory()->create());
        $this->postJson('/api/v1/auctions/'.$this->auction->id.'/bids', ['amount' => '510000.00'])->assertStatus(409);
        $this->assertSame(0, Bid::count());
    }

    public function test_a_reminder_comes_fifteen_minutes_before_and_when_the_auction_opens_once_each(): void
    {
        $user = User::factory()->create();
        $this->getJson('/api/v1/auctions/'.$this->auction->id.'/reminder')->assertOk()->assertJsonPath('data.reminded', false);
        $this->postJson('/api/v1/auctions/'.$this->auction->id.'/reminder')->assertUnauthorized();
        $this->login($user);
        $this->postJson('/api/v1/auctions/'.$this->auction->id.'/reminder')->assertOk()->assertJsonPath('data.reminded', true);
        $this->postJson('/api/v1/auctions/'.$this->auction->id.'/reminder')->assertOk();
        // Following the auction too: the 15-minute notification still comes once.
        AuctionWatcher::create(['auction_id' => $this->auction->id, 'user_id' => $user->id]);

        $this->travelTo('2026-12-01 10:44:00');
        $this->tick();
        $this->assertSame(0, $this->notices($user, 'AUCTION_STARTING'));
        $this->travelTo('2026-12-01 10:45:00');
        $this->tick();
        $this->artisan('auctions:remind-watchers --limit=100')->assertSuccessful();
        $this->tick();
        $this->assertSame(1, $this->notices($user, 'AUCTION_STARTING'));
        $this->assertSame(['auction_reminder'], array_map(fn ($event) => $event->broadcastWith()['type'], $this->broadcast));
        $this->assertSame('Phiên đấu giá “Bình gốm” sẽ mở lúc 18:00, giá khởi điểm 500.000 ₫.', $this->broadcast[0]->broadcastWith()['message']);

        $this->travelTo('2026-12-01 11:00:00');
        $this->tick();
        $this->tick();
        $this->assertSame(AuctionStatus::LIVE, $this->auction->fresh()->status);
        $this->assertSame(1, $this->notices($user, 'AUCTION_OPENED'));
        $this->assertStringContainsString('vừa mở, vào đặt giá nhé', $user->notifications()->where('type', 'AUCTION_OPENED')->sole()->data['message']);
        $this->assertSame(['auction_reminder', 'auction_opened'], array_map(fn ($event) => $event->broadcastWith()['type'], $this->broadcast));
        $this->assertSame('Phiên “Bình gốm” vừa mở, vào đặt giá nhé.', $this->broadcast[1]->broadcastWith()['message']);
    }

    public function test_a_reminder_set_late_or_cancelled_and_a_cancelled_auction_behave(): void
    {
        [$late, $quitter, $other] = User::factory()->count(3)->create();
        $this->login($quitter);
        $this->postJson('/api/v1/auctions/'.$this->auction->id.'/reminder')->assertOk();
        $this->deleteJson('/api/v1/auctions/'.$this->auction->id.'/reminder')->assertOk()->assertJsonPath('data.reminded', false);
        // The seller cannot be reminded of their own auction; a live auction cannot be reminded.
        $this->login($this->seller);
        $this->postJson('/api/v1/auctions/'.$this->auction->id.'/reminder')->assertStatus(409);

        // Asked five minutes before the start: reminded at once, still before it opens.
        $this->travelTo('2026-12-01 10:55:00');
        $this->login($late);
        $this->postJson('/api/v1/auctions/'.$this->auction->id.'/reminder')->assertOk();
        $this->tick();
        $this->assertSame(1, $this->notices($late, 'AUCTION_STARTING'));
        $this->assertSame(0, $this->notices($quitter, 'AUCTION_STARTING'));

        // Cancelled before it opened: nothing more for anybody.
        $this->login($other);
        $this->postJson('/api/v1/auctions/'.$this->auction->id.'/reminder')->assertOk();
        $this->auction->forceFill(['status' => AuctionStatus::CANCELLED])->save();
        $this->travelTo('2026-12-01 11:00:00');
        $this->tick();
        $this->assertSame(0, $this->notices($other, 'AUCTION_STARTING'));
        $this->assertSame(0, $this->notices($late, 'AUCTION_OPENED'));

        $live = Auction::factory()->create();
        $this->postJson('/api/v1/auctions/'.$live->id.'/reminder')->assertStatus(409);
    }

    public function test_a_reminder_is_sent_even_when_that_kind_was_put_off_but_not_with_the_switch_off(): void
    {
        [$rested, $off] = User::factory()->count(2)->create();
        $off->forceFill(['proactive_suggestions' => false])->save();
        AssistantNudge::create(['user_id' => $rested->id, 'type' => 'auction_reminder', 'payload' => []])->forceFill(['dismissed_at' => now()])->save();
        foreach ([$rested, $off] as $user) {
            $this->login($user);
            $this->postJson('/api/v1/auctions/'.$this->auction->id.'/reminder')->assertOk();
        }
        $this->travelTo('2026-12-01 10:50:00');
        $this->tick();
        $this->assertSame(1, AssistantNudge::where('user_id', $rested->id)->whereNull('dismissed_at')->count());
        // The account switch turns the bubble off; the notification asked for still comes.
        $this->assertSame(0, AssistantNudge::where('user_id', $off->id)->count());
        $this->assertSame(1, $this->notices($off, 'AUCTION_STARTING'));
    }

    public function test_people_who_bid_follow_or_looked_hear_an_auction_is_about_to_end_once(): void
    {
        [$bidder, $follower, $stranger] = User::factory()->count(3)->create();
        $this->auction->forceFill(['status' => AuctionStatus::LIVE, 'starts_at' => '2026-12-01 09:00:00', 'ends_at' => '2026-12-01 10:40:00'])->save();
        Bid::factory()->create(['auction_id' => $this->auction->id, 'user_id' => $bidder->id, 'amount' => '510000.00']);
        AuctionWatcher::create(['auction_id' => $this->auction->id, 'user_id' => $follower->id]);
        $this->artisan('assistant:auctions --limit=100')->assertSuccessful();
        $this->assertSame([], $this->broadcast);

        $this->travelTo('2026-12-01 10:15:00');
        $this->artisan('assistant:auctions --limit=100')->assertSuccessful();
        $this->artisan('assistant:auctions --limit=100')->assertSuccessful();
        $to = array_map(fn ($event) => $event->broadcastOn()[0]->name, $this->broadcast);
        sort($to);
        $expected = ['private-user.'.$bidder->id, 'private-user.'.$follower->id];
        sort($expected);
        $this->assertSame($expected, $to);
        $this->assertSame('auction_ending', $this->broadcast[0]->broadcastWith()['type']);
        $this->assertStringContainsString('sắp kết thúc lúc 17:40', $this->broadcast[0]->broadcastWith()['message']);
        $this->assertSame(0, AssistantNudge::where('user_id', $stranger->id)->count());
    }
}
