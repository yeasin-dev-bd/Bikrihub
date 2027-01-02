<?php

namespace App\Livewire\Storefront;

use App\Domain\Customers\AvatarService;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Cart\CartService;
use App\Domain\Customers\Models\Customer;
use App\Domain\Messaging\Jobs\SendTelegramMessage;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Support\Money;
use Illuminate\Support\Facades\Cache;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Domain\Media\UploadRules;
use App\Domain\Orders\Models\Order;
use App\Domain\Questions\Models\ProductQuestion;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * "My account": the sign-in screen (SMS code or password, plus Google) and, once signed in,
 * the shopper's orders. Which ways are offered is set in Admin → Settings → Customer sign-in.
 */
class Account extends Component
{
    /** code | password */
    use WithFileUploads;

    use WithPagination;

    public string $method = 'code';

    /** New profile picture (saved as soon as it is chosen). */
    public mixed $avatar = null;

    public bool $avatarSaved = false;

    /** all | active | delivered | closed */
    public string $orderTab = 'all';

    public ?string $notice = null;

    public string $phone = '';

    public string $code = '';

    public string $login = '';

    public string $password = '';

    #[Locked]
    public string $stage = 'phone';   // phone | code

    #[Locked]
    public ?string $demoCode = null;

    /** Same-site page to return to after signing in (e.g. the product where they wanted to ask). */
    #[Locked]
    public ?string $back = null;

    public function mount(CustomerAccounts $accounts): void
    {
        $this->method = $accounts->codeEnabled() ? 'code' : 'password';
        $back = (string) request()->query('back', '');
        // Only a path on this site ("/products/x#questions"), never another website.
        if (preg_match('~^/(?![/\\\\])[^\s\\\\]*$~', $back)) {
            $this->back = $back;
            session()->put('url.intended', url($back)); // Google sign-in returns here too
        }
    }

    /** After a successful sign-in: go back to where the shopper came from, if anywhere. */
    private function returnBack(): void
    {
        if ($this->back) {
            $this->redirect(url($this->back));
        }
    }

    public function useMethod(string $method, CustomerAccounts $accounts): void
    {
        if (($method === 'code' && $accounts->codeEnabled()) || ($method === 'password' && $accounts->passwordEnabled())) {
            $this->method = $method;
            $this->resetErrorBag();
        }
    }

    /** Send an SMS code: to sign in, or (signed in with Google) to add a mobile number. */
    public function sendCode(OtpService $otp, CustomerAccounts $accounts): void
    {
        $addingNumber = $accounts->current() !== null;
        if (! ($addingNumber ? $accounts->smsReady() : $accounts->codeEnabled())) {
            return;
        }
        $this->validate(['phone' => ['required', 'string', 'max:20']], attributes: ['phone' => __('mobile number')]);
        if (! Phone::normalize($this->phone)) {
            $this->addError('phone', __('Please enter a valid mobile number.'));

            return;
        }
        try {
            $this->demoCode = $otp->send($this->phone, 'account');
        } catch (OtpException $e) {
            $this->addError('phone', $e->getMessage());

            return;
        }
        $this->stage = 'code';
    }

    public function verify(OtpService $otp, CustomerAccounts $accounts): void
    {
        $this->validate(['code' => ['required', 'digits:6']], attributes: ['code' => __('code')]);
        try {
            $otp->verify($this->phone, $this->code, 'account');
        } catch (OtpException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }
        $phone = (string) Phone::normalize($this->phone);

        if ($current = $accounts->current()) {
            if (! $this->linkNumber($current, $phone, $accounts)) {
                return;
            }
        } else {
            $customer = Customer::query()->firstOrCreate(['phone' => $phone]);
            $customer->forceFill(['phone_verified_at' => now()])->save();
            $accounts->signIn($customer);
        }
        $this->reset('code', 'demoCode', 'phone');
        $this->stage = 'phone';
        $this->returnBack();
    }

    public function passwordSignIn(CustomerAccounts $accounts): void
    {
        if (! $accounts->passwordEnabled()) {
            return;
        }
        $this->validate(['login' => ['required', 'string', 'max:190'], 'password' => ['required', 'string', 'max:100']],
            attributes: ['login' => __('mobile number or email'), 'password' => __('password')]);

        // Count tries against the account itself (the number as it is looked up, so
        // "+880 17…" and "017-…" share one counter) and against the visitor's IP.
        $key = 'customer-login:'.sha1(Phone::normalize($this->login) ?? mb_strtolower(trim($this->login)));
        $ipKey = 'customer-login-ip:'.request()->ip();
        foreach ([[$key, 8], [$ipKey, 30]] as [$limiter, $max]) {
            if (RateLimiter::tooManyAttempts($limiter, $max)) {
                $this->addError('login', __('Too many tries. Please wait :seconds seconds.', ['seconds' => RateLimiter::availableIn($limiter)]));

                return;
            }
        }
        $customer = $accounts->attempt($this->login, $this->password);
        if (! $customer) {
            RateLimiter::hit($key, 900);
            RateLimiter::hit($ipKey, 600);
            $this->addError('login', __('The mobile number/email or password is not correct.'));

            return;
        }
        RateLimiter::clear($key);
        $accounts->signIn($customer);
        $this->reset('password', 'login');
        $this->returnBack();
    }

    public function updatedAvatar(AvatarService $avatars, CustomerAccounts $accounts): void
    {
        $customer = $accounts->current();
        if (! $customer) {
            $this->reset('avatar');

            return;
        }
        $this->avatarSaved = false;
        $this->validate(
            ['avatar' => UploadRules::photo(required: true)],
            attributes: ['avatar' => __('profile picture')],
        );
        $key = 'avatar:'.$customer->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('avatar', __('Too many changes. Please try again later.'));
            $this->reset('avatar');

            return;
        }
        RateLimiter::hit($key, 3600);

        $avatars->store($customer, $this->avatar);
        $this->reset('avatar');
        $this->avatarSaved = true;
    }

    public function removeAvatar(AvatarService $avatars, CustomerAccounts $accounts): void
    {
        $customer = $accounts->current();
        if ($customer) {
            $avatars->remove($customer);
        }
        $this->avatarSaved = false;
    }

    public function changeNumber(): void
    {
        $this->reset('code', 'demoCode');
        $this->stage = 'phone';
    }

    /**
     * Signed in with Google and no mobile number yet: attach the confirmed number. If the number
     * already belongs to a shopper (earlier orders), the Google sign-in moves onto that record.
     */
    private function linkNumber(Customer $current, string $phone, CustomerAccounts $accounts): bool
    {
        $owner = Customer::query()->where('phone', $phone)->first();
        if (! $owner || $owner->is($current)) {
            $current->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();

            return true;
        }
        if ($owner->google_id && $owner->google_id !== $current->google_id) {
            $this->addError('code', __('This number is already linked to another Google account.'));

            return false;
        }
        DB::transaction(function () use ($owner, $current) {
            $googleId = $current->google_id;
            $current->forceFill(['google_id' => null])->save();
            $owner->forceFill([
                'google_id' => $googleId,
                'email' => $owner->email ?: $current->email,
                'name' => $owner->name ?: $current->name,
                'phone_verified_at' => now(),
            ])->save();
            if (! $current->orders()->exists()) {
                $current->delete();
            }
        });
        $accounts->signIn($owner->fresh() ?? $owner);

        return true;
    }

    public function setOrderTab(string $tab): void
    {
        if (in_array($tab, ['all', 'active', 'delivered', 'closed'], true)) {
            $this->orderTab = $tab;
            $this->resetPage('orders');
        }
    }

    /** Add a past order's items to the cart again (current prices/stock apply). */
    public function buyAgain(int $orderId, CustomerAccounts $accounts, CartService $cart): void
    {
        $customer = $accounts->current();
        $order = $customer?->orders()->with('items.product', 'items.variant')->find($orderId);
        if (! $order) {
            return;
        }
        $added = 0;
        foreach ($order->items as $item) {
            if ($item->product && $item->product->isVisible()) {
                $cart->add($item->product, $item->variant, max(1, (int) $item->quantity));
                $added++;
            }
        }
        $this->notice = $added > 0
            ? __('Added to your cart. Prices and stock are as they are now.')
            : __('Those items are no longer available.');
        $this->dispatch('cart-updated', count: $cart->count());
    }

    /** Customer asks to cancel from My orders: same Telegram request + dedupe as track-order. */
    public function requestCancel(int $orderId, CustomerAccounts $accounts): void
    {
        $customer = $accounts->current();
        $order = $customer?->orders()->with('items')->find($orderId);
        if (! $order || ! in_array($order->status, [OrderStatus::Pending, OrderStatus::PaymentPending, OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::OnHold, OrderStatus::NoAnswer], true)) {
            return;
        }
        if (Cache::add('cancel-request:'.$order->id, true, now()->addDay())) {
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
        }
        $this->notice = __('Cancel request sent. We will call you to confirm before cancelling.');
    }

    public function setDefaultAddress(int $addressId, CustomerAccounts $accounts): void
    {
        $customer = $accounts->current();
        if ($customer && $customer->addresses()->whereKey($addressId)->exists()) {
            $customer->addresses()->update(['is_default' => false]);
            $customer->addresses()->whereKey($addressId)->update(['is_default' => true]);
        }
    }

    public function deleteAddress(int $addressId, CustomerAccounts $accounts): void
    {
        $customer = $accounts->current();
        $address = $customer?->addresses()->find($addressId);
        if (! $address) {
            return;
        }
        $wasDefault = $address->is_default;
        $address->delete();
        if ($wasDefault) {
            $customer->addresses()->latest('id')->first()?->forceFill(['is_default' => true])->save();
        }
    }

    /** @return LengthAwarePaginator<int, Order> */
    private function orders(Customer $customer): LengthAwarePaginator
    {
        $statuses = match ($this->orderTab) {
            'active' => [OrderStatus::Pending, OrderStatus::PaymentPending, OrderStatus::PreOrder, OrderStatus::NoAnswer,
                OrderStatus::OnHold, OrderStatus::Scheduled, OrderStatus::Confirmed, OrderStatus::Processing,
                OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::FailedDelivery],
            'delivered' => [OrderStatus::Delivered, OrderStatus::PartialDelivered],
            'closed' => [OrderStatus::Cancelled, OrderStatus::Returned, OrderStatus::Returning, OrderStatus::Duplicate],
            default => null,
        };

        return Order::query()->where('customer_id', $customer->id)
            ->when($statuses, fn ($q) => $q->whereIn('status', array_map(fn (OrderStatus $s) => $s->value, $statuses)))
            ->with('items.product:id,name,slug')
            ->latest('placed_at')->latest('id')
            ->paginate(10, ['id', 'order_number', 'status', 'total', 'placed_at', 'tracking_key'], 'orders');
    }

    public function render(CustomerAccounts $accounts): View
    {
        $customer = $accounts->current();

        return view('livewire.storefront.account', [
            'customer' => $customer,
            'savedAddress' => $customer?->defaultAddress()->with(['district', 'thana'])->first(),
            'addresses' => $customer ? $customer->addresses()->with(['district', 'thana'])->orderByDesc('is_default')->latest('id')->get() : collect(),
            'orders' => $customer ? $this->orders($customer) : collect(),
            'questions' => $customer ? ProductQuestion::query()->where('customer_id', $customer->id)->where('is_hidden', false)
                ->with('product:id,name,slug')->latest('id')->limit(30)->get() : collect(),
            'codeOn' => $accounts->codeEnabled(),
            'passwordOn' => $accounts->passwordEnabled(),
            'googleOn' => $accounts->googleEnabled(),
            'canRegister' => $accounts->canCreatePasswordAccounts(),
            'canResetPassword' => $accounts->canResetPassword(),
            'smsReady' => $accounts->smsReady(),
        ]);
    }
}
