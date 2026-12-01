<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Models\FeePaymentClaim;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\PlatformFeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The platform fee (3%) of every settled order, ZaloPay included, is paid by the shop through the platform's QR
 * code by the 10th of the next month; the seller reports the transfer and an administrator confirms it. A shop
 * still owing past the due day is suspended, and reopens once the overdue fee is paid.
 */
class PlatformFeeTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Shop $shop;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->seller = User::factory()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE]);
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

    private function notifications(User $user, string $type): int
    {
        return $user->notifications()->where('type', $type)->count();
    }

    public function test_zalopay_shops_get_their_full_revenue_and_owe_the_fee_like_cod_shops(): void
    {
        $this->settled('500000.00');
        $this->settled('1000000.00', PaymentMethod::ZALOPAY);
        $this->assertSame(['payout' => '1000000.00', 'fee' => '45000.00', 'balance' => '955000.00'], CommissionService::position($this->shop->id));

        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertOk()->assertJsonPath('data.fee_owed', '45000.00')->assertJsonPath('data.payout_owed', '1000000.00')
            ->assertJsonPath('data.balance', '955000.00')->assertJsonPath('data.overdue_fee', '0.00')->assertJsonPath('data.due_day', 10)
            ->assertJsonPath('data.payment.transfer_content', 'PASSDI PHI '.$this->shop->id)->assertJsonPath('data.shop.fee_locked', false);

        // The platform pays the full ZaloPay revenue; the fee is paid separately.
        $this->login($this->admin);
        $url = '/api/v1/admin/finance/shops/'.$this->shop->id.'/payments';
        $this->postJson($url, ['direction' => 'TO_SHOP', 'amount' => '1000000.01', 'reference' => 'CK1'])->assertConflict();
        $this->postJson($url, ['direction' => 'FROM_SHOP', 'amount' => '45000.01', 'reference' => 'CK1'])->assertConflict();
        $this->postJson($url, ['direction' => 'TO_SHOP', 'amount' => '1000000.00', 'reference' => 'CK-ZLP'])->assertCreated()
            ->assertJsonPath('payout_owed', '0.00')->assertJsonPath('fee_owed', '45000.00')->assertJsonPath('balance', '-45000.00');
        $this->getJson('/api/v1/admin/finance')->assertOk()->assertJsonPath('data.shops.0.fee_owed', '45000.00')->assertJsonPath('data.shops.0.payout_owed', '0.00')
            ->assertJsonPath('data.shops.0.balance', '-45000.00');
    }

    public function test_the_seller_reports_a_transfer_with_the_qr_code_and_an_administrator_confirms_or_rejects_it(): void
    {
        Storage::fake('local');
        $this->settled('1500000.00');
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertOk()->assertJsonPath('data.payment.qr_url', null);
        $this->get('/api/v1/seller/finance/fee-qr')->assertNotFound();
        Storage::disk('local')->put('platform/fee-qr.png', UploadedFile::fake()->image('qr.png', 300, 300)->getContent());
        $this->getJson('/api/v1/seller/finance')->assertJsonPath('data.payment.qr_url', '/api/v1/seller/finance/fee-qr');
        $this->get('/api/v1/seller/finance/fee-qr')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // Reported with a receipt photo; administrators are told; one open report at a time, never more than owed.
        $this->post('/api/v1/seller/finance/fee-claims', ['amount' => '45000.01', 'reference' => 'FT1'])->assertConflict();
        $this->post('/api/v1/seller/finance/fee-claims', ['amount' => '45000', 'reference' => ''])->assertUnprocessable()->assertJsonValidationErrors('reference');
        $this->post('/api/v1/seller/finance/fee-claims', ['amount' => '45000', 'reference' => 'FT1', 'receipt' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('receipt');
        $first = $this->post('/api/v1/seller/finance/fee-claims', ['amount' => '45000', 'reference' => 'FT1', 'note' => 'Chuyển từ Vietcombank', 'receipt' => UploadedFile::fake()->image('bien-lai.jpg', 400, 600)])
            ->assertCreated()->assertJsonPath('data.status', 'PENDING')->assertJsonPath('data.amount', '45000.00')->json('data');
        $this->post('/api/v1/seller/finance/fee-claims', ['amount' => '1000', 'reference' => 'FT2'])->assertConflict();
        $this->assertSame(1, $this->notifications($this->admin, 'ADMIN_FEE_CLAIM'));
        $this->assertSame('/admin/finance?claims=1', $this->admin->notifications()->first()->data['target_route']);
        $this->get($first['receipt_url'])->assertOk();
        $this->login(User::factory()->create());
        $this->get($first['receipt_url'])->assertNotFound();

        // Rejected with a reason the seller reads; a decided report cannot be decided again.
        $this->login($this->admin);
        $this->getJson('/api/v1/admin/finance')->assertJsonPath('data.pending_claims.0.id', $first['id'])->assertJsonPath('data.pending_claims.0.shop.name', $this->shop->name);
        $this->get($first['receipt_url'])->assertOk();
        $decide = '/api/v1/admin/finance/fee-claims/'.$first['id'].'/decide';
        $this->postJson($decide, ['action' => 'REJECT', 'expected_status' => 'PENDING'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($decide, ['action' => 'REJECT', 'expected_status' => 'PENDING', 'reason' => 'Không thấy khoản FT1 trong sao kê.'])->assertOk()->assertJsonPath('data.status', 'REJECTED');
        $this->postJson($decide, ['action' => 'CONFIRM', 'expected_status' => 'PENDING'])->assertConflict();
        $this->assertStringContainsString('Không thấy khoản FT1', $this->seller->notifications()->where('type', 'FEE_CLAIM_REJECTED')->first()->data['message']);

        // Reported again and confirmed: a fee payment in the ledger.
        $this->login($this->seller);
        $second = $this->postJson('/api/v1/seller/finance/fee-claims', ['amount' => '30000', 'reference' => 'FT3'])->assertCreated()->json('data');
        $this->login($this->admin);
        $this->postJson('/api/v1/admin/finance/fee-claims/'.$second['id'].'/decide', ['action' => 'CONFIRM', 'expected_status' => 'PENDING'])->assertOk()->assertJsonPath('data.status', 'CONFIRMED');
        $claim = FeePaymentClaim::findOrFail($second['id']);
        $entry = SellerLedgerEntry::findOrFail($claim->ledger_entry_id);
        $this->assertSame(['PAYMENT', '30000.00', 'FT3'], [$entry->type, (string) $entry->amount, $entry->reference]);
        $this->assertSame('15000.00', CommissionService::position($this->shop->id)['fee']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->admin->id, 'action' => 'fee_claim.confirmed']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->seller->id, 'action' => 'fee_claim.submitted']);
        $this->assertSame(1, $this->notifications($this->seller, 'LEDGER_PAYMENT'));
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertJsonPath('data.fee_owed', '15000.00')->assertJsonPath('data.claims.0.status', 'CONFIRMED')
            ->assertJsonPath('data.claims.1.status', 'REJECTED')->assertJsonPath('data.claims.1.review_reason', 'Không thấy khoản FT1 trong sao kê.');
    }

    public function test_the_fee_is_due_by_the_tenth_of_next_month_then_the_shop_is_suspended_until_it_pays(): void
    {
        // Settled in October (Vietnam time): due by 10 November.
        $this->travelTo('2026-10-15 03:00:00');
        $this->settled('500000.00');
        $this->settled('1000000.00', PaymentMethod::ZALOPAY);
        $fees = app(PlatformFeeService::class);

        $this->travelTo('2026-11-06 03:00:00');
        $this->assertSame(['locked' => 0, 'reminded' => 0], $fees->enforce());
        $this->assertSame(['date' => '2026-11-10', 'amount' => '45000.00'], PlatformFeeService::nextDue($this->shop->id, '45000.00'));

        // Reminded from the 7th, once a month.
        $this->travelTo('2026-11-07 03:00:00');
        $this->assertSame(['locked' => 0, 'reminded' => 1], $fees->enforce());
        $this->assertSame(['locked' => 0, 'reminded' => 0], $fees->enforce());
        $this->assertStringContainsString('10/11/2026', $this->seller->notifications()->where('type', 'FEE_DUE')->first()->data['message']);

        // 23:59 on the 10th in Vietnam is still in time; one minute later the shop is suspended.
        $this->travelTo('2026-11-10 16:59:00');
        $this->assertSame(0, $fees->enforce()['locked']);
        $this->travelTo('2026-11-10 17:00:00');
        $this->settled('2000000.00');
        $this->assertSame('45000.00', PlatformFeeService::overdue($this->shop->id));
        $this->artisan('fees:enforce')->expectsOutputToContain('1 suspended')->assertSuccessful();
        $shop = $this->shop->fresh();
        $this->assertSame(ShopStatus::SUSPENDED, $shop->status);
        $this->assertNotNull($shop->fee_locked_at);
        $this->assertStringContainsString('45.000 ₫', $shop->moderation_reason);
        $this->assertSame(1, $this->notifications($this->seller, 'FEE_LOCKED'));
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'entity_type' => 'shops', 'entity_id' => $this->shop->id, 'action' => 'shop.fee_locked']);
        $this->assertSame(0, $fees->enforce()['locked']);

        // The locked seller still sees the finance page and pays; part of the overdue fee is not enough.
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertOk()->assertJsonPath('data.shop.fee_locked', true)->assertJsonPath('data.overdue_fee', '45000.00')
            ->assertJsonPath('data.fee_owed', '105000.00')->assertJsonPath('data.next_due', ['date' => '2026-12-10', 'amount' => '105000.00']);
        $this->login($this->admin);
        $url = '/api/v1/admin/finance/shops/'.$this->shop->id.'/payments';
        $this->postJson($url, ['direction' => 'FROM_SHOP', 'amount' => '20000.00', 'reference' => 'CK-A'])->assertCreated();
        $this->assertSame(ShopStatus::SUSPENDED, $this->shop->fresh()->status);
        $this->postJson($url, ['direction' => 'FROM_SHOP', 'amount' => '25000.00', 'reference' => 'CK-B'])->assertCreated();
        $shop = $this->shop->fresh();
        $this->assertSame(ShopStatus::ACTIVE, $shop->status);
        $this->assertNull($shop->fee_locked_at);
        $this->assertSame(1, $this->notifications($this->seller, 'FEE_UNLOCKED'));
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->admin->id, 'action' => 'shop.fee_unlocked']);
        // November's fee (60.000 ₫) is due by 10 December.
        $this->assertSame('0.00', PlatformFeeService::overdue($this->shop->id));
        $this->travelTo('2026-12-10 17:00:00');
        $this->assertSame(1, $fees->enforce()['locked']);
    }

    public function test_paying_the_fee_does_not_reopen_a_shop_suspended_by_an_administrator(): void
    {
        $this->travelTo('2026-10-15 03:00:00');
        $this->settled('500000.00');
        $this->travelTo('2026-11-11 03:00:00');
        app(PlatformFeeService::class)->enforce();
        $this->assertNotNull($this->shop->fresh()->fee_locked_at);

        // An administrator's decision replaces the automatic lock.
        $this->login($this->admin);
        $this->patchJson('/api/v1/admin/shops/'.$this->shop->id.'/status', ['expected_status' => 'SUSPENDED', 'status' => 'ACTIVE', 'reason' => 'Gia hạn phí sàn'])->assertOk();
        $this->assertNull($this->shop->fresh()->fee_locked_at);
        $this->patchJson('/api/v1/admin/shops/'.$this->shop->id.'/status', ['expected_status' => 'ACTIVE', 'status' => 'SUSPENDED', 'reason' => 'Bán hàng giả'])->assertOk();
        $this->postJson('/api/v1/admin/finance/shops/'.$this->shop->id.'/payments', ['direction' => 'FROM_SHOP', 'amount' => '15000.00', 'reference' => 'CK-C'])->assertCreated();
        $this->assertSame(ShopStatus::SUSPENDED, $this->shop->fresh()->status);
        $this->assertSame('Bán hàng giả', $this->shop->fresh()->moderation_reason);
    }
}
