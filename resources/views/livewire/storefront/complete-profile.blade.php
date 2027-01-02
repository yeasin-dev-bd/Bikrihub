<div class="rounded-2xl bg-white p-5 shadow-[0_1px_4px_rgba(0,0,0,.05)] sm:p-6">
    <h1 class="text-[20px] font-bold text-[#232930]">{{ __('Complete your profile') }}</h1>
    <p class="mt-1 text-[14px] text-[#646464]">{{ __('Save your mobile number and delivery address once — checkout will fill them in for you.') }}</p>

    @if ($customer)
        <div class="mt-5 flex items-center gap-3">
            @if ($customer->avatarUrl())
                <img src="{{ $customer->avatarUrl() }}" alt="{{ __('Your profile picture') }}" width="56" height="56" class="size-14 rounded-full object-cover ring-2 ring-white">
            @else
                <span class="grid size-14 place-items-center rounded-full bg-accent-50 text-accent"><x-icon name="user" class="size-6" /></span>
            @endif
            <div class="min-w-0">
                <p class="truncate font-semibold text-[#232930]">{{ $customer->name ?: __('Hello!') }}</p>
                @if ($customer->email)<p class="truncate text-[13px] text-[#888]">{{ $customer->email }}</p>@endif
            </div>
        </div>
    @endif

    <form wire:submit="save" class="mt-5 space-y-4">
        <x-account.field id="profile-name" :label="__('Full name')" icon="user" autocomplete="name" wire:model="name" :error="$errors->first('name')" />
        @if ($customer?->email)
            <div>
                <label for="profile-email" class="sr-only">{{ __('Email') }}</label>
                <input id="profile-email" type="email" value="{{ $customer->email }}" readonly disabled
                       class="h-12 w-full rounded-lg border border-[#ddd] bg-stone-50 px-3 text-[15px] text-[#646464]">
            </div>
        @endif
        <x-account.field id="profile-phone" :label="__('Mobile number')" icon="mobile" type="tel" inputmode="tel" autocomplete="tel" wire:model="phone" placeholder="01XXXXXXXXX" :error="$errors->first('phone')" />

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="profile-district" class="mb-1 block text-[13px] font-semibold text-[#444]">{{ __('District') }}</label>
                <select id="profile-district" wire:model.live="districtId" class="h-12 w-full rounded-lg border border-[#ddd] bg-white px-3 text-[15px] text-[#232930] focus:border-accent focus:outline-none" @error('districtId') aria-invalid="true" @enderror>
                    <option value="">{{ __('Select district') }}</option>
                    @foreach ($districts as $d)<option value="{{ $d->id }}">{{ $d->label() }}</option>@endforeach
                </select>
                @error('districtId')<p class="hs-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="profile-thana" class="mb-1 block text-[13px] font-semibold text-[#444]">{{ __('Thana / Upazila') }}</label>
                <select id="profile-thana" wire:model.live="thanaId" @disabled(! $districtId) class="h-12 w-full rounded-lg border border-[#ddd] bg-white px-3 text-[15px] text-[#232930] focus:border-accent focus:outline-none disabled:bg-stone-50" @error('thanaId') aria-invalid="true" @enderror>
                    <option value="">{{ __('Select thana') }}</option>
                    @foreach ($thanas as $t)<option value="{{ $t->id }}">{{ $t->label() }}</option>@endforeach
                </select>
                @error('thanaId')<p class="hs-error">{{ $message }}</p>@enderror
            </div>
        </div>

        <div>
            <label for="profile-address" class="mb-1 block text-[13px] font-semibold text-[#444]">{{ __('Delivery address') }}</label>
            <input id="profile-address" type="text" wire:model="address" autocomplete="street-address"
                   placeholder="{{ __('House, road, area — write your full address') }}"
                   class="h-12 w-full rounded-lg border border-[#ddd] px-3 text-[15px] text-[#232930] focus:border-accent focus:outline-none" @error('address') aria-invalid="true" @enderror>
            @error('address')<p class="hs-error">{{ $message }}</p>@enderror
        </div>

        <div>
            <span class="mb-1 block text-[13px] font-semibold text-[#444]">{{ __('Address label') }}</span>
            <div class="flex gap-2">
                @foreach (['Home', 'Office'] as $option)
                    <button type="button" wire:click="$set('label', '{{ $option }}')"
                            class="inline-flex h-10 items-center rounded-lg border px-4 text-sm font-semibold {{ $label === $option ? 'border-accent bg-accent-50 text-accent' : 'border-stone-300 text-[#444]' }}">
                        {{ __($option) }}
                    </button>
                @endforeach
            </div>
            @error('label')<p class="hs-error">{{ $message }}</p>@enderror
        </div>

        <x-account.button target="save">{{ __('Save profile') }}</x-account.button>
    </form>
</div>
