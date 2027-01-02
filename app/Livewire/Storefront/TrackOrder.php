<?php

namespace App\Livewire\Storefront;

use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Domain\Messaging\Jobs\SendTelegramMessage;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Support\Money;
use Illuminate\Support\Facades\Cache;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Customer order tracking: order number + the phone used for the order.
 * Optional SMS code (setting storefront.track_requires_otp). A secret link
 * (?order=…&key=…, from the thank-you page) opens the order directly.
 * Attempts are rate limited per visitor and per order number so order
 * numbers cannot be guessed.
 */
class TrackOrder extends Component
{
    public string $orderNumber = '';

    public string $phone = '';

    public string $code = '';

    #[Locked]
    public string $stage = 'form';   // form | otp | result

    #[Locked]
    public ?int $orderId = null;

    #[Locked]
    public ?string $demoCode = null;

    #[Locked]
    public bool $cancelRequested = false;

    #[Locked]
    public ?string $cancelMessage = null;

    #[Locked]
    public ?string $cancelError = null;

    public function mount(): void
    {
        $number = strtoupper(trim((string) request()->query('order', '')));
        $key = (string) request()->query('key', '');
        if ($number !== '' && $key !== '') {
            $order = Order::query()->where('order_number', $number)->first(['id', 'tracking_key']);
            if ($order && hash_equals((string) $order->tracking_key, $key)) {
                $this->orderId = $order->id;
                $this->stage = 'result';
            }
        }
        $this->orderNumber = $number;
    }

    public function find(OtpService $otp): void
    {
        $this->validate([
            'orderNumber' => ['nullable', 'string', 'max:30'],
            'phone' => ['required', 'string', 'max:20'],
        ], attributes: ['orderNumber' => __('order number'), 'phone' => __('mobile number')]);

        $number = strtoupper(trim($this->orderNumber));
        $ipKey = 'track-ip:'.request()->ip();
        $orderKey = 'track-order:'.$number;
        if (RateLimiter::tooManyAttempts($ipKey, 15) || RateLimiter::tooManyAttempts($orderKey, 5)) {
            $this->addError('orderNumber', __('Too many tries. Please wait a few minutes and try again.'));

            return;
        }

        $phone = Phone::normalize($this->phone);
        // Order ID optional: phone alone finds the customer's latest order.
        $order = $phone ? Order::query()->where('shipping_phone', $phone)
            ->when($number !== '', fn ($q) => $q->where('order_number', $number))
            ->latest('id')->first(['id', 'shipping_phone']) : null;

        if (! $order) {
            RateLimiter::hit($ipKey, 600);
            RateLimiter::hit($orderKey, 600);
            $this->addError('orderNumber', __('We could not find an order with this mobile number.'));

            return;
        }

        if (settings('storefront.track_requires_otp', false)) {
            try {
                $this->demoCode = $otp->send($order->shipping_phone, 'track');
            } catch (OtpException $e) {
                $this->addError('phone', $e->getMessage());

                return;
            }
            $this->orderId = $order->id;
            $this->stage = 'otp';

            return;
        }

        $this->orderId = $order->id;
        $this->stage = 'result';
    }

    public function verify(OtpService $otp): void
    {
        if ($this->stage !== 'otp' || ! $this->orderId) {
            return;
        }
        $this->validate(['code' => ['required', 'digits:6']], attributes: ['code' => __('code')]);
        $order = Order::query()->findOrFail($this->orderId, ['id', 'shipping_phone']);

        try {
            $otp->verify($order->shipping_phone, $this->code, 'track');
        } catch (OtpException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }

        $this->stage = 'result';
        $this->demoCode = null;
    }

    /** Customer asks to cancel: staff get a Telegram request; nothing cancels by itself. */
    public function requestCancel(): void
    {
        $this->cancelMessage = null;
        $this->cancelError = null;
        if ($this->stage !== 'result' || ! $this->orderId) {
            $this->cancelError = __('Please track your order first, then request cancel.');

            return;
        }
        if ($this->cancelRequested) {
            $this->cancelMessage = __('Cancel request already sent. We will call you to confirm before cancelling.');

            return;
        }
        $order = Order::query()->with('items')->findOrFail($this->orderId);
        if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::PaymentPending, OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::OnHold, OrderStatus::NoAnswer], true)) {
            $this->cancelError = __('This order can no longer be cancelled online. Please call us.');

            return;
        }
        if (! Cache::add('cancel-request:'.$order->id, true, now()->addDay())) {
            $this->cancelRequested = true;
            $this->cancelMessage = __('Cancel request already sent. We will call you to confirm before cancelling.');

            return;
        }
        $item = $order->items->first();
        SendTelegramMessage::dispatch('order_cancelled', SendTelegramMessage::template('❌ Cancel request', [
            'Order' => '#'.$order->order_number,
            'Name' => $order->shipping_name,
            'Phone' => $order->shipping_phone,
            'Product' => $item?->name,
            'Size' => $item?->variant_title,
            'Total' => Money::format($order->total),
            'Status' => $order->status->label(),
        ]));
        $this->cancelRequested = true;
        $this->cancelMessage = __('Cancel request sent. We will call you to confirm before cancelling.');
    }

    public function startOver(): void
    {
        $this->reset('orderNumber', 'phone', 'code', 'stage', 'orderId', 'demoCode', 'cancelRequested', 'cancelMessage', 'cancelError');
    }

    public function render(): View
    {
        $order = $this->stage === 'result' && $this->orderId
            ? Order::query()->with(['items', 'history' => fn ($q) => $q->oldest('id'), 'shipments' => fn ($q) => $q->latest('id')])->find($this->orderId)
            : null;

        return view('livewire.storefront.track-order', ['order' => $order]);
    }
}
