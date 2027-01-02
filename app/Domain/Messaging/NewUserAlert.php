<?php

namespace App\Domain\Messaging;

use App\Domain\Customers\Models\Customer;
use App\Domain\Messaging\Jobs\SendTelegramMessage;

/**
 * Staff Telegram alert for a new shopper account ("new_user" event/topic).
 * Only real accounts count: Google sign-in or a password account. Guest
 * checkout records (no google_id, no password) never alert.
 */
class NewUserAlert
{
    public static function created(Customer $customer, string $source): void
    {
        SendTelegramMessage::dispatch('new_user', SendTelegramMessage::template('👤 New user', [
            'Name' => $customer->name ?: '-',
            'Email' => $customer->email ?: '-',
            'Phone' => $customer->phone ?: '-',
            'Source' => $source,
            'Date' => now('Asia/Dhaka')->format('d M Y, h:i A'),
        ]));
    }

    /** Follow-up once mobile + delivery address are saved on complete-profile. */
    public static function profileCompleted(Customer $customer, ?string $district, ?string $thana, string $address): void
    {
        SendTelegramMessage::dispatch('new_user', SendTelegramMessage::template('👤 User profile completed', [
            'Name' => $customer->name ?: '-',
            'Phone' => $customer->phone ?: '-',
            'District' => $district ?: '-',
            'Thana' => $thana ?: '-',
            'Delivery address' => $address,
        ]));
    }
}
