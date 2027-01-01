<x-layouts.store title="Page not found" noindex>
    <section class="mx-auto max-w-2xl px-4 py-16 text-center">
        <p class="text-6xl font-extrabold">404</p>
        <h1 class="mt-4 text-2xl font-bold">Page not found</h1>
        <p class="mt-2 text-stone-600">This page does not exist or was moved. Check the link, or start again from the home page.</p>
        <div class="mt-6 flex justify-center gap-3">
            <a href="{{ url('/') }}" class="rounded-lg bg-stone-900 px-5 py-2.5 font-semibold text-white">Home</a>
            <a href="{{ url('/shop') }}" class="rounded-lg border border-stone-300 px-5 py-2.5 font-semibold">Shop</a>
        </div>
    </section>
</x-layouts.store>
