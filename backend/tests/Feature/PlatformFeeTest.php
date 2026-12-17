<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\FeePaymentClaim;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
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
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The platform fee (3%) of an official shop: withheld at once on ZaloPay orders; on COD orders owed, paid through
 * the platform's QR code by the 10th of the next month (the seller reports the transfer, an administrator confirms
 * it). Past the due day: reminded, lower visibility, then ZaloPay only; never locked. Paying lifts every step.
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
        // An official shop past its free months: the rate on every order. Tiers and exemptions: PlatformFeePolicyTest.
        config(['marketplace.fee_new_shop_free_months' => 0]);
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

    private function notifications(User $user, string $type): int
    {
        return $user->notifications()->where('type', $type)->count();
    }

    public function test_the_zalopay_fee_is_withheld_at_once_and_only_the_cod_fee_is_owed(): void
    {
        $this->settled('500000.00');
        $this->settled('1000000.00', PaymentMethod::ZALOPAY);
        $this->assertSame(['payout' => '970000.00', 'fee' => '15000.00', 'balance' => '955000.00'], CommissionService::position($this->shop->id));
        $this->assertTrue(SellerLedgerEntry::where('payment_method', 'ZALOPAY')->value('fee_withheld'));

        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertOk()->assertJsonPath('data.fee_owed', '15000.00')->assertJsonPath('data.payout_owed', '970000.00')
            ->assertJsonPath('data.balance', '955000.00')->assertJsonPath('data.overdue_fee', '0.00')->assertJsonPath('data.overdue_days', null)->assertJsonPath('data.due_day', 10)
            ->assertJsonPath('data.payment.transfer_content', 'PASSDI PHI '.$this->shop->id)->assertJsonPath('data.shop.fee_locked', false)
            ->assertJsonPath('data.policy.overdue_steps', ['remind' => 0, 'demote' => 7, 'zalopay_only' => 15]);

        // The platform pays the ZaloPay revenue less its fee; the COD fee is paid separately.
        $this->login($this->admin);
        $url = '/api/v1/admin/finance/shops/'.$this->shop->id.'/payments';
        $this->postJson($url, ['direction' => 'TO_SHOP', 'amount' => '970000.01', 'reference' => 'CK1'])->assertConflict();
        $this->postJson($url, ['direction' => 'FROM_SHOP', 'amount' => '15000.01', 'reference' => 'CK1'])->assertConflict();
        $this->postJson($url, ['direction' => 'TO_SHOP', 'amount' => '970000.00', 'reference' => 'CK-ZLP'])->assertCreated()
            ->assertJsonPath('payout_owed', '0.00')->assertJsonPath('fee_owed', '15000.00')->assertJsonMissingPath('balance');
        $this->getJson('/api/v1/admin/finance')->assertOk()->assertJsonPath('data.shops.0.fee_owed', '15000.00')->assertJsonPath('data.shops.0.payout_owed', '0.00')
            ->assertJsonMissingPath('data.shops.0.balance');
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

    /** Every count of one scheduled run, the given ones non-zero. */
    private function counts(array $counts = []): array
    {
        return [...['released' => 0, 'official' => 0, 'offset' => 0, 'reminded' => 0, 'demoted' => 0, 'zalopay_only' => 0, 'deposit_blocked' => 0, 'refunds_due' => 0, 'trusted' => 0], ...$counts];
    }

    /** A buyer checking out one item of the shop with COD. */
    private function codCheckout(): TestResponse
    {
        $buyer = User::factory()->create();
        $address = Address::factory()->for($buyer, 'user')->create();
        $cart = Cart::factory()->for($buyer, 'user')->create();
        $product = Product::factory()->active()->create(['shop_id' => $this->shop->id, 'stock_quantity' => 2, 'price' => '1000.00']);
        CartItem::factory()->for($cart)->for($product)->create(['quantity' => 1]);
        $this->login($buyer);

        return $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/checkout', ['address_id' => $address->id, 'payment_method' => 'COD']);
    }

    public function test_an_overdue_fee_goes_through_each_step_once_never_locks_and_paying_it_lifts_them_all(): void
    {
        // Settled in October (Vietnam time): due by 10 November, overdue from 11 November. No deposit to offset.
        $this->travelTo('2026-10-15 03:00:00');
        $this->settled('500000.00');
        $fees = app(PlatformFeeService::class);

        $this->travelTo('2026-11-06 03:00:00');
        $this->assertSame($this->counts(), $fees->enforce());
        $this->assertSame(['date' => '2026-11-10', 'amount' => '15000.00'], PlatformFeeService::nextDue($this->shop->id, '15000.00'));

        // Reminded from the 7th, once a month.
        $this->travelTo('2026-11-07 03:00:00');
        $this->assertSame($this->counts(['reminded' => 1]), $fees->enforce());
        $this->assertSame($this->counts(), $fees->enforce());
        $this->assertStringContainsString('10/11/2026', $this->seller->notifications()->where('type', 'FEE_DUE')->first()->data['message']);

        // 23:59 on the 10th in Vietnam is still in time; one minute later the fee is overdue: reminded, nothing more.
        $this->travelTo('2026-11-10 16:59:00');
        $this->assertSame($this->counts(), $fees->enforce());
        $this->travelTo('2026-11-10 17:00:00');
        $this->assertSame(0, PlatformFeeService::overdueDays($this->shop->id));
        $this->artisan('fees:enforce')->expectsOutputToContain('1 reminded, 0 demoted, 0 ZaloPay only')->assertSuccessful();
        $this->assertSame($this->counts(), $fees->enforce());
        $this->assertSame(1, $this->notifications($this->seller, 'FEE_OVERDUE'));

        // Day 7: lower visibility and no trusted badge; listing still works.
        $this->shop->forceFill(['trusted_at' => now()])->save();
        $this->travelTo('2026-11-17 16:59:00');
        $this->assertSame($this->counts(), $fees->enforce());
        $this->travelTo('2026-11-17 17:00:00');
        $this->assertSame($this->counts(['demoted' => 1]), $fees->enforce());
        $this->assertSame($this->counts(), $fees->enforce());
        $shop = $this->shop->fresh();
        $this->assertNotNull($shop->fee_demoted_at);
        $this->assertNull($shop->trusted_at);
        $this->assertTrue($shop->codAvailable());
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'entity_type' => 'shops', 'entity_id' => $this->shop->id, 'action' => 'shop.fee_demoted']);
        $this->assertSame(1, $this->notifications($this->seller, 'FEE_DEMOTED'));
        $this->login($this->seller);
        $product = ['name' => 'Máy ảnh cũ', 'description' => 'Còn tốt.', 'category_id' => Category::factory()->create()->id, 'price' => '1000000', 'stock_quantity' => 1, 'condition' => 'GOOD'];
        $this->postJson('/api/v1/seller/products', $product)->assertCreated();

        // Day 15: ZaloPay orders only; the shop stays public and open.
        $this->travelTo('2026-11-25 17:00:00');
        $this->assertSame($this->counts(['zalopay_only' => 1]), $fees->enforce());
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'entity_id' => $this->shop->id, 'action' => 'shop.fee_cod_blocked']);
        $this->assertSame(1, $this->notifications($this->seller, 'FEE_COD_BLOCKED'));
        $this->getJson('/api/v1/shops/'.$this->shop->slug)->assertOk();
        $this->codCheckout()->assertConflict()->assertJsonPath('code', 'COD_UNAVAILABLE')->assertJsonPath('shop_id', (string) $this->shop->id);

        // Day 61: never suspended.
        $this->travelTo('2027-01-10 17:00:00');
        $this->assertSame($this->counts(), $fees->enforce());
        $shop = $this->shop->fresh();
        $this->assertSame(ShopStatus::ACTIVE, $shop->status);
        $this->assertNull($shop->fee_locked_at);

        // The seller sees it; part of the overdue fee is not enough, the rest lifts every step.
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/finance')->assertOk()->assertJsonPath('data.shop.demoted', true)->assertJsonPath('data.shop.cod_available', false)
            ->assertJsonPath('data.shop.fee_cod_blocked', true)->assertJsonPath('data.overdue_fee', '15000.00')->assertJsonPath('data.overdue_days', 61);
        $this->login($this->admin);
        $url = '/api/v1/admin/finance/shops/'.$this->shop->id.'/payments';
        $this->postJson($url, ['direction' => 'FROM_SHOP', 'amount' => '5000.00', 'reference' => 'CK-A'])->assertCreated();
        $this->assertNotNull($this->shop->fresh()->fee_cod_blocked_at);
        $this->postJson($url, ['direction' => 'FROM_SHOP', 'amount' => '10000.00', 'reference' => 'CK-B'])->assertCreated();
        $shop = $this->shop->fresh();
        $this->assertNull($shop->fee_demoted_at);
        $this->assertNull($shop->fee_cod_blocked_at);
        $this->assertTrue($shop->codAvailable());
        $this->assertSame(1, $this->notifications($this->seller, 'FEE_UNLOCKED'));
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->admin->id, 'action' => 'shop.fee_restrictions_lifted']);
        $this->codCheckout()->assertCreated();
        $this->assertSame($this->counts(), $fees->enforce());
    }

    public function test_the_former_process_is_undone_once_and_an_administrators_lock_stays(): void
    {
        // Left by the previous fee process: a listing block, a hidden shop and a lock for the fee.
        $old = Shop::factory()->create(['status' => ShopStatus::SUSPENDED, 'moderation_reason' => 'Tạm khóa tự động: phí sàn quá hạn 30 ngày', 'fee_locked_at' => now(), 'fee_listing_blocked_at' => now(), 'fee_hidden_at' => now()]);
        $admin = Shop::factory()->create(['status' => ShopStatus::SUSPENDED, 'moderation_reason' => 'Bán hàng giả']);
        $fees = app(PlatformFeeService::class);
        $this->assertSame($this->counts(['released' => 1]), $fees->enforce());
        $this->assertSame($this->counts(), $fees->enforce());
        $old->refresh();
        $this->assertSame(ShopStatus::ACTIVE, $old->status);
        $this->assertNull($old->fee_locked_at);
        $this->assertNull($old->fee_listing_blocked_at);
        $this->assertNull($old->fee_hidden_at);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'entity_id' => $old->id, 'action' => 'shop.fee_unlocked']);
        $this->assertSame(1, $old->owner->notifications()->where('type', 'FEE_UNLOCKED')->count());
        $this->assertSame(ShopStatus::SUSPENDED, $admin->fresh()->status);

        // Paying a fee never reopens a shop an administrator suspended.
        $this->travelTo('2026-10-15 03:00:00');
        $this->settled('500000.00');
        $this->login($this->admin);
        $this->patchJson('/api/v1/admin/shops/'.$this->shop->id.'/status', ['expected_status' => 'ACTIVE', 'status' => 'SUSPENDED', 'reason' => 'Bán hàng giả'])->assertOk();
        $this->postJson('/api/v1/admin/finance/shops/'.$this->shop->id.'/payments', ['direction' => 'FROM_SHOP', 'amount' => '15000.00', 'reference' => 'CK-C'])->assertCreated();
        $this->assertSame(ShopStatus::SUSPENDED, $this->shop->fresh()->status);
        $this->assertSame('Bán hàng giả', $this->shop->fresh()->moderation_reason);
    }
}
