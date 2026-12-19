<?php

namespace Tests\Feature;

use App\Enums\ShopStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class CategorySuggestionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
    }

    private function loginAs(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function other(): Category
    {
        return Category::where('slug', 'khac')->firstOrFail();
    }

    private function listing(Shop $shop, array $extra = []): array
    {
        $this->loginAs($shop->owner);

        return $this->postJson('/api/v1/seller/products', array_replace(['name' => 'Bình gốm cổ', 'description' => 'Bình gốm cũ, còn nguyên.',
            'category_id' => $this->other()->id, 'price' => '300000.00', 'stock_quantity' => 1, 'condition' => 'GOOD'], $extra))->json();
    }

    public function test_the_other_category_sits_at_the_root_and_needs_a_suggested_name(): void
    {
        $other = $this->other();
        $this->assertNull($other->parent_id);
        $this->assertSame('Khác', $other->name);
        $shop = Shop::factory()->create(['status' => ShopStatus::ACTIVE]);
        $this->loginAs($shop->owner);
        $base = ['name' => 'Bình gốm cổ', 'description' => 'Bình gốm cũ.', 'category_id' => $other->id, 'price' => '300000.00', 'stock_quantity' => 1, 'condition' => 'GOOD'];

        $this->postJson('/api/v1/seller/products', $base)->assertUnprocessable()->assertJsonValidationErrors('category_suggestion');
        $this->postJson('/api/v1/seller/products', [...$base, 'category_suggestion' => '   '])->assertUnprocessable()->assertJsonValidationErrors('category_suggestion');
        $this->postJson('/api/v1/seller/products', [...$base, 'category_suggestion' => str_repeat('a', 81)])->assertUnprocessable();

        $id = $this->postJson('/api/v1/seller/products', [...$base, 'category_suggestion' => "  Đồ   cổ \n"])->assertCreated()
            ->assertJsonPath('data.category_suggestion', 'Đồ cổ')->json('data.id');

        // Moving it to a real category drops the suggestion; a suggestion sent for a real category is not kept.
        $real = Category::factory()->create();
        $this->patchJson("/api/v1/seller/products/{$id}", ['category_id' => $real->id])->assertOk()->assertJsonPath('data.category_suggestion', null);
        $this->patchJson("/api/v1/seller/products/{$id}", ['category_suggestion' => 'Đồ cổ'])->assertOk()->assertJsonPath('data.category_suggestion', null);
        // Back to "Khác" without a name: refused; with one: kept, and editing other fields keeps it.
        $this->patchJson("/api/v1/seller/products/{$id}", ['category_id' => $other->id])->assertUnprocessable()->assertJsonValidationErrors('category_suggestion');
        $this->patchJson("/api/v1/seller/products/{$id}", ['category_id' => $other->id, 'category_suggestion' => 'Đồ sưu tầm'])->assertOk()->assertJsonPath('data.category_suggestion', 'Đồ sưu tầm');
        $this->patchJson("/api/v1/seller/products/{$id}", ['name' => 'Bình gốm Bát Tràng'])->assertOk()->assertJsonPath('data.category_suggestion', 'Đồ sưu tầm');
    }

    public function test_an_administrator_sees_the_names_grouped_and_moves_them_into_a_new_category(): void
    {
        $shop = Shop::factory()->create(['status' => ShopStatus::ACTIVE]);
        $a = $this->listing($shop, ['category_suggestion' => 'Đồ cổ'])['data']['id'];
        $b = $this->listing($shop, ['name' => 'Đồng xu xưa', 'category_suggestion' => 'đồ  CỔ'])['data']['id'];
        $c = $this->listing($shop, ['name' => 'Cần câu', 'category_suggestion' => 'Đồ câu cá'])['data']['id'];

        $this->getJson('/api/v1/admin/categories/suggestions')->assertForbidden();
        $admin = User::factory()->admin()->create();
        $this->loginAs($admin);
        $groups = $this->getJson('/api/v1/admin/categories/suggestions')->assertOk()->json('data.groups');
        $this->assertSame(['đồ cổ', 'đồ câu cá'], array_column($groups, 'key'));
        $this->assertSame(2, $groups[0]['count']);
        $this->assertCount(2, $groups[0]['products']);

        $parent = Category::factory()->create(['name' => 'Sưu tầm']);
        $response = $this->postJson('/api/v1/admin/categories/suggestions/place', ['key' => 'đồ cổ', 'name' => 'Đồ cổ', 'parent_id' => $parent->id, 'reason' => 'Nhiều người bán đề xuất'])
            ->assertOk()->assertJsonPath('data.moved', 2)->assertJsonPath('data.category.name', 'Đồ cổ');
        $created = Category::findOrFail($response->json('data.category.id'));
        $this->assertSame($parent->id, $created->parent_id);
        foreach ([$a, $b] as $id) {
            $product = Product::findOrFail($id);
            $this->assertSame($created->id, $product->category_id);
            $this->assertNull($product->category_suggestion);
            $this->assertDatabaseHas('audit_logs', ['entity_type' => 'products', 'entity_id' => $id, 'action' => 'product.category_placed']);
        }
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'categories', 'entity_id' => $created->id, 'action' => 'category.created']);
        $this->assertSame(2, $shop->owner->notifications()->where('type', 'PRODUCT_CATEGORY_PLACED')->count());
        $this->assertSame($this->other()->id, Product::findOrFail($c)->category_id);

        // Already placed: 409. Into "Khác" itself: refused. Into an existing category: moved.
        $this->postJson('/api/v1/admin/categories/suggestions/place', ['key' => 'đồ cổ', 'category_id' => $created->id, 'reason' => 'Lần nữa'])->assertConflict();
        $this->postJson('/api/v1/admin/categories/suggestions/place', ['key' => 'đồ câu cá', 'category_id' => $this->other()->id, 'reason' => 'x'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/categories/suggestions/place', ['key' => 'đồ câu cá', 'category_id' => $parent->id, 'name' => 'Câu cá', 'reason' => 'x'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/categories/suggestions/place', ['key' => 'đồ câu cá', 'category_id' => $parent->id, 'reason' => 'Gần nhất'])->assertOk()->assertJsonPath('data.moved', 1);
        $this->assertSame($parent->id, Product::findOrFail($c)->category_id);
        $this->assertSame([], $this->getJson('/api/v1/admin/categories/suggestions')->json('data.groups'));
        $this->assertSame(3, AuditLog::where('action', 'product.category_placed')->count());
    }
}
