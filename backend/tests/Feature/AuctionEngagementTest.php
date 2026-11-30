<?php

namespace Tests\Feature;

use App\Enums\AuctionStatus;
use App\Events\AuctionBidPlaced;
use App\Models\Auction;
use App\Models\AuctionWatcher;
use App\Models\User;
use App\Services\AuctionWatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Soft close against last-second sniping, following auctions, and reminders to followers. */
class AuctionEngagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        config(['auctions.anti_snipe_seconds' => 60]);
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    public function test_a_late_bid_extends_the_end_and_the_new_end_is_broadcast(): void
    {
        $this->freezeTime();
        $auction = Auction::factory()->create(['ends_at' => now()->addSeconds(30)]);
        Event::fake([AuctionBidPlaced::class]);
        $this->login(User::factory()->create());
        $this->postJson('/api/v1/auctions/'.$auction->id.'/bids', ['amount' => '100.00'])->assertCreated();
        $this->assertTrue($auction->fresh()->ends_at->equalTo(now()->addSeconds(60)));
        Event::assertDispatched(AuctionBidPlaced::class, fn ($event) => $event->broadcastWith()['ends_at'] === now()->addSeconds(60)->toISOString());

        $calm = Auction::factory()->create(['ends_at' => now()->addMinutes(5)]);
        $this->postJson('/api/v1/auctions/'.$calm->id.'/bids', ['amount' => '100.00'])->assertCreated();
        $this->assertTrue($calm->fresh()->ends_at->equalTo(now()->addMinutes(5)));

        config(['auctions.anti_snipe_seconds' => 0]);
        $off = Auction::factory()->create(['ends_at' => now()->addSeconds(10)]);
        $this->postJson('/api/v1/auctions/'.$off->id.'/bids', ['amount' => '100.00'])->assertCreated();
        $this->assertTrue($off->fresh()->ends_at->equalTo(now()->addSeconds(10)));
    }

    public function test_buyers_follow_and_unfollow_and_everyone_sees_the_count(): void
    {
        $auction = Auction::factory()->create();
        $url = '/api/v1/auctions/'.$auction->id.'/watch';
        $this->getJson($url)->assertOk()->assertJsonPath('data.watching', false)->assertJsonPath('data.watchers_count', 0);
        $this->postJson($url)->assertUnauthorized();

        $this->login(User::factory()->create());
        $this->postJson($url)->assertOk()->assertJsonPath('data.watching', true)->assertJsonPath('data.watchers_count', 1);
        $this->postJson($url)->assertOk()->assertJsonPath('data.watchers_count', 1);
        $this->getJson($url)->assertJsonPath('data.watching', true);
        $this->deleteJson($url)->assertOk()->assertJsonPath('data.watching', false)->assertJsonPath('data.watchers_count', 0);

        $this->login(User::findOrFail($auction->seller_id));
        $this->postJson($url)->assertConflict();
        $ended = Auction::factory()->create(['status' => AuctionStatus::ENDED]);
        $this->login(User::factory()->create());
        $this->postJson('/api/v1/auctions/'.$ended->id.'/watch')->assertConflict();
    }

    public function test_followers_are_reminded_once_before_the_start_and_before_the_end(): void
    {
        $fan = User::factory()->create();
        $soon = Auction::factory()->create(['status' => AuctionStatus::SCHEDULED, 'starts_at' => now()->addMinutes(10), 'ends_at' => now()->addHours(2)]);
        $later = Auction::factory()->create(['status' => AuctionStatus::SCHEDULED, 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2)]);
        $ending = Auction::factory()->create(['ends_at' => now()->addMinutes(5)]);
        foreach ([$soon, $later, $ending] as $auction) {
            AuctionWatcher::create(['auction_id' => $auction->id, 'user_id' => $fan->id]);
        }

        $this->artisan('auctions:remind-watchers')->expectsOutput('Reminders sent: 2')->assertSuccessful();
        $this->assertSame(0, app(AuctionWatchService::class)->remind());
        $types = $fan->notifications()->get()->pluck('data.type')->sort()->values()->all();
        $this->assertSame(['AUCTION_ENDING', 'AUCTION_STARTING'], $types);
        $starting = $fan->notifications()->get()->firstWhere('data.type', 'AUCTION_STARTING');
        $this->assertSame('/auctions/'.$soon->id, $starting->data['target_route']);
        $this->assertStringContainsString('bắt đầu lúc', $starting->data['message']);
        $this->assertNull(AuctionWatcher::where('auction_id', $later->id)->value('start_reminded_at'));
    }
}
