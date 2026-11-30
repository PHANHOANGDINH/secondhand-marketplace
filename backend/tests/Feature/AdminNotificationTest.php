<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Enums\ShopStatus;
use App\Enums\UserStatus;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** Active administrators are told when new work waits for them; nobody else is. */
class AdminNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $otherAdmin;

    private User $suspendedAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->admin = User::factory()->admin()->create();
        $this->otherAdmin = User::factory()->admin()->create();
        $this->suspendedAdmin = User::factory()->admin()->create(['status' => UserStatus::SUSPENDED]);
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function adminNotes(User $admin, string $type)
    {
        return $admin->notifications()->where('type', $type)->get();
    }

    public function test_a_new_report_reaches_every_active_admin_once_and_opens_it(): void
    {
        $product = Product::factory()->active()->create(['name' => 'Máy ảnh cũ']);
        $reporter = User::factory()->create();
        $this->login($reporter);
        $id = $this->postJson('/api/v1/reports', ['target_type' => 'PRODUCT', 'target_id' => $product->id, 'reason' => 'SPAM'])->assertCreated()->json('data.id');
        // The same reporter cannot open a second report on it, so nothing new is sent.
        $this->postJson('/api/v1/reports', ['target_type' => 'PRODUCT', 'target_id' => $product->id, 'reason' => 'SPAM'])->assertConflict();

        foreach ([$this->admin, $this->otherAdmin] as $admin) {
            $note = $this->adminNotes($admin, 'ADMIN_REPORT')->sole();
            $this->assertSame('/admin/reports?report='.$id, $note->data['target_route']);
            $this->assertStringContainsString('Máy ảnh cũ', $note->data['message']);
        }
        $this->assertCount(0, $this->suspendedAdmin->notifications);
        $this->assertCount(0, $reporter->notifications);
        $this->assertSame(0, $product->shop->owner->notifications()->where('type', 'like', 'ADMIN_%')->count());

        // The bell shows it like any other notification.
        $this->login($this->admin);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('data.0.type', 'ADMIN_REPORT')
            ->assertJsonPath('data.0.target_route', '/admin/reports?report='.$id);
    }

    public function test_a_listing_hidden_by_reports_asks_admins_to_review_it(): void
    {
        config(['moderation.auto_hide_reports' => 1]);
        $product = Product::factory()->active()->create();
        $this->login(User::factory()->create());
        $this->postJson('/api/v1/reports', ['target_type' => 'PRODUCT', 'target_id' => $product->id, 'reason' => 'SPAM'])->assertCreated();

        $this->assertSame(ProductStatus::PENDING, $product->refresh()->status);
        $this->assertSame('/admin/products?inspect='.$product->id, $this->adminNotes($this->admin, 'ADMIN_PRODUCT_REVIEW')->sole()->data['target_route']);
    }

    public function test_a_reopen_request_and_a_shop_appeal_are_new_work(): void
    {
        $owner = User::factory()->create();
        $shop = Shop::factory()->create(['owner_id' => $owner->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id, 'status' => ProductStatus::REJECTED, 'name' => 'Đàn guitar']);
        $this->login($owner);
        $this->postJson('/api/v1/seller/products/'.$product->id.'/reopen')->assertOk()->assertJsonPath('data.status', 'PENDING');
        $note = $this->adminNotes($this->admin, 'ADMIN_PRODUCT_REVIEW')->sole();
        $this->assertStringContainsString('xin mở lại tin "Đàn guitar"', $note->data['message']);

        $shop->forceFill(['status' => ShopStatus::SUSPENDED, 'moderation_reason' => 'Bán hàng giả'])->save();
        $this->postJson('/api/v1/seller/shop/appeals', ['message' => 'Tôi đã gỡ toàn bộ tin vi phạm và bổ sung hóa đơn.'])->assertCreated();
        $this->postJson('/api/v1/seller/shop/appeals', ['message' => 'Gửi lại lần nữa cho chắc chắn nhé.'])->assertConflict();
        $this->assertSame('/admin/shop-appeals', $this->adminNotes($this->otherAdmin, 'ADMIN_SHOP_APPEAL')->sole()->data['target_route']);
        $this->assertCount(0, $this->suspendedAdmin->notifications);
    }

    public function test_work_that_is_refused_sends_nothing(): void
    {
        $hidden = Product::factory()->create(['status' => ProductStatus::HIDDEN]);
        $product = Product::factory()->active()->create();
        // Reporting a listing that is not public and reopening a live one are both refused: nothing is left behind.
        $this->login(User::factory()->create());
        $this->postJson('/api/v1/reports', ['target_type' => 'PRODUCT', 'target_id' => $hidden->id, 'reason' => 'SPAM'])->assertNotFound();
        $this->login($product->shop->owner);
        $this->postJson('/api/v1/seller/products/'.$product->id.'/reopen')->assertConflict();
        $this->assertSame(0, $this->admin->notifications()->count());
    }
}
