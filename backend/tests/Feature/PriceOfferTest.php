<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\PriceOffer;
use App\Models\Product;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Price negotiation: offers and counter-offers, the hold for the negotiating buyer, the agreed price at checkout. */
class PriceOfferTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->product = Product::factory()->active()->create(['price' => '500000.00', 'stock_quantity' => 1]);
        $this->seller = User::findOrFail($this->product->shop->owner_id);
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function offer(array $data = []): TestResponse
    {
        return $this->postJson('/api/v1/products/'.$this->product->id.'/offers', ['price' => '400000.00', 'quantity' => 1, ...$data]);
    }

    private function act(PriceOffer $offer, string $role, array $data): TestResponse
    {
        $prefix = $role === 'seller' ? '/api/v1/seller/offers/' : '/api/v1/offers/';

        return $this->postJson($prefix.$offer->id.'/actions', $data);
    }

    public function test_buyer_and_seller_negotiate_and_the_units_are_held_once_the_seller_answers(): void
    {
        $buyer = User::factory()->create();
        $other = User::factory()->create();
        $this->login($buyer);
        $this->offer(['price' => '500000.00'])->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->offer(['price' => '0'])->assertUnprocessable();
        $this->offer(['total' => '1'])->assertUnprocessable();
        $id = $this->offer(['message' => 'Bớt chút nhé'])->assertCreated()->assertJsonPath('data.status', 'PENDING')->assertJsonPath('data.held', false)->json('data.id');
        $this->offer()->assertConflict();
        $offer = PriceOffer::findOrFail($id);
        $this->assertStringContainsString('400.000 ₫', $this->seller->notifications()->firstOrFail()->data['message']);

        // Nothing is held until the seller answers: someone else may still buy it.
        $this->login($other);
        $this->getJson('/api/v1/products/'.$this->product->id.'/offer')->assertOk()->assertJsonPath('data.available', 1)->assertJsonPath('data.offer', null);
        $this->postJson('/api/v1/cart/items', ['product_id' => $this->product->id, 'quantity' => 1])->assertCreated();
        $this->login($this->seller);
        $this->offer()->assertForbidden();
        $this->act($offer, 'seller', ['action' => 'counter', 'expected_status' => 'PENDING', 'price' => '390000.00'])->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->act($offer, 'seller', ['action' => 'counter', 'expected_status' => 'PENDING', 'price' => '600000.00'])->assertUnprocessable();
        $this->act($offer, 'seller', ['action' => 'counter', 'expected_status' => 'COUNTERED', 'price' => '450000.00'])->assertConflict();
        $this->act($offer, 'seller', ['action' => 'counter', 'expected_status' => 'PENDING', 'price' => '450000.00', 'reason' => 'Hàng còn mới'])
            ->assertOk()->assertJsonPath('data.status', 'COUNTERED')->assertJsonPath('data.held', true)->assertJsonPath('data.actions', ['decline']);
        $this->getJson('/api/v1/seller/offers')->assertOk()->assertJsonPath('data.0.buyer.name', $buyer->name)->assertJsonPath('data.0.buyer.follows_product', false);

        // Held: the other buyer can neither add it nor check it out.
        $this->login($other);
        $this->getJson('/api/v1/products/'.$this->product->id.'/offer')->assertJsonPath('data.held_for_others', 1)->assertJsonPath('data.available', 0);
        $this->getJson('/api/v1/cart')->assertOk()->assertJsonPath('data.items.0.unavailable_reason', 'OFFER_RESERVED');
        $address = Address::factory()->for($other, 'user')->create();
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/checkout', ['address_id' => $address->id, 'payment_method' => 'COD'])->assertConflict();

        $this->login($buyer);
        $this->getJson('/api/v1/products/'.$this->product->id.'/offer')->assertJsonPath('data.available', 1)->assertJsonPath('data.offer.actions', ['accept', 'counter', 'cancel']);
        $this->act($offer, 'buyer', ['action' => 'counter', 'expected_status' => 'COUNTERED', 'price' => '460000.00'])->assertUnprocessable();
        $this->act($offer, 'buyer', ['action' => 'counter', 'expected_status' => 'COUNTERED', 'price' => '420000.00'])->assertOk()->assertJsonPath('data.status', 'PENDING')->assertJsonPath('data.held', true);
        $this->login($this->seller);
        $this->act($offer, 'seller', ['action' => 'accept', 'expected_status' => 'PENDING'])->assertOk()->assertJsonPath('data.status', 'ACCEPTED')->assertJsonPath('data.agreed_price', '420000.00');
        $messages = $buyer->notifications()->get()->pluck('data.message')->implode(' | ');
        $this->assertStringContainsString('450.000 ₫', $messages);
        $this->assertStringContainsString('đồng ý giá 420.000 ₫', $messages);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'price_offers', 'entity_id' => $offer->id, 'action' => 'price_offer.seller_accept', 'to_status' => 'ACCEPTED']);
    }

    public function test_the_agreed_price_is_used_at_checkout_and_the_offer_is_closed(): void
    {
        $buyer = User::factory()->create();
        $offer = PriceOffer::create(['product_id' => $this->product->id, 'buyer_id' => $buyer->id, 'shop_id' => $this->product->shop_id, 'status' => 'ACCEPTED', 'quantity' => 1, 'list_price' => '500000.00', 'buyer_price' => '420000.00', 'agreed_price' => '420000.00', 'held' => true, 'expires_at' => now()->addDay()]);
        $address = Address::factory()->for($buyer, 'user')->create();
        $this->login($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $this->product->id, 'quantity' => 1])->assertCreated();
        $this->getJson('/api/v1/cart')->assertJsonPath('data.items.0.unit_price', '420000.00')->assertJsonPath('data.items.0.list_price', '500000.00')
            ->assertJsonPath('data.items.0.agreed_offer.id', (string) $offer->id)->assertJsonPath('data.subtotal', '420000.00');
        $order = $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/checkout', ['address_id' => $address->id, 'payment_method' => 'COD'])->assertCreated()->json('data');
        $this->assertSame('420000.00', $order['total_amount']);
        $this->assertDatabaseHas('order_items', ['product_id' => $this->product->id, 'product_price' => '420000.00', 'subtotal' => '420000.00']);
        $this->assertDatabaseHas('price_offers', ['id' => $offer->id, 'status' => 'ORDERED', 'order_id' => $order['id'], 'held' => false]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'price_offers', 'entity_id' => $offer->id, 'action' => 'price_offer.ordered']);
    }

    public function test_deadlines_release_the_hold_and_either_side_can_stop(): void
    {
        $buyer = User::factory()->create();
        $other = User::factory()->create();
        Wishlist::create(['user_id' => $buyer->id, 'product_id' => $this->product->id]);
        $held = PriceOffer::create(['product_id' => $this->product->id, 'buyer_id' => $buyer->id, 'shop_id' => $this->product->shop_id, 'status' => 'COUNTERED', 'quantity' => 1, 'list_price' => '500000.00', 'buyer_price' => '400000.00', 'seller_price' => '450000.00', 'held' => true, 'expires_at' => now()->addHour()]);
        $this->login($this->seller);
        $this->getJson('/api/v1/seller/offers?open=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.buyer.follows_product', true);

        $this->travel(2)->hours();
        // Past the deadline the hold is gone at once, before the scheduler closes the row.
        $this->login($other);
        $this->getJson('/api/v1/products/'.$this->product->id.'/offer')->assertJsonPath('data.available', 1);
        $this->artisan('offers:expire')->expectsOutput('Offers expired: 1')->assertSuccessful();
        $this->artisan('offers:expire')->expectsOutput('Offers expired: 0')->assertSuccessful();
        $this->assertDatabaseHas('price_offers', ['id' => $held->id, 'status' => 'EXPIRED', 'held' => false]);
        $this->assertStringContainsString('hết hạn', $buyer->notifications()->firstOrFail()->data['message']);

        // A new negotiation after the old one lapsed; the seller declines, then the buyer can try again and cancel.
        $this->login($buyer);
        $id = $this->offer()->assertCreated()->json('data.id');
        $this->login(User::factory()->create());
        $this->act(PriceOffer::findOrFail($id), 'seller', ['action' => 'decline', 'expected_status' => 'PENDING'])->assertNotFound();
        $this->act(PriceOffer::findOrFail($id), 'buyer', ['action' => 'cancel', 'expected_status' => 'PENDING'])->assertNotFound();
        $this->login($this->seller);
        $this->act(PriceOffer::findOrFail($id), 'seller', ['action' => 'decline', 'expected_status' => 'PENDING', 'reason' => 'Giá thấp quá'])->assertOk()->assertJsonPath('data.status', 'DECLINED');
        $this->login($buyer);
        $again = $this->offer(['price' => '480000.00'])->assertCreated()->json('data.id');
        $this->act(PriceOffer::findOrFail($again), 'buyer', ['action' => 'cancel', 'expected_status' => 'PENDING'])->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $this->getJson('/api/v1/offers')->assertOk()->assertJsonCount(3, 'data');
    }
}
