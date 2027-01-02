<?php

use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Str;

it('defines the wishlist Alpine store and serves wishlist items + empty state', function () {
    expect(file_get_contents(resource_path('js/app.js')))->toContain("Alpine.store('wishlist'")
        ->toContain('hs-wishlist');

    $this->get(route('wishlist.items'))->assertOk()->assertSee('Your wishlist is empty');

    $product = Product::query()->create(['type' => 'simple', 'name' => 'Audit Hoodie', 'slug' => 'audit-'.Str::random(5), 'price' => 69900, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->get(route('wishlist.items', ['ids' => $product->id]))->assertOk()->assertSee('Audit Hoodie');
});

it('keeps audit UI fixes in place', function () {
    $track = file_get_contents(resource_path('views/livewire/storefront/track-order.blade.php'));
    expect($track)->toContain('cancelMessage')->toContain('cancelError')->toContain('wire:target="requestCancel"');

    $checkout = file_get_contents(app_path('Livewire/Storefront/Checkout.php'));
    expect($checkout)->toContain('resetErrorBag($property)');

    $landing = file_get_contents(resource_path('views/landing/show.blade.php'));
    expect($landing)->toContain('DeliveryZone::query()')->not->toContain('৳60');

    $landingOrder = file_get_contents(app_path('Livewire/Storefront/LandingOrder.php'));
    expect($landingOrder)->toContain("'acceptTerms' => ['accepted']");

    $thanks = file_get_contents(resource_path('views/storefront/thanks.blade.php'));
    expect($thanks)->toContain("->implode(', ')")->not->toContain('@endif @if ($order->district_name)');
});
