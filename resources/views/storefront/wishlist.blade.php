<x-layouts.store :title="__('Wishlist')" :noindex="true">
    <div class="bg-[#faf8f3]">
        <div class="mx-auto max-w-[1512px] px-4 py-8 sm:py-12"
             x-data="{ html: '', failed: false }"
             x-init="fetch('{{ route('wishlist.items') }}?ids=' + $store.wishlist.ids.join(','), { headers: { Accept: 'text/html' } }).then(r => { if (!r.ok) throw new Error(r.status); return r.text(); }).then(h => html = h).catch(() => failed = true)">
            @include('storefront.partials.section-head', ['id' => 'wl-heading', 'title' => __('Wishlist'), 'href' => null])
            <div class="mt-7">
                <div x-show="!failed" x-html="html"><p class="py-10 text-center text-[#888]">{{ __('Loading…') }}</p></div>
                <p x-show="failed" x-cloak class="rounded-md bg-white p-10 text-center text-[#646464]">{{ __('Your wishlist could not be loaded.') }} <a href="{{ route('shop') }}" class="font-semibold text-accent">{{ __('Start shopping') }}</a></p>
            </div>
        </div>
    </div>
</x-layouts.store>
