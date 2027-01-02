@if ($products->isEmpty())
    <div class="rounded-md bg-white px-6 py-14 text-center">
        <span class="mx-auto grid size-16 place-items-center rounded-full bg-[#f4f4f4] text-[#bbb]"><x-icon name="heart" class="size-8" /></span>
        <p class="mt-4 text-[17px] font-semibold text-[#232930]">{{ __('Your wishlist is empty.') }}</p>
        <p class="mt-1 text-[14px] text-[#646464]">{{ __('Tap the heart on any product to save it here.') }}</p>
        <a href="{{ route('shop') }}" class="mt-5 inline-flex h-11 items-center rounded-lg bg-accent px-6 font-semibold text-white">{{ __('Start shopping') }}</a>
    </div>
@else
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-5 lg:gap-5">
        @foreach ($products as $product)
            <div class="relative">
                <x-product-card :product="$product" />
                <button type="button" x-on:click="$store.wishlist.toggle({{ $product->id }}); $el.closest('.relative').remove()" class="absolute top-3 right-3 z-10 grid size-8 place-items-center rounded-full bg-white text-red-500 shadow" aria-label="{{ __('Remove from wishlist') }}"><x-icon name="x" class="size-4" /></button>
            </div>
        @endforeach
    </div>
@endif
