<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Messaging\Jobs\SendTelegramAlert;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Reports\DashboardStats;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Orders\Index;
use App\Livewire\Admin\Orders\Show;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Hoodie', 'slug' => 'hoodie-ret', 'price' => 74900, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 50])->save();
    $this->service = app(OrderStatusService::class);
    $this->place = fn () => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Return Customer', phone: '01712345671', address: 'House 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
    $this->ship = function (Order $order) {
        foreach ([OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped] as $s) {
            $this->service->transition($order, $s);
        }
    };
});

it('stores return reason, condition and returned date, and notes it in history', function () {
    $order = ($this->place)();
    ($this->ship)($order);

    $this->service->transition($order, OrderStatus::Returned, returnCondition: 'damaged', returnReason: 'customer_refused');

    $fresh = $order->fresh();
    expect($fresh->status)->toBe(OrderStatus::Returned)
        ->and($fresh->return_reason)->toBe('customer_refused')
        ->and($fresh->return_condition)->toBe('damaged')
        ->and($fresh->returned_at)->not->toBeNull()
        ->and($fresh->history()->reorder()->latest('id')->first()->note)->toContain('Return reason: Customer refused');

    expect(fn () => $this->service->transition(($this->place)(), OrderStatus::Returned, returnReason: 'nope'))
        ->toThrow(InvalidArgumentException::class);
});

it('asks reason + condition on the order page and shows them in the info card', function () {
    $order = ($this->place)();
    ($this->ship)($order);

    $page = Livewire::actingAs(staff(Role::Manager))->test(Show::class, ['order' => $order])
        ->call('changeStatus', 'returned')
        ->assertSee('Why did the parcel come back?')
        ->assertSee('Customer refused')->assertSee('Wrong address/phone')
        ->assertSee('How did the returned parcel come back?');

    $page->set('returnReason', 'wrong_address_phone')->set('returnCondition', 'restock')
        ->call('changeStatus', 'returned')->assertHasNoErrors()
        ->assertSee('Reason: Wrong address/phone')
        ->assertSee('Condition: Good, back in stock');

    expect($order->fresh()->return_reason)->toBe('wrong_address_phone');
});

it('telegram return alert has reason, condition, price lines and a link to the returned order', function () {
    $order = ($this->place)();
    ($this->ship)($order);
    $this->service->transition($order, OrderStatus::Returned, returnCondition: 'restock', returnReason: 'product_issue');

    $text = SendTelegramAlert::message($order->fresh()->load('items'), 'order_returned');

    expect($text)->toContain('<b>Reason</b> : <code>Product issue</code>')
        ->toContain('<b>Condition</b> : <code>Good, back in stock</code>')
        ->toContain('<b>Selling Price</b> :')->toContain('<b>Delivery Charge</b> :')->toContain('<b>Total</b> :')
        ->toContain('View returned order')
        ->toContain(url(admin_path('orders/'.$order->order_number)));
});

it('dashboard card counts returned today and this month and links to the Returned tab', function () {
    $today = ($this->place)();
    ($this->ship)($today);
    $this->service->transition($today, OrderStatus::Returned, returnReason: 'other');

    $old = ($this->place)();
    ($this->ship)($old);
    $this->service->transition($old, OrderStatus::Returned, returnReason: 'other');
    $old->forceFill(['returned_at' => now()->subMonths(2)])->save();

    expect((new DashboardStats)->returns())->toBe(['today' => 1, 'month' => 1]);

    Livewire::actingAs(staff(Role::Admin))->test(Dashboard::class)
        ->assertSee('Returned today')->assertSee('1 this month')->assertSee('See returned orders');
});

it('returned tab lists newest return first with a returned date badge', function () {
    $first = ($this->place)();
    ($this->ship)($first);
    $this->service->transition($first, OrderStatus::Returned, returnReason: 'customer_unreachable');
    $first->forceFill(['returned_at' => now()->subDays(2)])->save();

    $second = ($this->place)();
    ($this->ship)($second);
    $this->service->transition($second, OrderStatus::Returned, returnReason: 'customer_refused');

    $page = Livewire::actingAs(staff(Role::Admin))->test(Index::class)->set('status', 'returned');
    $html = $page->html();
    expect(strpos($html, $second->order_number))->toBeLessThan(strpos($html, $first->order_number));
    $page->assertSee('Returned '.now()->format('d M'))->assertSee('Customer refused');
});

it('daily report includes returned today', function () {
    Queue::fake();
    $order = ($this->place)();
    ($this->ship)($order);
    $this->service->transition($order, OrderStatus::Returned, returnReason: 'other');

    $this->artisan('hellosquare:telegram-daily-report')->assertSuccessful();

    Queue::assertPushed(\App\Domain\Messaging\Jobs\SendTelegramMessage::class,
        fn ($job) => str_contains($job->html ?? '', 'Returned today'));
});
