<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Shipping\Models\District;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Hoodie', 'slug' => 'hoodie-int', 'price' => 74900, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 50])->save();
    $this->order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Internal Customer', phone: '01712345672', address: 'House 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
    $this->token = 'test-internal-token';
    app(SettingsRepository::class)->set('internal_api.token_hash', hash('sha256', $this->token));
});

it('answers 404 when no token hash configured and 401 on wrong token', function () {
    app(SettingsRepository::class)->set('internal_api.token_hash', '');
    $this->getJson('/api/internal/orders')->assertNotFound();
    app(SettingsRepository::class)->set('internal_api.token_hash', hash('sha256', $this->token));
    $this->withToken('wrong')->getJson('/api/internal/orders')->assertUnauthorized();
});

it('lists orders, sets supplier once with duplicate guard, syncs status', function () {
    $n = $this->order->order_number;
    $this->withToken($this->token)->getJson('/api/internal/orders?needs_supplier=1')
        ->assertOk()->assertJsonPath('orders.0.order_number', $n);
    $this->withToken($this->token)->postJson("/api/internal/orders/{$n}/supplier", ['shopbase_order_id' => 'SB1'])
        ->assertOk()->assertJsonPath('order.shopbase_order_id', 'SB1');
    $this->withToken($this->token)->postJson("/api/internal/orders/{$n}/supplier", ['shopbase_order_id' => 'SB2'])
        ->assertStatus(409);
    $this->withToken($this->token)->postJson("/api/internal/orders/{$n}/status", ['status' => 'confirmed'])
        ->assertOk()->assertJsonPath('order.status', 'confirmed');
});
