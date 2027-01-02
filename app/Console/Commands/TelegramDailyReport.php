<?php

namespace App\Console\Commands;

use App\Domain\Customers\Models\Customer;
use App\Domain\Messaging\Jobs\SendTelegramMessage;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Support\Money;
use Illuminate\Console\Command;

/** Nightly Telegram summary of the day's orders (Asia/Dhaka). */
class TelegramDailyReport extends Command
{
    protected $signature = 'hellosquare:telegram-daily-report';

    protected $description = 'Send the daily order summary to Telegram';

    public function handle(): int
    {
        $today = now('Asia/Dhaka')->startOfDay();
        $orders = Order::query()->where('created_at', '>=', $today->copy()->utc())->get();
        $by = fn (array $statuses) => $orders->filter(fn ($o) => in_array($o->status, $statuses, true))->count();
        // Real accounts only (Google or password); guest checkout records are excluded.
        $users = Customer::query()->where(fn ($q) => $q->whereNotNull('google_id')->orWhereNotNull('password'));
        SendTelegramMessage::dispatch('daily_report', SendTelegramMessage::template('📊 Daily report — '.$today->format('d M Y'), [
            'Total users' => (string) (clone $users)->count(),
            'New users today' => (string) (clone $users)->where('created_at', '>=', $today->copy()->utc())->count(),
            'New orders' => (string) $orders->count(),
            'Delivered' => (string) $by([OrderStatus::Delivered, OrderStatus::PartialDelivered]),
            'Cancelled' => (string) $by([OrderStatus::Cancelled]),
            'Returned' => (string) $by([OrderStatus::Returned, OrderStatus::Returning, OrderStatus::FailedDelivery]),
            'Order value' => Money::format((int) $orders->sum('total')),
        ]));

        return self::SUCCESS;
    }
}
