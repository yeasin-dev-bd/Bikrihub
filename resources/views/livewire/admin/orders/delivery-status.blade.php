<div class="p-4 md:p-6" wire:poll.10s.visible><h1 class="text-2xl font-bold">Orders — Delivery Status</h1>
<p class="mt-1 text-sm text-gray-500">Change status or ShopBase Order ID; saves immediately.</p>
@if($saved)<p class="mt-3 rounded bg-green-50 px-3 py-2 font-semibold text-green-700">{{ $saved }}</p>@endif
<div class="mt-5 space-y-4">@forelse($orders as $o)
<article wire:key="d-{{ $o->id }}" class="rounded-lg border bg-white p-4 shadow-sm">
<div class="flex flex-wrap justify-between"><strong>{{ $o->order_number }}</strong><span>{{ $o->created_at?->format('d M Y, h:i A') }}</span></div>
<div class="mt-3 grid gap-3 md:grid-cols-3">
<div><b>{{ $o->shipping_name }}</b><br><a href="tel:{{ $o->shipping_phone }}">{{ $o->shipping_phone }}</a><br>{{ $o->shipping_address }}@if($o->district_name), {{ $o->district_name }}@endif</div>
<div>@foreach($o->items as $i)<div>{{ $i->name }}- Size: {{ $i->variant_title ?: '-' }} - Supplier: {{ str_starts_with($i->sku ?? '', 'DRP-') ? 'Dropify' : 'ShopBase' }} × {{ $i->quantity }}<br>Selling price: ৳{{ number_format($i->line_total/100) }}</div>@endforeach
<div class="mt-2">Delivery charge: ৳{{ number_format($o->delivery_charge/100) }}<br><b>Total: ৳{{ number_format($o->total/100) }}</b></div></div>
<div class="space-y-3"><label class="block text-sm font-semibold">Delivery Status
<select class="mt-1 w-full rounded border p-2" wire:change="updateStatus({{ $o->id }}, $event.target.value)">
@foreach($statuses as $v=>$label)<option value="{{ $v }}" @selected(($o->delivery_status ?? 'pending')===$v)>{{ $label }}</option>@endforeach</select></label>
<label class="block text-sm font-semibold">ShopBase Order ID
<input wire:ignore.self class="mt-1 w-full rounded border p-2" value="{{ $o->shopbase_order_id }}" placeholder="Enter ShopBase order ID" wire:change="updateShopbaseId({{ $o->id }}, $event.target.value)"></label></div>
</div></article>@empty<p class="rounded border bg-white p-6">No orders yet. New orders will appear here.</p>@endforelse</div>
<div class="mt-5">{{ $orders->links() }}</div></div>
