<?php

namespace App\Livewire\Storefront;

use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\CustomerMerger;
use App\Domain\Customers\Models\Customer;
use App\Domain\Messaging\NewUserAlert;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * "Complete your profile": right after the first Google sign-in (or whenever the
 * mobile / delivery address is still missing) the shopper saves full name, mobile,
 * district + thana (select boxes) and one delivery-address field. Email and the
 * profile picture come from Google and are shown read-only. Saving also claims
 * earlier guest orders placed with the same mobile number.
 */
class CompleteProfile extends Component
{
    public string $name = '';

    public string $phone = '';

    public ?int $districtId = null;

    public ?int $thanaId = null;

    public string $address = '';

    /** Home | Office */
    public string $label = 'Home';

    public bool $saved = false;

    /** Address being edited (null = the default one, or a new one with ?new=1). */
    public ?int $addressId = null;

    public bool $isNew = false;

    public function mount(CustomerAccounts $accounts): void
    {
        $customer = $accounts->current();
        if (! $customer) {
            $this->redirectRoute('account');

            return;
        }
        $this->isNew = request()->boolean('new');
        $this->addressId = request()->integer('address') ?: null;
        $saved = $this->isNew ? null
            : ($this->addressId
                ? $customer->addresses()->whereKey($this->addressId)->first()
                : $customer->defaultAddress()->first());
        $this->addressId = $saved?->id;
        $this->name = (string) ($saved?->name ?: $customer->name);
        $this->phone = (string) ($customer->phone ?: $saved?->phone);
        $this->districtId = $saved?->district_id;
        $this->thanaId = $saved?->thana_id;
        $this->address = (string) $saved?->address;
        $this->label = $saved?->label ?: 'Home';
    }

    public function updatedDistrictId(): void
    {
        $this->thanaId = null;
    }

    public function save(CustomerAccounts $accounts, CustomerMerger $merger): void
    {
        $customer = $accounts->current();
        if (! $customer) {
            $this->redirectRoute('account');

            return;
        }
        $wasComplete = $customer->profileComplete();
        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', function ($attr, $value, $fail) {
                if (! Phone::isValid($value)) {
                    $fail(__('Please enter a valid mobile number, e.g. 01712345678.'));
                }
            }],
            'districtId' => ['required', 'integer', Rule::exists('districts', 'id')->where('is_active', true)],
            'thanaId' => ['required', 'integer', Rule::exists('thanas', 'id')->where('district_id', $this->districtId)->where('is_active', true)],
            'address' => ['required', 'string', 'min:5', 'max:500'],
            'label' => ['required', Rule::in(['Home', 'Office'])],
        ], attributes: [
            'name' => __('full name'), 'phone' => __('mobile number'),
            'districtId' => __('district'), 'thanaId' => __('thana / upazila'),
            'address' => __('delivery address'), 'label' => __('address label'),
        ]);

        $phone = (string) Phone::normalize($this->phone);

        // The number must not belong to another account (Google or password).
        $owner = Customer::query()->where('phone', $phone)->whereKeyNot($customer->id)->first();
        if ($owner && ($owner->google_id || $owner->password)) {
            $this->addError('phone', __('This number is already linked to another account.'));

            return;
        }

        DB::transaction(function () use ($customer, $owner, $phone, $merger) {
            $me = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            // Claim earlier guest orders with this number: merge the guest record(s)
            // (no Google, no password) into this account so My orders shows them.
            $guests = Customer::query()->where('phone', $phone)->whereKeyNot($me->id)
                ->whereNull('google_id')->whereNull('password')->lockForUpdate()->get();
            foreach ($guests as $guest) {
                $merger->merge($guest, $me);
            }
            if ($me->phone !== $phone) {
                $me->phone_verified_at = null; // typed here, not confirmed by SMS code
            }
            $me->forceFill(['name' => trim($this->name), 'phone' => $phone])->save();

            $address = $this->addressId
                ? ($me->addresses()->whereKey($this->addressId)->first() ?? $me->addresses()->make())
                : ($me->addresses()->where('is_default', true)->first() ?? $me->addresses()->make());
            if ($address->is_default || ! $me->addresses()->where('is_default', true)->exists()) {
                $me->addresses()->update(['is_default' => false]);
                $address->is_default = true;
            }
            $address->forceFill([
                'label' => $this->label,
                'name' => trim($this->name),
                'phone' => $phone,
                'address' => trim($this->address),
                'district_id' => $this->districtId,
                'thana_id' => $this->thanaId,
                'is_default' => (bool) $address->is_default,
            ])->save();
        });

        if (! $wasComplete) {
            NewUserAlert::profileCompleted(
                $customer->fresh() ?? $customer,
                District::query()->whereKey($this->districtId)->value('name'),
                Thana::query()->whereKey($this->thanaId)->value('name'),
                trim($this->address),
            );
        }

        $this->saved = true;
        $this->redirectRoute('account');
    }

    public function render(CustomerAccounts $accounts): View
    {
        return view('livewire.storefront.complete-profile', [
            'customer' => $accounts->current(),
            'districts' => District::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_bn']),
            'thanas' => $this->districtId
                ? Thana::query()->where('district_id', $this->districtId)->where('is_active', true)->orderByDesc('is_metro')->orderBy('name')->get(['id', 'name', 'name_bn'])
                : collect(),
        ]);
    }
}
