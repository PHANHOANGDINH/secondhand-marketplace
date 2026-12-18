<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopDepositEntry;
use App\Models\ShopOrder;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\PlatformFeeService;
use App\Services\ShopDepositService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * The platform fee (3%) of an official shop is taken from its deposit when each order is settled, COD and ZaloPay
 * alike, so it is never owed: no due day, no reminders, no overdue steps, no transfer to report. What the former
 * processes left (owed fees, blocks, locks, lower visibility, COD taken away) is undone by fees:enforce.
 */
class PlatformFeeTest extends TestCase
{
    use FundsDeposits;
    use RefreshDatabase;

    private User $seller;

    private Shop $shop;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->seller = User::factory()->create();
        $this->shop = Shop::factory()->official()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE]);
        $this->admin = User::factory()->admin()->create();
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    /** A completed shop order past its return window, settled now. */
    private function settled(string $subtotal, PaymentMethod $method = PaymentMethod::COD): void
    {
        $order = Order::factory()->create(['subtotal' => $subtotal, 'discount_amount' => '0.00', 'payment_method' => $method]);
        $part = ShopOrder::factory()->create(['order_id' => $order->id, 'shop_id' => $this->shop->id, 'subtotal' => $subtotal, 'discount_amount' => '0.00', 'discount_shop' => '0.00', 'discount_platform' => '0.00']);
        $part->forceFill(['status' => ShopOrderStatus::COMPLETED, 'completed_at' => now()->subDays(4)])->save();
        if ($method === PaymentMethod::ZALOPAY) {
            Payment::factory()->create(['order_id' => $order->id, 'status' => PaymentStatus::PAID, 'paid_at' => now()]);
        }
        app(CommissionService::class)->settleDue();
    }

    private function counts(array $counts = []): array
    {
        return [...['released' => 0, 'official' => 0, 'charged' => 0, 'deposit_blocked' => 0, 'refunds_due' => 0, 'trusted' => 0], ...$counts];
    }

    public function test_every_fee_is_taken_from_the_deposit_at_settlement_and_never_owed(): void
    {
        $this->fund($this->shop, '200000.00');
        $this->settled('500000.00');
        $this->settled('1000000.00', PaymentMethod::ZALOPAY);
        // COD 15,000 and ZaloPay 30,000, both from the deposit; the platform pays the whole ZaloPay revenue.
        $this->assertSame(['payout' => '1000000.00', 'fee' => '0.00', 'balance' => '1000000.00'], CommissionService::position($this->shop->id));
        $this->assertSame('155000.00', ShopDepositService::balance($this->shop->id));
        $this->assertFalse((bool) SellerLedgerEntry::where('payment_method', 'ZALOPAY')->value('fee_withheld'));
        $this->assertSame(2, ShopDepositEntry::where('type', ShopDepositEntry::OFFSET)->count());
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'action' => 'deposit.fee_taken']);
        // Still above the low mark: nothing asked of the seller.
        $this->assertNull($this->shop->fresh()->deposit_due_at);
        $this->assertSame($this->counts(), app(PlatformFeeService::class)->enforce());

        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertOk()->assertJsonPath('data.payout_owed', '1000000.00')->assertJsonPath('data.deposit.balance', '155000.00')
            ->assertJsonPath('data.deposit.low', '50000.00')->assertJsonPath('data.deposit.minimum', '200000.00')->assertJsonPath('data.deposit.fees_taken', '45000.00')
            ->assertJsonPath('data.shop.taking_orders', true)->assertJsonPath('data.shop.fee_locked', false)
            ->assertJsonMissingPath('data.fee_owed')->assertJsonMissingPath('data.next_due')->assertJsonMissingPath('data.payment')->assertJsonMissingPath('data.claims');
        // The transfer-report routes are gone.
        $this->postJson('/api/v1/seller/finance/fee-claims', ['amount' => '1', 'reference' => 'X'])->assertNotFound();

        $this->login($this->admin);
        $url = '/api/v1/admin/finance/shops/'.$this->shop->id.'/payments';
        $this->postJson($url, ['direction' => 'TO_SHOP', 'amount' => '1000000.01', 'reference' => 'CK1'])->assertConflict();
        $this->postJson($url, ['direction' => 'TO_SHOP', 'amount' => '1000000.00', 'reference' => 'CK-ZLP'])->assertCreated()
            ->assertJsonPath('payout_owed', '0.00')->assertJsonPath('deposit.balance', '155000.00')->assertJsonMissingPath('balance');
        // Still listed: the platform holds its deposit.
        $this->getJson('/api/v1/admin/finance')->assertOk()->assertJsonPath('data.shops.0.payout_owed', '0.00')->assertJsonPath('data.shops.0.deposit_balance', '155000.00')
            ->assertJsonMissingPath('data.pending_claims')->assertJsonMissingPath('data.shops.0.balance');
    }

    public function test_the_former_processes_are_undone_once_and_an_administrators_lock_stays(): void
    {
        // Left by the previous fee processes: a listing block, a hidden shop, a lock, lower visibility, COD taken away.
        $old = Shop::factory()->create(['status' => ShopStatus::SUSPENDED, 'moderation_reason' => 'Tạm khóa tự động: phí sàn quá hạn 30 ngày', 'fee_locked_at' => now(), 'fee_listing_blocked_at' => now(), 'fee_hidden_at' => now()]);
        $steps = Shop::factory()->official()->create(['status' => ShopStatus::ACTIVE, 'fee_demoted_at' => now(), 'fee_cod_blocked_at' => now()]);
        $admin = Shop::factory()->create(['status' => ShopStatus::SUSPENDED, 'moderation_reason' => 'Bán hàng giả']);
        // A COD fee owed under the former rules (settled before fees came out of the deposit).
        $this->fund($steps, '200000.00');
        $owed = ShopOrder::factory()->create(['shop_id' => $steps->id]);
        SellerLedgerEntry::create(['shop_id' => $steps->id, 'type' => SellerLedgerEntry::ORDER, 'shop_order_id' => $owed->id, 'payment_method' => 'COD', 'fee_withheld' => false,
            'gross' => '1000000.00', 'refunds' => '0.00', 'platform_subsidy' => '0.00', 'commission_rate' => '0.0300', 'commission' => '30000.00', 'amount' => '-30000.00']);
        $this->assertSame('30000.00', CommissionService::position($steps->id)['fee']);

        $fees = app(PlatformFeeService::class);
        $this->assertSame($this->counts(['released' => 2, 'charged' => 1]), $fees->enforce());
        $this->assertSame($this->counts(), $fees->enforce());
        $old->refresh();
        $this->assertSame(ShopStatus::ACTIVE, $old->status);
        $this->assertNull($old->fee_locked_at);
        $this->assertNull($old->fee_listing_blocked_at);
        $this->assertNull($old->fee_hidden_at);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'entity_id' => $old->id, 'action' => 'shop.fee_unlocked']);
        $this->assertSame(1, $old->owner->notifications()->where('type', 'FEE_UNLOCKED')->count());
        $steps->refresh();
        $this->assertNull($steps->fee_demoted_at);
        $this->assertTrue($steps->codAvailable());
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'entity_id' => $steps->id, 'action' => 'shop.fee_restrictions_lifted']);
        // The old fee came out of the deposit like any other.
        $this->assertSame('0.00', CommissionService::position($steps->id)['fee']);
        $this->assertSame('170000.00', ShopDepositService::balance($steps->id));
        $this->assertSame(ShopStatus::SUSPENDED, $admin->fresh()->status);

        // A fee taken from the deposit never reopens a shop an administrator suspended.
        $this->fund($this->shop, '200000.00');
        $this->login($this->admin);
        $this->patchJson('/api/v1/admin/shops/'.$this->shop->id.'/status', ['expected_status' => 'ACTIVE', 'status' => 'SUSPENDED', 'reason' => 'Bán hàng giả'])->assertOk();
        $this->settled('500000.00');
        $this->assertSame($this->counts(), $fees->enforce());
        $this->assertSame(ShopStatus::SUSPENDED, $this->shop->fresh()->status);
        $this->assertSame('Bán hàng giả', $this->shop->fresh()->moderation_reason);
    }
}
