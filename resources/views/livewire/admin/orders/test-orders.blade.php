<div class="p-4 md:p-6" wire:poll.2s.visible>
    <h1 class="text-2xl font-bold">Test orders</h1>
    <p class="mt-1 text-sm text-gray-500">Real test orders through the real checkout: unique random name and mobile each, Cash on Delivery, Telegram alerts come as usual. Statuses are mixed automatically (Pending, Confirmed, Ready, Shipped, Delivered, Paid, Cancelled, Returned).</p>

    @if ($message)
        <p class="mt-3 rounded bg-green-50 px-3 py-2 font-semibold text-green-700">{{ $message }}</p>
    @endif

    <div class="mt-5 rounded-lg border bg-white p-4 shadow-sm">
        <div class="grid gap-3 md:grid-cols-3">
            <label class="block text-sm font-semibold">How many orders (max 200)
                <input type="number" min="1" max="200" wire:model="count" class="mt-1 w-full rounded border p-2">
                @error('count')<span class="text-sm text-red-600">{{ $message }}</span>@enderror
            </label>
            <label class="block text-sm font-semibold">Seconds between orders
                <input type="number" min="0" max="60" wire:model="interval" class="mt-1 w-full rounded border p-2">
                @error('interval')<span class="text-sm text-red-600">{{ $message }}</span>@enderror
            </label>
            <div class="flex items-end">
                <button type="button" wire:click="generate" wire:loading.attr="disabled" class="w-full rounded bg-blue-600 px-4 py-2 font-semibold text-white">Generate test orders</button>
            </div>
        </div>

        @if ($progress)
            <div class="mt-4 text-sm">
                <b>Progress:</b> {{ $progress['created'] }} / {{ $progress['total'] }} created
                @if ($progress['failed']) · {{ $progress['failed'] }} failed @endif
                @if ($progress['done']) · <span class="font-semibold text-green-700">Done</span> @else · running… @endif
                <div class="mt-2 h-2 w-full rounded bg-gray-200">
                    <div class="h-2 rounded bg-blue-600" style="width: {{ $progress['total'] ? min(100, round($progress['created'] / $progress['total'] * 100)) : 0 }}%"></div>
                </div>
            </div>
        @endif
    </div>

    <div class="mt-5 rounded-lg border bg-white p-4 shadow-sm">
        <p class="text-sm">Test orders in the shop now: <b>{{ $testCount }}</b> (note contains “TEST ORDER”).</p>
        <p class="mt-1 text-sm text-gray-500">Deleting removes these orders with their items, payments and history. Take a database backup first if you want to keep them.</p>
        <button type="button" wire:click="deleteAll" wire:confirm="Delete ALL test orders? This cannot be undone." class="mt-3 rounded bg-red-600 px-4 py-2 font-semibold text-white">Delete all test orders</button>
    </div>
</div>
