<?php

namespace App\Domain\Messaging\Jobs;

use App\Domain\Messaging\Telegram\TelegramBot;
use App\Domain\Orders\Models\Order;
use App\Domain\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** One staff alert in the shop's Telegram group. Sent once per order and event, retried on network trouble. */
class SendTelegramAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 300];

    public function __construct(public int $orderId, public string $event) {}

    public function handle(TelegramBot $bot): void
    {
        if (! $bot->enabled($this->event)) {
            return;
        }
        $order = Order::query()->with('items')->find($this->orderId);
        if (! $order) {
            return;
        }
        $key = 'telegram.sent.'.$order->id.'.'.$this->event;
        if (Cache::has($key)) {
            return;
        }

        try {
            $bot->send(self::message($order, $this->event));
        } catch (Throwable $e) {
            Log::warning('Telegram alert failed', ['order' => $order->order_number, 'event' => $this->event, 'error' => $e->getMessage()]);
            throw $e; // the queue retries
        }
        Cache::put($key, true, now()->addDays(30));
    }

    public static function message(Order $order, string $event): string
    {
        $e = fn (?string $text) => htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = match ($event) {
            'payment_received' => '💳 Payment received',
            'order_cancelled' => '❌ Order cancelled',
            'order_returned' => '↩️ Order '.$e($order->status->label()),
            default => '🛒 New order',
        };

        $lines = ['<b>'.$title.'</b>', 'Order: <b>#'.$e($order->order_number).'</b>', ''];
        $lines[] = '👤 <b>Customer</b>';
        $lines[] = 'Name: '.$e($order->shipping_name);
        $lines[] = 'Phone: '.$e($order->shipping_phone);
        $address = trim(implode(', ', array_filter([
            $order->shipping_address,
            $order->thana_name,
            $order->district_name,
        ])));
        if ($address !== '') {
            $lines[] = 'Address: '.$e($address);
        }
        if ($event === 'order_placed') {
            $lines[] = '';
            $lines[] = '📦 <b>Items</b>';
            foreach ($order->items->take(10) as $index => $item) {
                $lines[] = ($index + 1).'. '.$e($item->name);
                if ($item->variant_title) {
                    $lines[] = '    Size: <b>'.$e($item->variant_title).'</b>';
                }
                $lines[] = '    Qty: '.$item->quantity.' × '.$e(Money::format($item->unit_price))
                    .' = '.$e(Money::format($item->line_total));
            }
            if ($order->items->count() > 10) {
                $lines[] = '… '.($order->items->count() - 10).' more';
            }
            if ($order->customer_note) {
                $lines[] = '';
                $lines[] = '📝 Note: '.$e(str($order->customer_note)->limit(200));
            }
            $lines[] = '';
            $lines[] = '💰 <b>Payment</b>';
            $lines[] = 'Subtotal: '.$e(Money::format($order->subtotal));
            if ($order->discount_amount > 0) {
                $lines[] = 'Discount: -'.$e(Money::format($order->discount_amount));
            }
            $lines[] = 'Delivery: '.$e(Money::format($order->delivery_charge));
        } else {
            $lines[] = '';
            $lines[] = '💰 <b>Payment</b>';
        }
        $lines[] = 'Total: <b>'.$e(Money::format($event === 'payment_received' ? $order->paid_amount : $order->total)).'</b> ('.$e(strtoupper($order->payment_method)).')';
        $lines[] = '';
        $lines[] = '<a href="'.$e(url(admin_path('orders/'.$order->order_number))).'">Open order</a>';

        return implode("\n", $lines);
    }
}
