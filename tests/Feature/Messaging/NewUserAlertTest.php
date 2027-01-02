<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Messaging\Jobs\SendTelegramMessage;
use App\Domain\Messaging\NewUserAlert;
use App\Domain\Messaging\Telegram\TelegramBot;
use Illuminate\Support\Facades\Queue;

it('dispatches a new user alert with the shop template', function () {
    Queue::fake();
    $customer = Customer::query()->create(['name' => 'Yeasin', 'email' => 'yeasin@example.com']);
    $customer->forceFill(['google_id' => 'g-1'])->save();

    NewUserAlert::created($customer, 'Google');

    Queue::assertPushed(SendTelegramMessage::class, fn (SendTelegramMessage $job) => $job->event === 'new_user'
        && str_contains($job->html, '👤 New user')
        && str_contains($job->html, '<b>Name</b> : <code>Yeasin</code>')
        && str_contains($job->html, '<b>Phone</b> : <code>-</code>')
        && str_contains($job->html, '<b>Source</b> : <code>Google</code>'));
});

it('dispatches a profile completed follow-up on the same event', function () {
    Queue::fake();
    $customer = Customer::query()->create(['name' => 'Yeasin', 'phone' => '01712345678']);

    NewUserAlert::profileCompleted($customer, 'Dhaka', 'Mirpur', 'House 5, Road 2');

    Queue::assertPushed(SendTelegramMessage::class, fn (SendTelegramMessage $job) => $job->event === 'new_user'
        && str_contains($job->html, '👤 User profile completed')
        && str_contains($job->html, '<b>District</b> : <code>Dhaka</code>')
        && str_contains($job->html, '<b>Delivery address</b> : <code>House 5, Road 2</code>'));
});

it('has a new user toggle in telegram events', function () {
    expect(TelegramBot::EVENTS)->toHaveKey('new_user', 'New user');
});

it('counts only real accounts in the daily report', function () {
    Queue::fake();
    $google = Customer::query()->create(['name' => 'Google user', 'email' => 'g@example.com']);
    $google->forceFill(['google_id' => 'g-2'])->save();
    $old = Customer::query()->create(['name' => 'Old user', 'phone' => '01712345679']);
    $old->forceFill(['password' => 'secret-password', 'created_at' => now()->subDays(3)])->save();
    Customer::query()->create(['name' => 'Guest', 'phone' => '01712345670']); // guest record, excluded

    $this->artisan('hellosquare:telegram-daily-report')->assertSuccessful();

    Queue::assertPushed(SendTelegramMessage::class, fn (SendTelegramMessage $job) => $job->event === 'daily_report'
        && str_contains($job->html, '<b>Total users</b> : <code>2</code>')
        && str_contains($job->html, '<b>New users today</b> : <code>1</code>'));
});
