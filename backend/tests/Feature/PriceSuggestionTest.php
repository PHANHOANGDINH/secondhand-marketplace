<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use App\Services\PriceSuggestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** Price suggestions come only from prices really paid or listed on the marketplace. */
class PriceSuggestionTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->seller = User::factory()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->seller->id, 'status' => ShopStatus::ACTIVE]);
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($this->seller, 'web');
    }

    private function sold(Category $category, string $name, string $price, string $condition = 'GOOD', ?string $completedAt = null): OrderItem
    {
        $order = Order::factory()->create(['subtotal' => $price]);
        $part = ShopOrder::factory()->create(['order_id' => $order->id, 'shop_id' => $this->shop->id, 'subtotal' => $price]);
        $product = Product::factory()->create(['shop_id' => $this->shop->id, 'category_id' => $category->id, 'name' => $name, 'price' => $price, 'condition' => $condition, 'status' => ProductStatus::SOLD, 'stock_quantity' => 0]);
        $item = OrderItem::factory()->create(['shop_order_id' => $part->id, 'product_id' => $product->id, 'product_name' => $name]);
        $part->forceFill(['status' => ShopOrderStatus::COMPLETED, 'completed_at' => $completedAt ?? now()->subMonth()])->save();

        return $item;
    }

    private function listed(Category $category, string $name, string $price, string $condition = 'LIKE_NEW'): Product
    {
        return Product::factory()->active()->create(['shop_id' => $this->shop->id, 'category_id' => $category->id, 'name' => $name, 'price' => $price, 'condition' => $condition]);
    }

    private function suggest(array $query)
    {
        return $this->getJson('/api/v1/seller/price-suggestion?'.http_build_query($query));
    }

    public function test_similar_sold_items_give_the_range_and_the_condition_narrows_it(): void
    {
        $phones = Category::factory()->create();
        $this->sold($phones, 'iPhone 12 128GB xanh', '8000000.00');
        $this->sold($phones, 'Bán iPhone 12 Pro', '8500000.00');
        $this->sold($phones, 'iphone 12 mini', '9000000.00');
        $this->sold($phones, 'iPhone 12 trầy nhẹ', '7500000.00', 'FAIR');
        $this->listed($phones, 'iPhone 12 fullbox', '10000000.00');
        $this->sold($phones, 'Ốp lưng silicon', '50000.00');

        $this->suggest(['category_id' => $phones->id, 'name' => 'iPhone 12 64GB'])->assertOk()
            ->assertJsonPath('data.enough', true)->assertJsonPath('data.basis', 'similar_name')->assertJsonPath('data.from_sold', true)
            ->assertJsonPath('data.low', '7500000.00')->assertJsonPath('data.median', '8000000.00')->assertJsonPath('data.high', '8500000.00')
            ->assertJsonPath('data.sample_size', 4)->assertJsonPath('data.listed_count', 1);
        $this->suggest(['category_id' => $phones->id, 'name' => 'iPhone 12 64GB', 'condition' => 'GOOD'])->assertOk()
            ->assertJsonPath('data.condition_matched', true)->assertJsonPath('data.low', '8000000.00')->assertJsonPath('data.median', '8500000.00');
    }

    public function test_refunded_and_old_sales_and_the_listing_itself_are_left_out(): void
    {
        $category = Category::factory()->create();
        $returned = $this->sold($category, 'Máy ảnh Canon', '3000000.00');
        $this->sold($category, 'Máy ảnh Canon', '3200000.00');
        $this->sold($category, 'Máy ảnh Canon', '3400000.00', completedAt: now()->subYears(2)->toDateTimeString());
        $self = $this->listed($category, 'Máy ảnh Canon', '9000000.00');
        ReturnRequest::query()->insert(['order_item_id' => $returned->id, 'shop_order_id' => $returned->shop_order_id, 'buyer_id' => User::factory()->create()->id, 'shop_id' => $this->shop->id, 'status' => 'REFUNDED', 'reason' => 'DAMAGED', 'description' => 'Hỏng', 'evidence' => '[]', 'quantity' => 1, 'item_amount' => '3000000.00', 'fee_payer' => 'SELLER', 'fee_amount' => '0.00', 'refund_amount' => '3000000.00', 'respond_by' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->suggest(['category_id' => $category->id, 'name' => 'Canon', 'exclude_id' => $self->id])->assertOk()
            ->assertJsonPath('data.enough', false)->assertJsonPath('data.sample_size', 1)->assertJsonPath('data.minimum', 3);
    }

    public function test_a_thin_category_borrows_from_its_siblings(): void
    {
        $parent = Category::factory()->create();
        $mine = Category::factory()->create(['parent_id' => $parent->id]);
        $sibling = Category::factory()->create(['parent_id' => $parent->id]);
        $this->sold($mine, 'Xe đạp Asama', '1200000.00');
        foreach (['1000000.00', '1500000.00', '2000000.00'] as $price) {
            $this->sold($sibling, 'Xe đạp thể thao', $price);
        }
        $this->suggest(['category_id' => $mine->id, 'name' => 'Xe đạp'])->assertOk()
            ->assertJsonPath('data.enough', true)->assertJsonPath('data.basis', 'similar_name')->assertJsonPath('data.sample_size', 4);
    }

    public function test_input_is_validated_and_rounding_and_words_behave(): void
    {
        $this->suggest(['name' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['category_id']);
        $this->suggest(['category_id' => 999999])->assertUnprocessable();
        $this->assertSame(['iphone', '12', '128gb'], PriceSuggestionService::tokens('Bán iPhone 12, 128GB (cũ)'));
        $category = Category::factory()->create();
        foreach (['1234.00', '1499.00', '1501.00'] as $price) {
            $this->sold($category, 'Sách', $price);
        }
        $this->suggest(['category_id' => $category->id])->assertJsonPath('data.low', '1000.00')->assertJsonPath('data.median', '1000.00')->assertJsonPath('data.basis', 'category');
    }
}
