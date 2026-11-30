<?php

namespace Tests\Feature;

use App\Enums\ShopStatus;
use App\Models\Product;
use App\Models\Report;
use App\Models\Shop;
use App\Models\ShopAppeal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** A suspended shop asks to be reopened; an administrator decides. */
class ShopAppealTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->owner = User::factory()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->owner->id, 'status' => ShopStatus::SUSPENDED, 'moderation_reason' => 'Bán hàng giả']);
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function appeal(string $message = 'Tôi đã gỡ toàn bộ tin vi phạm và bổ sung hóa đơn nguồn gốc.'): TestResponse
    {
        return $this->postJson('/api/v1/seller/shop/appeals', ['message' => $message]);
    }

    private function decide(string $id, string $decision, array $data = []): TestResponse
    {
        return $this->postJson('/api/v1/admin/shop-appeals/'.$id.'/decide', ['expected_status' => 'PENDING', 'decision' => $decision, 'reason' => 'Đã kiểm tra', ...$data]);
    }

    public function test_the_owner_sees_why_and_what_was_reported(): void
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id]);
        Report::factory()->create(['target_type' => 'PRODUCT', 'target_id' => $product->id, 'target_name' => $product->name, 'reason' => 'COUNTERFEIT', 'status' => 'RESOLVED']);
        Report::factory()->create(['target_type' => 'SHOP', 'target_id' => $this->shop->id, 'target_name' => $this->shop->name, 'reason' => 'SCAM', 'status' => 'DISMISSED']);
        $this->login($this->owner);
        $this->getJson('/api/v1/seller/shop/appeal')->assertOk()
            ->assertJsonPath('data.shop_status', 'SUSPENDED')->assertJsonPath('data.moderation_reason', 'Bán hàng giả')
            ->assertJsonPath('data.can_appeal', true)->assertJsonCount(1, 'data.violations')
            ->assertJsonPath('data.violations.0.reason', 'COUNTERFEIT')->assertJsonPath('data.appeals', []);
    }

    public function test_one_open_appeal_and_only_for_a_suspended_shop(): void
    {
        $this->login($this->owner);
        $this->appeal('ngắn quá')->assertUnprocessable()->assertJsonValidationErrors(['message']);
        $this->appeal()->assertCreated()->assertJsonPath('data.status', 'PENDING');
        $this->appeal()->assertConflict();
        $this->getJson('/api/v1/seller/shop/appeal')->assertJsonPath('data.can_appeal', false)->assertJsonPath('data.appeals.0.status', 'PENDING');
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->owner->id, 'action' => 'shop.appeal_submitted']);

        $other = User::factory()->create();
        Shop::factory()->create(['owner_id' => $other->id, 'status' => ShopStatus::ACTIVE]);
        $this->login($other);
        $this->appeal()->assertConflict();
        $this->login(User::factory()->create());
        $this->appeal()->assertNotFound();
    }

    public function test_approval_reopens_the_shop_and_tells_the_owner(): void
    {
        $this->login($this->owner);
        $id = $this->appeal()->json('data.id');
        $this->decide($id, 'APPROVED')->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->login($admin);
        $this->getJson('/api/v1/admin/shop-appeals')->assertOk()->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.shop.moderation_reason', 'Bán hàng giả')->assertJsonPath('data.0.owner.id', (string) $this->owner->id);
        $this->decide($id, 'APPROVED', ['reason' => ''])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->decide($id, 'APPROVED', ['reason' => 'Đã gỡ tin vi phạm'])->assertOk()->assertJsonPath('data.status', 'APPROVED')->assertJsonPath('data.shop.status', 'ACTIVE');
        $this->decide($id, 'APPROVED')->assertConflict();
        $this->assertSame(ShopStatus::ACTIVE, $this->shop->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'entity_type' => 'shops', 'action' => 'shop.moderated', 'from_status' => 'SUSPENDED', 'to_status' => 'ACTIVE']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'shop.appeal_approved']);
        $notice = $this->owner->notifications()->firstOrFail();
        $this->assertSame('SHOP_APPEAL_RESULT', $notice->type);
        $this->assertStringContainsString('đã được mở lại', $notice->data['message']);
    }

    public function test_rejection_keeps_the_shop_closed_and_starts_a_wait(): void
    {
        $this->login($this->owner);
        $id = $this->appeal()->json('data.id');
        $this->login(User::factory()->admin()->create());
        $this->decide($id, 'REJECTED', ['reason' => 'Chưa gỡ hết tin'])->assertOk()->assertJsonPath('data.status', 'REJECTED');
        $this->assertSame(ShopStatus::SUSPENDED, $this->shop->fresh()->status);
        $this->assertStringContainsString('Chưa gỡ hết tin', $this->owner->notifications()->firstOrFail()->data['message']);

        $this->login($this->owner);
        $this->getJson('/api/v1/seller/shop/appeal')->assertJsonPath('data.can_appeal', false)->assertJsonPath('data.appeals.0.admin_note', 'Chưa gỡ hết tin');
        $this->appeal()->assertConflict();
        $this->travel(25)->hours();
        $this->appeal()->assertCreated();
        $this->assertSame(2, ShopAppeal::count());
    }

    public function test_an_appeal_for_a_shop_already_reopened_is_a_conflict(): void
    {
        $this->login($this->owner);
        $id = $this->appeal()->json('data.id');
        $this->shop->forceFill(['status' => ShopStatus::ACTIVE])->save();
        $this->login(User::factory()->admin()->create());
        $this->decide($id, 'APPROVED')->assertConflict();
        $this->assertSame('PENDING', ShopAppeal::findOrFail($id)->status->value);
    }
}
