@php
    $title = $category ? \App\Support\Seo::categoryTitle($category) : (($offersOnly ?? false) ? 'Special Offers' : 'Shop All Products Price in Bangladesh');
    $sorts = ['popular' => __('Default Sorting'), 'newest' => __('Newest'), 'price_asc' => __('Price: low to high'), 'price_desc' => __('Price: high to low')];
@endphp
<x-layouts.store :title="$title" :description="$category ? \App\Support\Seo::categoryDescription($category) : 'Bikri Hub-এর সব প্রোডাক্ট একসাথে — Men, Women ও Gadgets collection, সারাদেশে Cash on Delivery (COD)। পছন্দেরটি বেছে সহজে অর্ডার করুন।'" :canonical="$category ? route('categories.show', $category) : route('shop')">
    @if ($products->count() > 0 && (int) request('page', 1) === 1)
        <x-tracking.event name="ViewCategory" :data="[
            'category' => $title,
            'items' => collect($products->items())->take(10)->map(fn ($p) => \App\Domain\Tracking\Tracking::item(\App\Domain\Tracking\Tracking::itemIdFor($p), $p->name, $p->price))->values()->all(),
        ]" />
    @endif
    <x-slot:head>
        @if ($category)
            <script type="application/ld+json">{!! json_encode([
                "\x40context" => 'https://schema.org', '@type' => 'BreadcrumbList',
                'itemListElement' => array_values(array_filter([
                    ['@type' => 'ListItem', 'position' => 1, 'name' => __('Home'), 'item' => route('home')],
                    $category->parent ? ['@type' => 'ListItem', 'position' => 2, 'name' => $category->parent->name, 'item' => route('categories.show', $category->parent)] : null,
                    ['@type' => 'ListItem', 'position' => $category->parent ? 3 : 2, 'name' => $category->name, 'item' => route('categories.show', $category)],
                ])),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
        @endif
    @php $itemList=['@context'=>'https://schema.org','@type'=>'ItemList','name'=>$title,'itemListElement'=>$products->take(24)->values()->map(fn($pr,$i)=>['@type'=>'ListItem','position'=>$i+1,'url'=>route('products.show',$pr),'name'=>$pr->name])->all()]; @endphp
<script type="application/ld+json">@json($itemList)</script>
</x-slot:head>

    @php
        $heading = $category ? \App\Support\Seo::categoryLabel($category) : (($offersOnly ?? false) ? 'Special Offers' : 'Shop');
        $cardTitle = 'relative mb-4 flex items-center justify-between border-b border-stone-200 pb-3 text-[13px] font-bold tracking-[0.08em] text-[#232930] uppercase';
        $underline = 'absolute -bottom-px left-0 h-[2px] w-[148px] bg-accent';
        $box = 'size-4 rounded-[3px] border-stone-300 accent-[var(--accent)]';
        $active = count($filters['sub']) + count($filters['flag']) + ((($filters['min'] !== null && (int) $filters['min'] > (int) ($bounds['min'] ?? 0)) || ($filters['max'] !== null && (int) $filters['max'] < (int) ($bounds['max'] ?? PHP_INT_MAX))) ? 1 : 0);
    @endphp
    <div class="bg-[#f4f4f4] pb-14">
    <div class="mx-auto max-w-[1512px] px-4">
        <div class="flex flex-wrap items-center justify-between gap-2 py-4">
            <h1 class="text-[22px] font-medium text-[#232930] sm:text-[26px]">{{ $heading }}</h1>
            <nav aria-label="{{ __('Breadcrumb') }}" class="text-[13px] text-[#444]">
                <ol class="flex flex-wrap items-center gap-1.5">
                    <li><a href="{{ route('home') }}" class="hover:text-accent">{{ __('Home') }}</a></li>
                    @if ($category?->parent && $category->parent->is_active)
                        <li aria-hidden="true"><x-icon name="chevron-right" class="size-3" /></li>
                        <li><a href="{{ route('categories.show', $category->parent) }}" class="hover:text-accent">{{ $category->parent->name }}</a></li>
                    @endif
                    <li aria-hidden="true"><x-icon name="chevron-right" class="size-3" /></li>
                    <li aria-current="page" class="text-[#232930]">{{ $heading }}</li>
                </ol>
            </nav>
@if($category)<p class="mt-2 max-w-3xl text-sm text-gray-600">{{ \App\Support\Seo::categoryDescription($category) }}</p>@endif

        </div>

        @if (($feedRows ?? collect())->isNotEmpty())
            <div class="mt-2">@include('storefront.home.category-rows', ['rows' => $feedRows])</div>
        @else
        <form method="get" x-data="{ filters: false }" class="grid items-start gap-5 lg:grid-cols-[290px_1fr]" x-ref="f">
            @if (! empty($offers))<input type="hidden" name="offers" value="1">@endif
            {{-- Sidebar filters (drawer on phones) --}}
            <div class="fixed inset-0 z-50 bg-black/40 lg:hidden" x-cloak x-show="filters" x-on:click="filters = false"></div>
            <aside class="fixed inset-y-0 left-0 z-50 w-[85%] -translate-x-full max-w-xs space-y-2.5 overflow-y-auto bg-[#f4f4f4] p-3 transition-transform lg:static lg:z-auto lg:w-auto lg:max-w-none lg:translate-x-0 lg:overflow-visible lg:bg-transparent lg:p-0"
                   :class="filters ? 'translate-x-0' : '-translate-x-full'" aria-label="{{ __('Filters') }}">
                @if ($children->isNotEmpty())
                    <section x-data="{ open: true }" class="rounded-md bg-white px-3.5 py-4 shadow-[0_1px_4px_rgba(0,0,0,.05)]">
                        <button type="button" x-on:click="open = !open" class="{{ $cardTitle }} w-full">{{ __('Filter by category') }}<span class="{{ $underline }}"></span><span class="text-[18px] leading-none text-[#646464]" x-text="open ? '−' : '+'"></span></button>
                        <div x-show="open" class="space-y-2.5">
                            @foreach ($children as $child)
                                <label class="flex cursor-pointer items-center gap-2.5 text-[14px] text-[#444] hover:text-accent">
                                    <input type="checkbox" name="sub[]" value="{{ $child->slug }}" @checked(in_array($child->slug, $filters['sub'], true)) x-on:change="$refs.f.submit()" class="{{ $box }}"> {{ $child->name }}
                                </label>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if ($bounds['max'] > $bounds['min'])
                    <section x-data="{ open: true, lo: {{ $filters['min'] ?? $bounds['min'] }}, hi: {{ $filters['max'] ?? $bounds['max'] }}, min: {{ $bounds['min'] }}, max: {{ $bounds['max'] }} }" class="rounded-md bg-white px-3.5 py-4 shadow-[0_1px_4px_rgba(0,0,0,.05)]">
                        <button type="button" x-on:click="open = !open" class="{{ $cardTitle }} w-full">{{ __('Price range') }}<span class="{{ $underline }} !w-[94px]"></span><span class="text-[18px] leading-none text-[#646464]" x-text="open ? '−' : '+'"></span></button>
                        <div x-show="open">
                            <div class="flex justify-between px-1 text-[13px] text-[#232930]"><span>৳ <span x-text="lo"></span></span><span>৳ <span x-text="hi"></span></span></div>
                            <div class="relative mx-2 mt-3 h-5">
                                <div class="absolute top-1/2 h-1 w-full -translate-y-1/2 rounded bg-stone-200"></div>
                                <div class="absolute top-1/2 h-1 -translate-y-1/2 rounded bg-accent" :style="`left:${(lo - min) / (max - min) * 100}%;right:${100 - (hi - min) / (max - min) * 100}%`"></div>
                                <input type="range" name="min" :min="min" :max="max" x-model.number="lo" x-on:input="lo = Math.min(lo, hi)" x-on:change="$refs.f.submit()" aria-label="{{ __('Minimum price') }}" class="hs-range absolute inset-0 w-full">
                                <input type="range" name="max" :min="min" :max="max" x-model.number="hi" x-on:input="hi = Math.max(hi, lo)" x-on:change="$refs.f.submit()" aria-label="{{ __('Maximum price') }}" class="hs-range absolute inset-0 w-full">
                            </div>
                        </div>
                    </section>
                @endif

                <section x-data="{ open: true }" class="rounded-md bg-white px-3.5 py-4 shadow-[0_1px_4px_rgba(0,0,0,.05)]">
                    <button type="button" x-on:click="open = !open" class="{{ $cardTitle }} w-full">{{ __('Product flag') }}<span class="{{ $underline }} !w-[106px]"></span><span class="text-[18px] leading-none text-[#646464]" x-text="open ? '−' : '+'"></span></button>
                    <div x-show="open" class="space-y-2.5">
                        @foreach (['best' => __('Best Selling'), 'new' => __('New Arrival'), 'offer' => __('Offered Items')] as $key => $label)
                            <label class="flex cursor-pointer items-center gap-2.5 text-[14px] text-[#444] hover:text-accent">
                                <input type="checkbox" name="flag[]" value="{{ $key }}" @checked(in_array($key, $filters['flag'], true) || ($key === 'offer' && ! empty($offers))) x-on:change="$refs.f.submit()" class="{{ $box }}"> {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </section>
                @if ($active > 0)
                    <a href="{{ url()->current() }}{{ ! empty($offers) ? '?offers=1' : '' }}" class="block rounded-md bg-white px-3.5 py-3 text-center text-[13px] font-semibold text-accent shadow-[0_1px_4px_rgba(0,0,0,.05)]">{{ __('Clear filters') }} ({{ $active }})</a>
                @endif
                <noscript><button type="submit" class="w-full rounded-md bg-accent py-2 text-white">{{ __('Apply') }}</button></noscript>
            </aside>

            {{-- Sort bar + grid --}}
            <div class="min-w-0">
                <div class="flex items-center justify-between gap-2 rounded-md bg-white px-2.5 py-2.5 shadow-[0_1px_4px_rgba(0,0,0,.05)] sm:gap-3 sm:px-3 sm:py-3">
                    <div class="flex items-center gap-2.5">
                        <button type="button" x-on:click="filters = true" class="inline-flex h-10 items-center gap-1.5 rounded-[4px] border border-stone-200 px-3 text-[13px] text-[#444] lg:hidden"><x-icon name="more" class="size-4" />{{ __('Filters') }}@if ($active) ({{ $active }})@endif</button>
                        <label for="sort" class="hidden text-[14px] font-semibold text-[#232930] sm:inline">{{ __('Sort By') }} :</label>
                        <select id="sort" name="sort" onchange="this.form.submit()" class="h-10 max-w-[150px] rounded-[4px] border sm:max-w-none border-stone-200 bg-white pr-8 pl-2.5 text-[13px] text-[#444] focus:border-accent focus:outline-none">
                            @foreach ($sorts as $key => $label)<option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="hidden text-[13px] text-[#888] md:inline">{{ trans_choice(':count product|:count products', $products->total(), ['count' => $products->total()]) }}</span>
                        <label for="per_page" class="sr-only">{{ __('Products per page') }}</label>
                        <select id="per_page" name="per_page" onchange="this.form.submit()" class="hidden h-10 rounded-[4px] sm:block border border-stone-200 bg-white pr-8 pl-2.5 text-[13px] text-accent focus:border-accent focus:outline-none">
                            @foreach (\App\Http\Controllers\Storefront\CategoryController::PER_PAGE as $n)<option value="{{ $n }}" @selected($perPage === $n)>{{ $n === 24 ? __('Default') : $n }}</option>@endforeach
                        </select>
                    </div>
                </div>

                @if ($products->isEmpty())
                    <p class="mt-5 rounded-md bg-white py-20 text-center text-[#646464]">{{ __('No products in this category yet.') }}</p>
                @else
                    @php $hsCols = (int) settings('storefront.cards_per_row', 4); @endphp
                    <div @class(['mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:gap-[18px]', 'xl:grid-cols-3' => $hsCols === 3, 'xl:grid-cols-4' => $hsCols === 4, 'xl:grid-cols-5' => $hsCols === 5])>
                        @foreach ($products as $product)
                            <x-product-card :product="$product" :eager="$loop->index < 2" />
                        @endforeach
                    </div>
                    <div class="mt-8">{{ $products->links() }}</div>
                @endif
            </div>
        </form>
        @endif
    </div>
    </div>
</x-layouts.store>
