<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Models\Auction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use App\Services\ReturnService;
use App\Services\SellerPayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Returns after delivery, policy B: the buyer pays a fee only when the return is their own choice. */
class ReturnTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $buyer;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        Storage::fake('local');
        $this->seller = User::factory()->create();
        $this->buyer = User::factory()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE]);
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    /** A delivered order part with one line per price; discount spread over the part. */
    private function delivered(array $prices = ['500000.00'], string $discount = '0.00', PaymentMethod $method = PaymentMethod::COD, ?string $completedAt = null): ShopOrder
    {
        $subtotal = array_reduce($prices, fn (string $sum, string $price): string => bcadd($sum, $price, 2), '0.00');
        $order = Order::factory()->create(['buyer_id' => $this->buyer->id, 'subtotal' => $subtotal, 'discount_amount' => $discount, 'payment_method' => $method]);
        $part = ShopOrder::factory()->create(['order_id' => $order->id, 'shop_id' => $this->shop->id, 'subtotal' => $subtotal, 'discount_amount' => $discount]);
        foreach ($prices as $price) {
            $product = Product::factory()->create(['shop_id' => $this->shop->id, 'price' => $price, 'status' => ProductStatus::SOLD, 'stock_quantity' => 0]);
            OrderItem::factory()->create(['shop_order_id' => $part->id, 'product_id' => $product->id]);
        }
        $part->forceFill(['status' => ShopOrderStatus::COMPLETED, 'completed_at' => $completedAt ?? now()])->save();
        if ($method === PaymentMethod::ZALOPAY) {
            Payment::factory()->create(['order_id' => $order->id, 'status' => PaymentStatus::PAID, 'paid_at' => now()]);
        }

        return $part->fresh();
    }

    private function item(ShopOrder $part, int $index = 0): OrderItem
    {
        return $part->orderItems()->orderBy('id')->get()[$index];
    }

    private function ask(OrderItem $item, array $data = []): TestResponse
    {
        return $this->post('/api/v1/order-items/'.$item->id.'/returns', array_replace([
            'quantity' => 1, 'reason' => 'CHANGED_MIND', 'description' => 'Mình không còn cần món này nữa.', 'refund_account' => 'VCB 0123456789 NGUYEN VAN A',
        ], $data));
    }

    private function act(string $prefix, string $id, string $action, string $expected, array $data = []): TestResponse
    {
        return $this->postJson('/api/v1/'.$prefix.'returns/'.$id.'/actions', ['action' => $action, 'expected_status' => $expected, ...$data]);
    }

    public function test_fee_is_ten_percent_clamped_and_never_above_the_paid_amount(): void
    {
        $this->assertSame('15000.00', ReturnService::fee('100000.00'));
        $this->assertSame('30000.00', ReturnService::fee('300000.00'));
        $this->assertSame('50000.00', ReturnService::fee('2000000.00'));
        $this->assertSame('10000.00', ReturnService::fee('10000.00'));
    }

    public function test_the_buyer_sees_a_quote_on_a_delivered_line(): void
    {
        $part = $this->delivered();
        $this->login($this->buyer);
        $this->getJson('/api/v1/orders/'.$part->order_id)->assertOk()
            ->assertJsonPath('data.shop_orders.0.items.0.return_quote.eligible', true)
            ->assertJsonPath('data.shop_orders.0.items.0.return_quote.paid_amount', '500000.00')
            ->assertJsonPath('data.shop_orders.0.items.0.return_quote.buyer_fee', '50000.00')
            ->assertJsonPath('data.shop_orders.0.returns', []);
    }

    public function test_changed_mind_costs_the_buyer_the_fee_and_tells_the_seller(): void
    {
        $part = $this->delivered();
        $this->login($this->buyer);
        $this->ask($this->item($part))->assertCreated()
            ->assertJsonPath('data.status', 'REQUESTED')->assertJsonPath('data.fee_payer', 'BUYER')
            ->assertJsonPath('data.item_amount', '500000.00')->assertJsonPath('data.fee_amount', '50000.00')
            ->assertJsonPath('data.refund_amount', '450000.00')->assertJsonPath('data.actions', ['cancel'])
            ->assertJsonMissingPath('data.refund_account');
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->buyer->id, 'action' => 'return.requested', 'to_status' => 'REQUESTED']);
        $notice = $this->seller->notifications()->firstOrFail();
        $this->assertSame('RETURN_UPDATED', $notice->type);
        $this->assertStringContainsString('yêu cầu trả', $notice->data['message']);
        $this->assertSame('/seller/orders/'.$part->id, $notice->data['target_route']);
    }

    public function test_seller_fault_needs_photos_is_free_and_photos_stay_private(): void
    {
        $part = $this->delivered();
        $this->login($this->buyer);
        $this->ask($this->item($part), ['reason' => 'DAMAGED'])->assertUnprocessable()->assertJsonValidationErrors(['images']);
        $id = $this->ask($this->item($part), ['reason' => 'DAMAGED', 'images' => [UploadedFile::fake()->image('vo.jpg')]])->assertCreated()
            ->assertJsonPath('data.fee_payer', 'SELLER')->assertJsonPath('data.fee_amount', '0.00')->assertJsonPath('data.refund_amount', '500000.00')
            ->assertJsonCount(1, 'data.evidence_urls')
            // Relative, so the browser asks the same site with its session cookie.
            ->assertJsonPath('data.evidence_urls.0', fn (string $url): bool => preg_match('#^/api/v1/returns/\d+/evidence/0$#', $url) === 1)->json('data.id');
        $path = ReturnRequest::findOrFail($id)->evidence[0];
        Storage::disk('local')->assertExists($path);
        $this->get('/api/v1/returns/'.$id.'/evidence/0')->assertOk();
        $this->login(User::factory()->create());
        $this->get('/api/v1/returns/'.$id.'/evidence/0')->assertNotFound();
        $this->login($this->seller);
        $this->get('/api/v1/returns/'.$id.'/evidence/0')->assertOk();
        $this->get('/api/v1/returns/'.$id.'/evidence/1')->assertNotFound();
        // An image tag without a session gets 401, not a server error.
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->withHeaders(['Accept' => 'image/avif,image/webp,*/*'])->get('/api/v1/returns/'.$id.'/evidence/0')->assertUnauthorized();
    }

    public function test_full_cash_on_delivery_return_restocks_and_refunds(): void
    {
        $part = $this->delivered();
        $item = $this->item($part);
        $this->login($this->buyer);
        $id = $this->ask($item)->json('data.id');

        $this->login($this->seller);
        $this->getJson('/api/v1/seller/returns')->assertOk()->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.refund_account', 'VCB 0123456789 NGUYEN VAN A')->assertJsonPath('data.0.actions', ['approve', 'reject']);
        $this->act('seller/', $id, 'approve', 'REQUESTED')->assertOk()->assertJsonPath('data.status', 'APPROVED');
        $this->act('seller/', $id, 'approve', 'REQUESTED')->assertConflict();

        $this->login($this->buyer);
        $this->act('', $id, 'ship', 'APPROVED')->assertUnprocessable()->assertJsonValidationErrors(['carrier', 'tracking_code']);
        $this->act('', $id, 'ship', 'APPROVED', ['carrier' => 'GHN', 'tracking_code' => 'GHN123'])->assertOk()->assertJsonPath('data.status', 'RETURN_SHIPPING');

        $this->login($this->seller);
        $this->act('seller/', $id, 'receive', 'RETURN_SHIPPING')->assertOk()->assertJsonPath('data.status', 'RECEIVED');
        $product = Product::findOrFail($item->product_id);
        $this->assertSame(1, $product->stock_quantity);
        $this->assertSame(ProductStatus::HIDDEN, $product->status);
        $this->act('seller/', $id, 'refund', 'RECEIVED', ['reference' => 'CK-998877'])->assertOk()
            ->assertJsonPath('data.status', 'REFUNDED')->assertJsonPath('data.refund_reference', 'CK-998877');

        $messages = $this->buyer->notifications()->pluck('data')->pluck('message')->implode(' | ');
        $this->assertStringContainsString('đồng ý cho trả', $messages);
        $this->assertStringContainsString('đã chuyển hoàn 450.000 ₫', $messages);
        $this->assertSame('SELLER', ReturnRequest::findOrFail($id)->refund_paid_by);
        foreach (['return.approve', 'return.ship', 'return.receive', 'return.refund'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['entity_type' => 'return_requests', 'entity_id' => $id, 'action' => $action]);
        }
    }

    public function test_only_the_right_side_can_act(): void
    {
        $part = $this->delivered();
        $this->login($this->buyer);
        $id = $this->ask($this->item($part))->json('data.id');
        $this->act('seller/', $id, 'approve', 'REQUESTED')->assertNotFound();
        // Administrators no longer act on returns: the route is gone.
        $this->act('admin/', $id, 'approve', 'REQUESTED', ['reason' => 'x', 'fee_payer' => 'SELLER'])->assertNotFound();
        $this->act('', $id, 'approve', 'REQUESTED')->assertStatus(422);
        $this->login(User::factory()->create());
        $this->act('', $id, 'cancel', 'REQUESTED')->assertNotFound();
        $this->assertSame('REQUESTED', ReturnRequest::findOrFail($id)->status->value);
    }

    public function test_requests_outside_the_rules_are_refused(): void
    {
        $late = $this->delivered(completedAt: now()->subDays(4)->toDateTimeString());
        $this->login($this->buyer);
        $this->ask($this->item($late))->assertConflict();

        $part = $this->delivered();
        $this->ask($this->item($part))->assertCreated();
        $this->ask($this->item($part))->assertConflict();

        $shipping = $this->delivered();
        $shipping->forceFill(['status' => ShopOrderStatus::SHIPPING, 'completed_at' => null])->save();
        $this->ask($this->item($shipping))->assertConflict();

        $cod = $this->delivered();
        $this->ask($this->item($cod), ['refund_account' => ''])->assertUnprocessable()->assertJsonValidationErrors(['refund_account']);
        $this->ask($this->item($cod), ['quantity' => 2])->assertUnprocessable()->assertJsonValidationErrors(['quantity']);

        $this->login(User::factory()->create());
        $this->ask($this->item($cod))->assertNotFound();
        $this->assertDatabaseCount('return_requests', 1);
    }

    public function test_a_rejection_stays_between_buyer_and_seller(): void
    {
        $part = $this->delivered();
        $this->login($this->buyer);
        $id = $this->ask($this->item($part))->json('data.id');
        $this->login($this->seller);
        $this->act('seller/', $id, 'reject', 'REQUESTED')->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->act('seller/', $id, 'reject', 'REQUESTED', ['reason' => 'Hàng đúng mô tả'])->assertOk()->assertJsonPath('data.status', 'REJECTED');
        $this->assertStringContainsString('tố cáo gian hàng', $this->buyer->notifications()->get()->pluck('data.message')->implode(' | '));

        $admin = User::factory()->admin()->create();
        $this->login($this->buyer);
        // No more appeal to an administrator: the buyer may cancel, or report the shop.
        $this->getJson('/api/v1/orders/'.$part->order_id)->assertJsonPath('data.shop_orders.0.returns.0.actions', ['cancel']);
        $this->act('', $id, 'dispute', 'REJECTED', ['reason' => 'Máy có vết nứt'])->assertUnprocessable()->assertJsonValidationErrors(['action']);
        $this->assertSame(0, $admin->notifications()->count());

        $this->login($admin);
        $this->getJson('/api/v1/admin/returns?status=REJECTED')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.actions', []);
        $this->act('admin/', $id, 'approve', 'REJECTED', ['reason' => 'Ảnh cho thấy lỗi', 'fee_payer' => 'SELLER'])->assertNotFound();
        $this->assertSame('REJECTED', ReturnRequest::findOrFail($id)->status->value);
    }

    public function test_an_older_disputed_return_is_back_with_the_seller(): void
    {
        $part = $this->delivered();
        $this->login($this->buyer);
        $id = $this->ask($this->item($part))->json('data.id');
        ReturnRequest::whereKey($id)->update(['status' => 'DISPUTED', 'dispute_reason' => 'Người bán im lặng', 'disputed_at' => now()]);
        $this->getJson('/api/v1/orders/'.$part->order_id)->assertJsonPath('data.shop_orders.0.returns.0.actions', ['cancel']);

        $this->login($this->seller);
        $this->getJson('/api/v1/seller/returns')->assertJsonPath('data.0.actions', ['approve', 'reject']);
        $this->act('seller/', $id, 'approve', 'DISPUTED')->assertOk()->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.dispute_reason', 'Người bán im lặng');
        $this->act('seller/', $id, 'reject', 'DISPUTED', ['reason' => 'x'])->assertConflict();
    }

    public function test_the_seller_refunds_an_online_payment_and_is_paid_the_item_money_back(): void
    {
        $part = $this->delivered(method: PaymentMethod::ZALOPAY);
        $this->login($this->buyer);
        // The seller transfers the refund, so the buyer gives an account for online payments too.
        $this->ask($this->item($part), ['refund_account' => ''])->assertUnprocessable()->assertJsonValidationErrors(['refund_account']);
        $id = $this->ask($this->item($part))->assertCreated()->json('data.id');
        $this->assertSame('VCB 0123456789 NGUYEN VAN A', ReturnRequest::findOrFail($id)->refund_account);
        ReturnRequest::whereKey($id)->update(['status' => 'RECEIVED']);

        $this->login(User::factory()->admin()->create());
        $this->act('admin/', $id, 'refund', 'RECEIVED', ['reference' => 'ZP-REFUND-1'])->assertNotFound();
        $this->assertSame('RECEIVED', ReturnRequest::findOrFail($id)->status->value);

        $this->login($this->seller);
        $this->getJson('/api/v1/seller/returns')->assertJsonPath('data.0.actions', ['refund']);
        $this->act('seller/', $id, 'refund', 'RECEIVED', ['reference' => 'CK-1'])->assertOk()->assertJsonPath('data.status', 'REFUNDED')
            ->assertJsonPath('data.refund_paid_by', 'SELLER');

        // Settlement: the platform, which still holds the buyer's payment, pays the seller the revenue left and the
        // refunded money back.
        $this->travel((int) config('returns.window_days') + 1)->days();
        $this->assertSame(1, app(SellerPayoutService::class)->settleDue());
        $entry = SellerLedgerEntry::where('shop_order_id', $part->id)->sole();
        $this->assertSame('450000.00', (string) $entry->refunds);
        $this->assertSame('500000.00', (string) $entry->amount);
    }

    public function test_an_older_return_refunded_by_an_administrator_keeps_the_old_settlement(): void
    {
        $part = $this->delivered(method: PaymentMethod::ZALOPAY);
        $this->login($this->buyer);
        $id = $this->ask($this->item($part))->json('data.id');
        ReturnRequest::whereKey($id)->update(['status' => 'REFUNDED', 'refunded_at' => now(), 'refund_reference' => 'ZP-OLD']);

        $this->travel((int) config('returns.window_days') + 1)->days();
        app(SellerPayoutService::class)->settleDue();
        $this->assertSame('50000.00', (string) SellerLedgerEntry::where('shop_order_id', $part->id)->sole()->amount);
    }

    public function test_discounts_are_spread_over_lines_and_auction_items_need_a_seller_fault(): void
    {
        $part = $this->delivered(['100000.00', '200000.00'], '30000.00');
        $this->login($this->buyer);
        $this->ask($this->item($part))->assertCreated()->assertJsonPath('data.item_amount', '90000.00')
            ->assertJsonPath('data.fee_amount', '15000.00')->assertJsonPath('data.refund_amount', '75000.00');

        $auctionLine = $this->item($part, 1);
        $auctionLine->forceFill(['auction_id' => Auction::factory()->create()->id])->save();
        $this->ask($auctionLine)->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->ask($auctionLine, ['reason' => 'WRONG_ITEM', 'images' => [UploadedFile::fake()->image('a.png')]])->assertCreated()
            ->assertJsonPath('data.item_amount', '180000.00')->assertJsonPath('data.fee_amount', '0.00');
    }
}
