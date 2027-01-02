<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Events\PaymentReceived;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\PaymentService;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Orders\Show;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Hoodie', 'slug' => 'hoodie-pay', 'price' => 69900, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 10])->save();
    $this->dhakaId = District::query()->where('name', 'Dhaka')->value('id');
});

function codOrderForPayment(): Order
{
    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => test()->product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Pay Buyer', phone: '01712345676', address: 'House 1, Road 1',
        districtId: test()->dhakaId, thanaId: null,
    ));
}

it('records a full COD payment by hand and fires PaymentReceived', function () {
    Event::fake([PaymentReceived::class]);
    $order = codOrderForPayment();
    $payment = app(PaymentService::class)->recordManual($order, $order->total, 'cod', null, 'Collected by courier', staff(Role::Admin));

    $order->refresh();
    expect($payment->status)->toBe('paid')
        ->and($payment->gateway)->toBe('cod')
        ->and($order->paid_amount)->toBe($order->total)
        ->and($order->payment_status)->toBe('paid')
        ->and($order->amountDue())->toBe(0);
    Event::assertDispatched(PaymentReceived::class);
});

it('records a partial bKash payment, then the rest', function () {
    $order = codOrderForPayment();
    $service = app(PaymentService::class);
    $service->recordManual($order, 20000, 'bkash', 'BKX1234567', null, staff(Role::Admin));
    expect($order->fresh()->payment_status)->toBe('partial')
        ->and($order->fresh()->amountDue())->toBe($order->total - 20000);

    $service->recordManual($order->fresh(), $order->total - 20000, 'nagad', 'NGD7654321', null, staff(Role::Admin));
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and(Payment::query()->where('order_id', $order->id)->where('status', 'paid')->count())->toBe(2);
});

it('refuses more than the amount due and a reused transaction id', function () {
    $order = codOrderForPayment();
    $service = app(PaymentService::class);
    expect(fn () => $service->recordManual($order, $order->total + 100, 'cash', null, null, staff(Role::Admin)))
        ->toThrow(PaymentException::class);

    $service->recordManual($order, 10000, 'bkash', 'DUP1234567', null, staff(Role::Admin));
    expect(fn () => $service->recordManual($order->fresh(), 10000, 'bkash', 'DUP1234567', null, staff(Role::Admin)))
        ->toThrow(PaymentException::class);
    expect($order->fresh()->paid_amount)->toBe(10000);
});

it('marks paid from the admin order page with the amount locked to the full due', function () {
    $order = codOrderForPayment();
    $order->forceFill(['status' => 'delivered'])->save();
    Livewire::actingAs(staff(Role::Admin))->test(Show::class, ['order' => $order])
        ->assertSee('Amount is locked')
        ->assertDontSee('part payment')
        ->assertDontSee('wire:model="payAmount"', false)
        ->assertSee('recordPayment', false)
        ->call('recordPayment')
        ->assertHasNoErrors();
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->paid_amount)->toBe($order->total)
        ->and($order->fresh()->amountDue())->toBe(0);
});

it('keeps COD Paid locked until delivered, then records it from the button row', function () {
    $order = codOrderForPayment();
    Livewire::actingAs(staff(Role::Admin))->test(Show::class, ['order' => $order])
        ->assertSee('Delivered first, then Paid opens')
        ->call('recordPayment')
        ->assertHasErrors('payment');
    expect($order->fresh()->paid_amount)->toBe(0);

    $order->forceFill(['status' => 'delivered'])->save();
    Livewire::actingAs(staff(Role::Admin))->test(Show::class, ['order' => $order->fresh()])
        ->assertSee('Amount is locked')
        ->call('recordPayment')
        ->assertHasNoErrors();
    expect($order->fresh()->payment_status)->toBe('paid');
});

it('allows Paid anytime for non-COD orders', function () {
    $order = codOrderForPayment();
    $order->forceFill(['payment_method' => 'bkash'])->save();
    Livewire::actingAs(staff(Role::Admin))->test(Show::class, ['order' => $order->fresh()])
        ->set('payMethod', 'bkash')
        ->call('recordPayment')
        ->assertHasNoErrors();
    expect($order->fresh()->payment_status)->toBe('paid');
});
