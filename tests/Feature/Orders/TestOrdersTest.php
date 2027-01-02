<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Jobs\GenerateTestOrders;
use App\Domain\Orders\Models\Order;
use App\Livewire\Admin\Orders\TestOrders;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Hoodie', 'slug' => 'hoodie', 'price' => 74900, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 500])->save();
});

it('generates unique real test orders with mixed statuses', function () {
    $user = staff(Role::SuperAdmin);

    (new GenerateTestOrders(20, 0, $user->id))->handle(
        app(\App\Domain\Checkout\Actions\PlaceOrder::class),
        app(\App\Domain\Orders\OrderStatusService::class),
        app(\App\Domain\Payments\PaymentService::class),
    );

    $orders = Order::query()->where('customer_note', 'like', '%TEST ORDER%')->get();
    expect($orders)->toHaveCount(20)
        ->and($orders->pluck('shipping_phone')->unique())->toHaveCount(20)
        ->and($orders->pluck('shipping_name')->unique())->toHaveCount(20)
        ->and($orders->every(fn (Order $o) => $o->payment_method === 'cod'))->toBeTrue();

    $paid = $orders->filter(fn (Order $o) => $o->status === OrderStatus::Delivered && $o->amountDue() === 0);
    expect($paid)->not->toBeEmpty()
        ->and(GenerateTestOrders::progress($user->id)['done'])->toBeTrue()
        ->and(GenerateTestOrders::progress($user->id)['created'])->toBe(20);
});

it('queues generation from the admin page and caps the count', function () {
    Queue::fake();
    $this->actingAs(staff(Role::SuperAdmin));

    Livewire::test(TestOrders::class)
        ->set('count', 100)->set('interval', 3)
        ->call('generate')
        ->assertHasNoErrors();
    Queue::assertPushed(GenerateTestOrders::class, fn (GenerateTestOrders $job) => $job->count === 100 && $job->intervalSeconds === 3);

    Livewire::test(TestOrders::class)
        ->set('count', 500)
        ->call('generate')
        ->assertHasErrors(['count']);
});

it('deletes only test orders', function () {
    $user = staff(Role::SuperAdmin);
    (new GenerateTestOrders(3, 0, $user->id))->handle(
        app(\App\Domain\Checkout\Actions\PlaceOrder::class),
        app(\App\Domain\Orders\OrderStatusService::class),
        app(\App\Domain\Payments\PaymentService::class),
    );
    $real = Order::query()->first();
    $real->forceFill(['customer_note' => null])->save();

    $this->actingAs($user);
    Livewire::test(TestOrders::class)->call('deleteAll')->assertHasNoErrors();

    expect(Order::query()->count())->toBe(1)
        ->and(Order::query()->first()->id)->toBe($real->id);
});

it('blocks staff without order permissions', function () {
    $this->actingAs(staff(Role::Moderator));

    Livewire::test(TestOrders::class)->call('generate')->assertForbidden();
});
