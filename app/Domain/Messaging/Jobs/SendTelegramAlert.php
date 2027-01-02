<?php

namespace App\Domain\Messaging\Jobs;

use App\Domain\Messaging\Telegram\TelegramBot;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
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
        $order = Order::query()->with('items.product.primaryImage')->find($this->orderId);
        if (! $order) {
            return;
        }
        $key = 'telegram.sent.'.$order->id.'.'.$this->event;
        if (Cache::has($key)) {
            return;
        }

        try {
            $text = self::message($order, $this->event);
            $photo = $this->event === 'order_placed'
                ? $order->items->first()?->product?->primaryImage?->url('card')
                : null;
            if ($photo && mb_strlen(strip_tags($text)) <= 1000) {
                try {
                    $bot->sendPhoto($photo, $text, $this->event);
                } catch (Throwable $e) {
                    Log::warning('Telegram photo failed, sent text only', ['order' => $order->order_number, 'event' => $this->event, 'error' => $e->getMessage()]);
                    $bot->send($text, event: $this->event); // photo trouble must not lose the alert
                }
            } else {
                $bot->send($text, event: $this->event);
            }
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
            'delivery_update' => '🚚 Order '.$e($order->status->label()),
            default => '🛒 New order',
        };

        // Yeasin's template: "Label : value" on one line, blank line between fields.
        $lines = ['<b>'.$title.'</b>', ''];
        $field = function (string $label, string $value) use (&$lines, $e) {
            $lines[] = '<b>'.$e($label).'</b> : <code>'.$e($value).'</code>';
            $lines[] = '';
        };

        $field('Order', '#'.$order->order_number);
        $field('Name', (string) $order->shipping_name);
        $field('Phone', (string) $order->shipping_phone);
        if ($order->customer_email) {
            $field('Email', (string) $order->customer_email);
        }
        $address = trim(implode(', ', array_filter([
            $order->shipping_address,
            $order->thana_name,
            $order->district_name,
        ])));
        if ($address !== '') {
            $field('Address', $address);
        }
        if ($event === 'order_placed') {
            foreach ($order->items->take(10) as $item) {
                $field('Product', (string) $item->name);
                $sku = $item->product?->sku
                    ?: ($item->sku && ! str_starts_with($item->sku, 'V-') ? $item->sku : null);
                if ($sku) {
                    $field('Sku', preg_replace('/^(\d+)-\d+$/', '$1', (string) $sku));
                }
                if ($item->variant_title) {
                    $field('Size', (string) $item->variant_title);
                }
                $field('Qty', (string) $item->quantity);
                $field('Price', Money::format($item->unit_price));
            }
            if ($order->items->count() > 10) {
                $lines[] = '… '.($order->items->count() - 10).' more';
                $lines[] = '';
            }
            if ($order->customer_note) {
                $field('Note', (string) str($order->customer_note)->limit(200));
            }
        }
        if ($event === 'order_returned') {
            if ($order->return_reason) {
                $field('Reason', (string) OrderStatusService::returnReasonLabel($order->return_reason));
            }
            if ($order->return_condition) {
                $field('Condition', $order->return_condition === 'damaged' ? 'Damaged (loss)' : 'Good, back in stock');
            }
            if ($order->returned_at) {
                $field('Returned', $order->returned_at->format('j M Y, g:i a'));
            }
        }
        // Price lines, always in this order: Selling Price, Delivery Charge, Total.
        $field('Selling Price', Money::format($order->subtotal));
        $field('Delivery Charge', Money::format($order->delivery_charge));
        if ($order->discount_amount > 0) {
            $field('Discount', '-'.Money::format($order->discount_amount));
        }
        $field('Total', Money::format($order->total)
            .' ('.strtoupper((string) $order->payment_method).')');
        if ($event === 'payment_received') {
            $field('Paid', Money::format($order->paid_amount));
        }
        // Direct link to this order in admin (for a return: the returned order itself).
        $lines[] = '<a href="'.$e(url(admin_path('orders/'.$order->order_number))).'">'
            .($event === 'order_returned' ? 'View returned order' : 'Open order').'</a>';

        return implode("\n", $lines);
    }
}
