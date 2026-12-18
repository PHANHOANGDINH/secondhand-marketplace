<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ReturnRequest;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\ShopDepositService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** Platform commission (3% by default) settled after the return window, taken from the deposit, and the balance with each shop. */
class CommissionTest extends TestCase
{
    use FundsDeposits;
    use RefreshDatabase;

    private User $seller;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        // An official shop with a deposit large enough for every fee here. Tiers and the deposit: PlatformFeePolicyTest.
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->seller = User::factory()->create();
        $this->shop = Shop::factory()->official()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE]);
        $this->fund($this->shop, '1000000.00');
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

    public function test_figures_follow_who_holds_the_money(): void
    {
        $part = $this->part('500000.00', '50000.00', '20000.00');
        $online = CommissionService::figures($part, PaymentMethod::ZALOPAY, '0.00');
        $this->assertSame(['450000.00', '13500.00', '436500.00', '20000.00'], [$online['gross'], $online['commission'], $online['amount'], $online['platform_subsidy']]);
        $cash = CommissionService::figures($part, PaymentMethod::COD, '0.00');
        $this->assertSame(['13500.00', '6500.00'], [$cash['commission'], $cash['amount']]);
        $refunded = CommissionService::figures($part, PaymentMethod::COD, '100000.00');
        $this->assertSame(['10500.00', '9500.00'], [$refunded['commission'], $refunded['amount']]);
        $this->assertSame('0.00', CommissionService::figures($part, PaymentMethod::ZALOPAY, '999999.00')['commission']);
    }

    public function test_settlement_waits_for_the_return_window_and_open_returns_and_runs_once(): void
    {
        $due = $this->part();
        $recent = $this->part(daysAgo: 1);
        $open = $this->part();
        $this->return($open, 'REQUESTED', '100000.00');
        $refunded = $this->part();
        $this->return($refunded, 'REFUNDED', '100000.00');
        $unpaid = $this->part(method: PaymentMethod::ZALOPAY, paid: false);
        $online = $this->part(method: PaymentMethod::ZALOPAY);

        $this->artisan('ledger:settle')->expectsOutput('Shop orders settled: 3')->assertSuccessful();
        $this->assertSame(0, app(CommissionService::class)->settleDue());
        $entries = SellerLedgerEntry::pluck('amount', 'shop_order_id');
        $this->assertSame('-15000.00', $entries[$due->id]);
        $this->assertSame('-12000.00', $entries[$refunded->id]);
        $this->assertSame('485000.00', $entries[$online->id]);
        $this->assertFalse($entries->has($recent->id) || $entries->has($open->id) || $entries->has($unpaid->id));
        // Each fee is taken from the deposit (a fee PAYMENT + here): the shop owes nothing, the ZaloPay revenue is paid in full.
        $this->assertSame(['15000.00', '12000.00', '15000.00'], SellerLedgerEntry::where('type', 'PAYMENT')->orderBy('id')->pluck('amount')->all());
        $this->assertSame(['payout' => '500000.00', 'fee' => '0.00', 'balance' => '500000.00'], CommissionService::position($this->shop->id));
        $this->assertSame('958000.00', ShopDepositService::balance($this->shop->id));
    }

    public function test_seller_and_admin_see_the_balance_and_admins_record_payments(): void
    {
        $this->part();
        $this->part('1000000.00', method: PaymentMethod::ZALOPAY);
        app(CommissionService::class)->settleDue();

        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertOk()->assertJsonPath('data.balance', '1000000.00')->assertJsonPath('data.payout_owed', '1000000.00')
            ->assertJsonPath('data.deposit.balance', '955000.00')->assertJsonPath('data.deposit.fees_taken', '45000.00')->assertJsonPath('data.deposit.entries.0.type', 'OFFSET')
            ->assertJsonPath('data.deposit.entries.0.balance_after', '955000.00')->assertJsonPath('data.deposit.entries.2.type', 'DEPOSIT')
            ->assertJsonPath('data.commission_rate', '0.0300')->assertJsonCount(4, 'data.entries')->assertJsonPath('data.entries.1.type', 'ORDER')
            ->assertJsonMissingPath('data.fee_owed');
        $this->getJson('/api/v1/admin/finance')->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->login($admin);
        $this->getJson('/api/v1/admin/finance')->assertOk()->assertJsonPath('data.orders', 2)->assertJsonPath('data.commission', '45000.00')
            ->assertJsonPath('data.net', '45000.00')->assertJsonPath('data.shops.0.payout_owed', '1000000.00')->assertJsonPath('data.shops.0.deposit_balance', '955000.00')
            ->assertJsonPath('data.shops.0.shop.id', (string) $this->shop->id)->assertJsonPath('data.shops.0.shop.taking_orders', true)->assertJsonMissingPath('data.shops.0.fee_owed')
            // Shops' revenue is theirs: no merchandise totals and no balance for the admin.
            ->assertJsonMissingPath('data.gross')->assertJsonMissingPath('data.refunds')->assertJsonMissingPath('data.shops.0.balance');
        // The month picker sends ?month=YYYY-MM: this month counts the orders, another month has none.
        $this->getJson('/api/v1/admin/finance?month='.now()->format('Y-m'))->assertOk()->assertJsonPath('data.orders', 2);
        $this->getJson('/api/v1/admin/finance?month='.now()->subMonthNoOverflow()->format('Y-m'))->assertOk()
            ->assertJsonPath('data.month', now()->subMonthNoOverflow()->format('Y-m'))->assertJsonPath('data.orders', 0)->assertJsonPath('data.commission', '0.00');
        $this->getJson('/api/v1/admin/finance?month=')->assertOk()->assertJsonPath('data.month', now()->format('Y-m'));
        $this->getJson('/api/v1/admin/finance?month=2026-13')->assertUnprocessable()->assertJsonValidationErrors('month');
        $url = '/api/v1/admin/finance/shops/'.$this->shop->id.'/payments';
        $this->postJson($url, ['direction' => 'TO_SHOP', 'amount' => '1000000.01', 'reference' => 'CK1'])->assertConflict();
        // The fee is never owed: there is no payment from the shop to record.
        $this->postJson($url, ['direction' => 'FROM_SHOP', 'amount' => '30000.00', 'reference' => 'CK1'])->assertUnprocessable()->assertJsonValidationErrors('direction');
        $this->postJson($url, ['direction' => 'TO_SHOP', 'amount' => '600000.00', 'reference' => 'CK-2211'])->assertCreated()
            ->assertJsonPath('data.amount', '-600000.00')->assertJsonPath('payout_owed', '400000.00')->assertJsonPath('deposit.balance', '955000.00')->assertJsonMissingPath('balance');
        $this->getJson('/api/v1/admin/finance/shops/'.$this->shop->id)->assertOk()->assertJsonPath('data.payout_owed', '400000.00')->assertJsonMissingPath('data.balance')
            ->assertJsonPath('data.deposit.fees_taken', '45000.00')->assertJsonPath('data.deposit_entries.0.type', 'OFFSET')
            ->assertJsonPath('data.entries.0.type', 'PAYMENT')->assertJsonPath('data.entries.0.amount', '-600000.00')
            // An order row shows the fee charged, not the shop's takings or what they did to its balance.
            ->assertJsonPath('data.entries.2.type', 'ORDER')->assertJsonPath('data.entries.2.amount', null)->assertJsonMissingPath('data.entries.2.gross')->assertJsonMissingPath('data.entries.2.refunds');
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'ledger.payment_to_shop']);
        $this->assertStringContainsString('CK-2211', $this->seller->notifications()->where('type', 'LEDGER_PAYMENT')->firstOrFail()->data['message']);
    }
}
