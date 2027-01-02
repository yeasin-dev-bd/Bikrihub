<?php

namespace App\Livewire\Admin\Orders;

use App\Domain\Access\Permission as P;
use App\Domain\Orders\Jobs\GenerateTestOrders;
use App\Domain\Orders\Models\Order;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Owner's test-order tool: generate real test orders (unique random
 * name/mobile, COD, Telegram alerts on) and delete them all again.
 * Orders are marked by the note "TEST ORDER 100-run".
 */
#[Layout('layouts.admin')]
class TestOrders extends Component
{
    public int $count = 100;

    public int $interval = 3;

    public ?string $message = null;

    public function generate(): void
    {
        $this->authorize(P::ManageOrders->value);
        $this->authorize(P::CreateOrders->value);
        $this->authorize(P::UpdateOrderStatus->value);

        $this->validate([
            'count' => ['required', 'integer', 'min:1', 'max:200'],
            'interval' => ['required', 'integer', 'min:0', 'max:60'],
        ]);

        GenerateTestOrders::dispatch($this->count, $this->interval, auth()->id());
        $this->message = "Generating {$this->count} test orders, one every {$this->interval} seconds. Telegram alerts will come as usual.";
    }

    public function deleteAll(): void
    {
        $this->authorize(P::ManageOrders->value);
        $this->authorize(P::CreateOrders->value);
        $this->authorize(P::UpdateOrderStatus->value);

        $deleted = DB::transaction(function () {
            $orders = Order::query()->where('customer_note', 'like', '%TEST ORDER%')->lockForUpdate()->get();
            foreach ($orders as $order) {
                $order->delete(); // items, payments, history cascade
            }

            return $orders->count();
        });

        $this->message = "Deleted {$deleted} test orders.";
    }

    public function render()
    {
        return view('livewire.admin.orders.test-orders', [
            'progress' => GenerateTestOrders::progress(auth()->id()),
            'testCount' => Order::query()->where('customer_note', 'like', '%TEST ORDER%')->count(),
        ]);
    }
}
