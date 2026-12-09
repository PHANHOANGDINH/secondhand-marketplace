<?php

namespace Tests\Feature;

use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use App\Models\UserVoucher;
use App\Models\Voucher;
use App\Models\VoucherMission;
use App\Services\VoucherMissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** Wallet, picking vouchers at checkout, and mission rewards (private vouchers). */
class VoucherWalletMissionTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $buyer;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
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

    private function shopVoucher(array $data = []): Voucher
    {
        return Voucher::factory()->create(['scope' => Voucher::SHOP, 'shop_id' => $this->shop->id, 'created_by' => $this->seller->id, ...$data]);
    }

    private function cart(string $price = '500000.00'): void
    {
        $cart = Cart::factory()->create(['user_id' => $this->buyer->id]);
        CartItem::factory()->create(['cart_id' => $cart->id, 'product_id' => Product::factory()->active()->create(['shop_id' => $this->shop->id, 'price' => $price])->id]);
    }

    private function completed(string $total = '500000.00', int $daysAgo = 4, ?User $buyer = null): ShopOrder
    {
        $order = Order::factory()->create(['buyer_id' => ($buyer ?? $this->buyer)->id, 'subtotal' => $total]);
        $part = ShopOrder::factory()->create(['order_id' => $order->id, 'shop_id' => $this->shop->id, 'subtotal' => $total]);
        $part->forceFill(['status' => ShopOrderStatus::COMPLETED, 'completed_at' => now()->subDays($daysAgo)])->save();

        return $part;
    }

    private function mission(array $data = []): VoucherMission
    {
        return VoucherMission::create(['scope' => Voucher::SHOP, 'shop_id' => $this->shop->id, 'title' => 'Mua lần sau giảm 20k', 'min_order_amount' => '300000.00',
            'reward_type' => Voucher::FIXED, 'reward_value' => '20000.00', 'reward_min_order' => '100000.00', 'valid_days' => 30, 'status' => Voucher::ACTIVE,
            'starts_at' => now()->subDays(20), 'ends_at' => now()->addMonth(), 'created_by' => $this->seller->id, ...$data]);
    }

    public function test_buyers_save_public_vouchers_to_their_wallet(): void
    {
        $voucher = $this->shopVoucher();
        $this->getJson('/api/v1/shops/'.$this->shop->slug.'/vouchers')->assertOk()->assertJsonPath('data.0.code', $voucher->code)->assertJsonPath('data.0.saved', false);
        $this->login($this->buyer);
        $this->postJson('/api/v1/vouchers/'.$voucher->id.'/save')->assertCreated()->assertJsonPath('data.source', 'SAVED');
        $this->postJson('/api/v1/vouchers/'.$voucher->id.'/save')->assertOk();
        $this->getJson('/api/v1/shops/'.$this->shop->slug.'/vouchers')->assertJsonPath('data.0.saved', true);
        $this->getJson('/api/v1/me/vouchers')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.state', 'USABLE')->assertJsonPath('data.0.voucher.code', $voucher->code);

        $private = $this->shopVoucher(['visibility' => Voucher::PRIVATE]);
        $this->postJson('/api/v1/vouchers/'.$private->id.'/save')->assertNotFound();
        $this->login($this->seller);
        $this->postJson('/api/v1/vouchers/'.$voucher->id.'/save')->assertConflict();
    }

    public function test_checkout_lists_vouchers_to_pick_with_the_discount_or_the_reason(): void
    {
        $this->cart();
        $fifty = $this->shopVoucher(['value' => '50000.00', 'min_order' => '100000.00']);
        $big = $this->shopVoucher(['value' => '200000.00', 'min_order' => '1000000.00']);
        $platform = Voucher::factory()->create(['type' => Voucher::PERCENT, 'value' => '10.00', 'max_discount' => '30000.00']);
        $hidden = $this->shopVoucher(['visibility' => Voucher::PRIVATE, 'value' => '90000.00']);
        $this->login($this->buyer);
        $response = $this->postJson('/api/v1/checkout/vouchers')->assertOk()
            ->assertJsonPath('data.platform.0.code', $platform->code)->assertJsonPath('data.platform.0.discount', '30000.00')
            ->assertJsonPath('data.shops.'.$this->shop->id.'.0.code', $fifty->code)->assertJsonPath('data.shops.'.$this->shop->id.'.0.discount', '50000.00')
            ->assertJsonPath('data.shops.'.$this->shop->id.'.1.code', $big->code)->assertJsonPath('data.shops.'.$this->shop->id.'.1.usable', false);
        $this->assertStringContainsString('tối thiểu', $response->json('data.shops.'.$this->shop->id.'.1.reason'));
        $this->assertNotContains($hidden->code, collect($response->json('data.shops.'.$this->shop->id))->pluck('code'));
        $this->postJson('/api/v1/checkout/preview', ['shop_vouchers' => [$this->shop->id => $hidden->code]])->assertOk()
            ->assertJsonPath('data.errors.shop_vouchers.'.$this->shop->id, 'Mã này chỉ dành cho tài khoản được tặng.');
    }

    public function test_a_mission_rewards_a_completed_order_once_after_the_return_window(): void
    {
        $mission = $this->mission();
        $done = $this->completed();
        $recent = $this->completed(daysAgo: 1);
        $small = $this->completed('100000.00');
        $returned = $this->completed();
        ReturnRequest::query()->insert(['order_item_id' => OrderItem::factory()->create(['shop_order_id' => $returned->id])->id, 'shop_order_id' => $returned->id, 'buyer_id' => $this->buyer->id, 'shop_id' => $this->shop->id, 'status' => 'REQUESTED', 'reason' => 'DAMAGED', 'description' => 'Hỏng', 'evidence' => '[]', 'quantity' => 1, 'item_amount' => '1.00', 'fee_payer' => 'SELLER', 'fee_amount' => '0.00', 'refund_amount' => '1.00', 'respond_by' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->completed(buyer: $this->seller);

        $this->artisan('vouchers:award-missions')->expectsOutput('Vouchers given: 1')->assertSuccessful();
        $this->assertSame(0, app(VoucherMissionService::class)->awardDue());
        $entry = UserVoucher::where('user_id', $this->buyer->id)->firstOrFail();
        $this->assertSame($done->id, $entry->shop_order_id);
        $this->assertSame(1, $mission->fresh()->awarded_count);
        $voucher = $entry->voucher;
        $this->assertSame(Voucher::PRIVATE, $voucher->visibility);
        $this->assertSame([Voucher::SHOP, $this->shop->id, '20000.00', 1], [$voucher->scope, $voucher->shop_id, $voucher->value, $voucher->per_user_limit]);
        $this->assertTrue($voucher->ends_at->between(now()->addDays(29), now()->addDays(31)));
        $notice = $this->buyer->notifications()->firstOrFail();
        $this->assertSame('VOUCHER_AWARDED', $notice->type);
        $this->assertStringStartsWith('Ưu đãi khách hàng "Mua lần sau giảm 20k": bạn nhận voucher giảm', $notice->data['message']);
        $this->assertFalse(UserVoucher::whereIn('shop_order_id', [$recent->id, $small->id, $returned->id])->exists());

        // The reward works for its owner only and stays out of the seller's voucher list.
        $this->cart();
        $this->login($this->buyer);
        $this->postJson('/api/v1/checkout/preview', ['shop_vouchers' => [$this->shop->id => $voucher->code]])->assertOk()
            ->assertJsonPath('data.errors.shop_vouchers', [])->assertJsonPath('data.shop_orders.0.discount_shop', '20000.00');
        $this->postJson('/api/v1/checkout/vouchers')->assertJsonPath('data.shops.'.$this->shop->id.'.0.private', true);
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/vouchers')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_max_awards_and_inactive_missions_stop_rewards(): void
    {
        $this->mission(['max_awards' => 1]);
        $this->completed();
        $this->completed();
        $this->assertSame(1, app(VoucherMissionService::class)->awardDue());
        $this->assertSame(0, app(VoucherMissionService::class)->awardDue());

        $other = $this->mission(['title' => 'Khác', 'status' => Voucher::INACTIVE]);
        $this->assertSame(0, app(VoucherMissionService::class)->awardDue());
        $this->assertSame(0, $other->fresh()->awarded_count);
    }

    public function test_sellers_and_admins_manage_missions(): void
    {
        $this->login($this->seller);
        $body = ['title' => 'Mua 300k tặng 20k', 'min_order_amount' => '300000.00', 'reward_type' => 'FIXED', 'reward_value' => '20000.00', 'valid_days' => 30, 'starts_at' => now()->toDateTimeString(), 'ends_at' => now()->addMonth()->toDateTimeString()];
        $this->postJson('/api/v1/seller/voucher-missions', ['reward_type' => 'PERCENT', 'reward_value' => '150.00'] + $body)->assertUnprocessable()->assertJsonValidationErrors(['reward_value']);
        $id = $this->postJson('/api/v1/seller/voucher-missions', $body)->assertCreated()->assertJsonPath('data.scope', 'SHOP')->assertJsonPath('data.shop.id', (string) $this->shop->id)->json('data.id');
        $this->getJson('/api/v1/seller/voucher-missions')->assertJsonPath('data.0.id', $id);
        $this->patchJson('/api/v1/seller/voucher-missions/'.$id.'/status', ['expected_status' => 'INACTIVE', 'status' => 'ACTIVE'])->assertConflict();
        $this->patchJson('/api/v1/seller/voucher-missions/'.$id.'/status', ['expected_status' => 'ACTIVE', 'status' => 'INACTIVE'])->assertOk()->assertJsonPath('data.status', 'INACTIVE');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'voucher_missions', 'entity_id' => $id, 'action' => 'voucher_mission.status_changed']);

        $this->login($this->buyer);
        $this->patchJson('/api/v1/seller/voucher-missions/'.$id.'/status', ['expected_status' => 'INACTIVE', 'status' => 'ACTIVE'])->assertNotFound();
        $this->getJson('/api/v1/admin/voucher-missions')->assertForbidden();

        $this->login(User::factory()->admin()->create());
        $this->postJson('/api/v1/admin/voucher-missions', $body)->assertCreated()->assertJsonPath('data.scope', 'PLATFORM')->assertJsonPath('data.shop', null);
        $this->patchJson('/api/v1/admin/voucher-missions/'.$id.'/status', ['expected_status' => 'INACTIVE', 'status' => 'ACTIVE'])->assertNotFound();
    }
}
