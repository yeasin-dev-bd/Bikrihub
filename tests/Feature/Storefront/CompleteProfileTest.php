<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Customers\Models\Customer;
use App\Domain\Messaging\Jobs\SendTelegramMessage;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderPlaced;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Livewire\Storefront\Account;
use App\Livewire\Storefront\CompleteProfile;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->dhaka = District::query()->where('name', 'Dhaka')->firstOrFail();
    $this->mirpur = Thana::query()->where('district_id', $this->dhaka->id)->where('name', 'Mirpur')->firstOrFail();
});

function googleCustomer(): Customer
{
    $customer = Customer::query()->create(['name' => 'Yeasin', 'email' => 'yeasin@example.com']);
    $customer->forceFill(['google_id' => 'g-profile'])->save();

    return $customer;
}

it('redirects a new Google shopper to complete profile and imports the avatar', function () {
    Storage::fake(config('hellosquare.media_disk'));
    settings()->setMany('accounts', ['google' => true, 'google_client_id' => '123-abc.apps.googleusercontent.com']);
    settings()->set('accounts.google_client_secret', 'GOCSPX-test', secret: true);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII=');
    Http::fake(['https://example.com/*' => Http::response($png, 200, ['Content-Type' => 'image/png'])]);
    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andReturn((new GoogleUser)->map([
        'id' => 'g-new', 'name' => 'Yeasin', 'email' => 'yeasin@example.com', 'avatar' => 'https://example.com/me.png',
    ]));
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    $this->get('/account/google/callback')->assertRedirect(route('account.complete-profile'));

    $customer = Customer::query()->where('google_id', 'g-new')->firstOrFail();
    expect($customer->avatar_path)->not->toBeNull()
        ->and($customer->profileComplete())->toBeFalse();
});

it('saves mobile and delivery address and claims guest orders with that number', function () {
    $guest = Customer::query()->create(['phone' => '01712345678', 'name' => 'Guest name']);
    $order = new Order;
    $order->forceFill([
        'order_number' => 'HS-TEST1234', 'tracking_key' => Str::random(32), 'checkout_token' => (string) Str::uuid(),
        'customer_id' => $guest->id, 'status' => OrderStatus::Pending, 'payment_status' => 'unpaid',
        'payment_method' => 'cod', 'subtotal' => 69900, 'discount_amount' => 0, 'delivery_charge' => 6000,
        'total' => 75900, 'shipping_name' => 'Yeasin', 'shipping_phone' => '01712345678',
        'shipping_address' => 'House 1', 'placed_at' => now(),
    ])->save();
    $me = googleCustomer();

    Livewire::actingAs($me, 'customer')->test(CompleteProfile::class)
        ->set('name', 'Yeasin')->set('phone', '01712345678')
        ->set('districtId', $this->dhaka->id)->set('thanaId', $this->mirpur->id)
        ->set('address', 'House 5, Road 2, Mirpur')->set('label', 'Home')
        ->call('save')->assertHasNoErrors()->assertRedirect(route('account'));

    expect($me->fresh()->phone)->toBe('01712345678')
        ->and($me->fresh()->profileComplete())->toBeTrue()
        ->and($order->fresh()->customer_id)->toBe($me->id)
        ->and(Customer::query()->find($guest->id))->toBeNull()
        ->and($me->defaultAddress()->first()?->label)->toBe('Home');
});

it('refuses a number linked to another account', function () {
    $other = Customer::query()->create(['phone' => '01712345678', 'email' => 'other@example.com']);
    $other->forceFill(['google_id' => 'g-other'])->save();
    $me = googleCustomer();

    Livewire::actingAs($me, 'customer')->test(CompleteProfile::class)
        ->set('name', 'Yeasin')->set('phone', '01712345678')
        ->set('districtId', $this->dhaka->id)->set('thanaId', $this->mirpur->id)
        ->set('address', 'House 5, Road 2, Mirpur')
        ->call('save')->assertHasErrors('phone');
});

it('attaches a signed-in order to the account, not the phone guest record', function () {
    Event::fake([OrderPlaced::class]);
    Customer::query()->create(['phone' => '01712345678', 'name' => 'Guest']);
    $me = googleCustomer();
    $me->forceFill(['phone' => '01812345678'])->save();
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Hoodie', 'slug' => 'hoodie-'.Str::random(5),
        'price' => 69900, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 5])->save();

    $order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Yeasin', phone: '01712345678', address: 'House 5, Mirpur',
        districtId: $this->dhaka->id, thanaId: $this->mirpur->id, customerId: $me->id,
    ));

    expect($order->customer_id)->toBe($me->id);
});

it('sends a cancel request from My orders once', function () {
    Queue::fake();
    $me = googleCustomer();
    $order = new Order;
    $order->forceFill([
        'order_number' => 'HS-CANCEL12', 'tracking_key' => Str::random(32), 'checkout_token' => (string) Str::uuid(),
        'customer_id' => $me->id, 'status' => OrderStatus::Pending, 'payment_status' => 'unpaid',
        'payment_method' => 'cod', 'subtotal' => 69900, 'discount_amount' => 0, 'delivery_charge' => 6000,
        'total' => 75900, 'shipping_name' => 'Yeasin', 'shipping_phone' => '01712345678',
        'shipping_address' => 'House 1', 'placed_at' => now(),
    ])->save();

    $page = Livewire::actingAs($me, 'customer')->test(Account::class);
    $page->call('requestCancel', $order->id);
    $page->call('requestCancel', $order->id);

    Queue::assertPushed(SendTelegramMessage::class, 1);
    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});
