<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ReturnRequest;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use App\Services\SellerPayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Selling is free: nothing is taken from an order, the platform transfers the whole ZaloPay revenue it holds, and former deposits go back to the sellers. */
class SellerPayoutTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->seller = User::factory()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE]);
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function part(string $subtotal = '500000.00', string $shopDiscount = '0.00', string $platformDiscount = '0.00', PaymentMethod $method = PaymentMethod::COD, int $daysAgo = 4, bool $paid = true): ShopOrder
    {
        $discount = bcadd($shopDiscount, $platformDiscount, 2);
        $order = Order::factory()->create(['subtotal' => $subtotal, 'discount_amount' => $discount, 'payment_method' => $method]);
        $part = ShopOrder::factory()->create(['order_id' => $order->id, 'shop_id' => $this->shop->id, 'subtotal' => $subtotal, 'discount_amount' => $discount, 'discount_shop' => $shopDiscount, 'discount_platform' => $platformDiscount]);
        $part->forceFill(['status' => ShopOrderStatus::COMPLETED, 'completed_at' => now()->subDays($daysAgo)])->save();
        if ($method === PaymentMethod::ZALOPAY && $paid) {
            Payment::factory()->create(['order_id' => $order->id, 'status' => PaymentStatus::PAID, 'paid_at' => now()]);
        }

        return $part->fresh();
    }

    private function return(ShopOrder $part, string $status, string $refund): void
    {
        $item = OrderItem::factory()->create(['shop_order_id' => $part->id]);
        ReturnRequest::query()->insert(['order_item_id' => $item->id, 'shop_order_id' => $part->id, 'buyer_id' => $part->order->buyer_id, 'shop_id' => $this->shop->id, 'status' => $status, 'reason' => 'DAMAGED', 'description' => 'Hỏng', 'evidence' => '[]', 'quantity' => 1, 'item_amount' => $refund, 'fee_payer' => 'SELLER', 'fee_amount' => '0.00', 'refund_amount' => $refund, 'respond_by' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_figures_follow_who_holds_the_money_and_take_no_fee(): void
    {
        $part = $this->part('500000.00', '50000.00', '20000.00');
        $online = SellerPayoutService::figures($part, PaymentMethod::ZALOPAY, '0.00');
        $this->assertSame(['450000.00', '0.00', '450000.00', '20000.00'], [$online['gross'], $online['commission'], $online['amount'], $online['platform_subsidy']]);
        $this->assertSame('20000.00', SellerPayoutService::figures($part, PaymentMethod::COD, '0.00')['amount']);
        $this->assertSame('350000.00', SellerPayoutService::figures($part, PaymentMethod::ZALOPAY, '100000.00')['amount']);
        $this->assertSame('0.00', SellerPayoutService::figures($part, PaymentMethod::ZALOPAY, '999999.00')['amount']);
    }

    public function test_no_fee_is_taken_from_any_order_even_for_a_shop_that_was_official(): void
    {
        // What the former process left on the shop is not read any more.
        DB::table('shops')->where('id', $this->shop->id)->update(['official_at' => '2020-01-01 00:00:00', 'deposit_cod_blocked_at' => now(), 'fee_cod_blocked_at' => now(), 'fee_demoted_at' => now()]);
        $this->part('5000000.00');
        $this->part('3000000.00', method: PaymentMethod::ZALOPAY);
        $this->artisan('ledger:settle')->assertSuccessful();
        $this->assertSame(2, SellerLedgerEntry::where('commission', '0.00')->where('commission_rate', 0)->count());
        $this->assertSame(0, SellerLedgerEntry::where('type', '!=', SellerLedgerEntry::ORDER)->count());
        $this->assertSame('3000000.00', SellerPayoutService::payout($this->shop->id));
        $this->assertDatabaseCount('shop_deposit_entries', 0);
        $this->assertFalse(Shop::demoted()->whereKey($this->shop->id)->exists());
        // The deposit, the fee and the shop tier are gone from the API.
        $this->login($this->seller);
        $this->postJson('/api/v1/seller/deposits', ['amount' => '200000'])->assertNotFound();
        $this->getJson('/api/v1/seller/finance')->assertOk()->assertJsonMissingPath('data.deposit')->assertJsonMissingPath('data.commission_rate')->assertJsonMissingPath('data.shop.official');
    }

    public function test_settlement_waits_for_the_return_window_and_open_returns_and_runs_once(): void
    {
        $due = $this->part();
        $recent = $this->part(daysAgo: 1);
        $open = $this->part();
        $this->return($open, 'REQUESTED', '100000.00');
        $refunded = $this->part(method: PaymentMethod::ZALOPAY);
        $this->return($refunded, 'REFUNDED', '100000.00');
        $unpaid = $this->part(method: PaymentMethod::ZALOPAY, paid: false);
        $online = $this->part(method: PaymentMethod::ZALOPAY);

        $this->artisan('ledger:settle')->expectsOutput('Shop orders settled: 3')->assertSuccessful();
        $this->assertSame(0, app(SellerPayoutService::class)->settleDue());
        $entries = SellerLedgerEntry::pluck('amount', 'shop_order_id');
        $this->assertSame('0.00', $entries[$due->id]);
        $this->assertSame('400000.00', $entries[$refunded->id]);
        $this->assertSame('500000.00', $entries[$online->id]);
        $this->assertFalse($entries->has($recent->id) || $entries->has($open->id) || $entries->has($unpaid->id));
        $this->assertSame('900000.00', SellerPayoutService::payout($this->shop->id));
    }

    public function test_seller_and_admin_see_what_is_to_transfer_and_admins_record_payments(): void
    {
        $this->part();
        $this->part('1000000.00', method: PaymentMethod::ZALOPAY);
        app(SellerPayoutService::class)->settleDue();

        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertOk()->assertJsonPath('data.payout_owed', '1000000.00')->assertJsonCount(2, 'data.entries')
            ->assertJsonPath('data.entries.0.type', 'ORDER')->assertJsonPath('data.trusted_criteria.orders', 5)->assertJsonPath('data.unfinished.orders', 0);
        $this->getJson('/api/v1/admin/finance')->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->login($admin);
        $this->getJson('/api/v1/admin/finance')->assertOk()->assertJsonPath('data.orders', 2)->assertJsonPath('data.shops.0.payout_owed', '1000000.00')
            ->assertJsonPath('data.shops.0.shop.id', (string) $this->shop->id)
            // Shops' revenue is theirs, and there is no fee income any more.
            ->assertJsonMissingPath('data.gross')->assertJsonMissingPath('data.refunds')->assertJsonMissingPath('data.commission');
        $this->getJson('/api/v1/admin/finance?month='.now()->subMonthNoOverflow()->format('Y-m'))->assertOk()
            ->assertJsonPath('data.month', now()->subMonthNoOverflow()->format('Y-m'))->assertJsonPath('data.orders', 0)->assertJsonPath('data.platform_subsidy', '0.00');
        $this->getJson('/api/v1/admin/finance?month=2026-13')->assertUnprocessable()->assertJsonValidationErrors('month');
        $url = '/api/v1/admin/finance/shops/'.$this->shop->id.'/payments';
        $this->postJson($url, ['direction' => 'TO_SHOP', 'amount' => '1000000.01', 'reference' => 'CK1'])->assertConflict();
        $this->postJson($url, ['direction' => 'FROM_SHOP', 'amount' => '30000.00', 'reference' => 'CK1'])->assertUnprocessable()->assertJsonValidationErrors('direction');
        $this->postJson($url, ['direction' => 'TO_SHOP', 'amount' => '600000.00', 'reference' => 'CK-2211'])->assertCreated()
            ->assertJsonPath('data.amount', '-600000.00')->assertJsonPath('payout_owed', '400000.00');
        $this->getJson('/api/v1/admin/finance/shops/'.$this->shop->id)->assertOk()->assertJsonPath('data.payout_owed', '400000.00')
            ->assertJsonPath('data.entries.0.type', 'PAYMENT')->assertJsonPath('data.entries.0.amount', '-600000.00')
            // An order row never shows the shop's takings.
            ->assertJsonPath('data.entries.1.type', 'ORDER')->assertJsonPath('data.entries.1.amount', null)->assertJsonMissingPath('data.entries.1.gross');
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'ledger.payment_to_shop']);
        $this->assertStringContainsString('CK-2211', $this->seller->notifications()->where('type', 'LEDGER_PAYMENT')->firstOrFail()->data['message']);
    }

    public function test_the_payout_still_counts_rows_settled_under_the_former_fee(): void
    {
        $row = fn (array $data): bool => DB::table('seller_ledger_entries')->insert(['shop_id' => $this->shop->id, 'shop_order_id' => null, 'commission' => '0.00', 'fee_withheld' => false, 'reference' => null, 'created_at' => now(), 'updated_at' => now(), ...$data]);
        // 1,000,000 with 30,000 taken from the deposit; 500,000 with 15,000 withheld; 200,000 already transferred.
        $row(['type' => 'ORDER', 'shop_order_id' => $this->part()->id, 'commission' => '30000.00', 'amount' => '970000.00']);
        $row(['type' => 'PAYMENT', 'amount' => '30000.00', 'reference' => 'PHI-1']);
        $row(['type' => 'ORDER', 'shop_order_id' => $this->part()->id, 'commission' => '15000.00', 'fee_withheld' => true, 'amount' => '485000.00']);
        $row(['type' => 'PAYMENT', 'amount' => '-200000.00', 'reference' => 'CK-1']);
        $this->assertSame('1285000.00', SellerPayoutService::payout($this->shop->id));
    }

    public function test_the_remaining_deposit_goes_back_to_the_seller_once(): void
    {
        $empty = Shop::factory()->create();
        $entry = fn (Shop $shop, string $amount, string $reference): bool => DB::table('shop_deposit_entries')->insert(['user_id' => $shop->owner_id, 'shop_id' => $shop->id, 'type' => $amount[0] === '-' ? 'OFFSET' : 'TRANSFER', 'amount' => $amount, 'reference' => $reference, 'created_at' => now(), 'updated_at' => now()]);
        $entry($this->shop, '200000.00', 'BU-KQ-1');
        $entry($this->shop, '-52500.00', 'PHI-1');
        $entry($empty, '-1000.00', 'PHI-2');

        // Listing changes nothing; --apply writes once.
        $this->artisan('deposits:release')->expectsOutputToContain('1 deposits to release')->assertSuccessful();
        $this->assertDatabaseMissing('seller_ledger_entries', ['type' => 'DEPOSIT']);
        $this->artisan('deposits:release --apply')->expectsOutputToContain('1 deposits released')->assertSuccessful();
        $this->artisan('deposits:release --apply')->expectsOutputToContain('0 deposits released')->assertSuccessful();

        $this->assertSame('147500.00', SellerPayoutService::payout($this->shop->id));
        $this->assertSame(0, bccomp('0', (string) DB::table('shop_deposit_entries')->where('shop_id', $this->shop->id)->sum('amount'), 2));
        $this->assertSame(1, AuditLog::where('action', 'deposit.released')->count());
        $this->assertStringContainsString('147.500 ₫', $this->seller->notifications()->where('type', 'DEPOSIT_RELEASED')->sole()->data['message']);
        // Transferred by an administrator like any payout.
        $this->login(User::factory()->admin()->create());
        $this->postJson('/api/v1/admin/finance/shops/'.$this->shop->id.'/payments', ['direction' => 'TO_SHOP', 'amount' => '147500.00', 'reference' => 'CK-KQ'])->assertCreated()->assertJsonPath('payout_owed', '0.00');
    }
}
