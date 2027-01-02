@php use App\Domain\Support\Money; @endphp
<x-layouts.store :title="__('Invoice').' '.$order->order_number" :noindex="true">
    <div class="bg-[#faf8f3] print:bg-white">
        <div class="mx-auto max-w-[720px] px-4 py-8 sm:py-12">
            <div class="rounded-2xl bg-white p-6 shadow-[0_1px_4px_rgba(0,0,0,.05)] print:shadow-none">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 class="text-[20px] font-bold text-[#232930]">{{ __('Invoice') }}</h1>
                        <p class="font-mono text-sm text-[#646464]">{{ $order->order_number }}</p>
                        <p class="text-[13px] text-[#888]">{{ $order->placed_at?->format('d M Y, h:i A') }}</p>
                    </div>
                    <button type="button" onclick="window.print()" class="inline-flex h-10 items-center rounded-lg border border-accent px-4 text-sm font-semibold text-accent print:hidden">{{ __('Print') }}</button>
                </div>

                <div class="mt-6 text-[14px] text-[#444]">
                    <p class="font-semibold text-[#232930]">{{ $order->shipping_name }}</p>
                    <p>{{ $order->shipping_phone }}</p>
                    <p>{{ $order->shipping_address }}@if ($order->thana_name), {{ $order->thana_name }}@endif@if ($order->district_name), {{ $order->district_name }}@endif</p>
                    <p class="mt-1">{{ __('Status') }}: {{ $order->status->label() }} · {{ __('Payment') }}: {{ strtoupper((string) $order->payment_method) }} ({{ $order->payment_status }})</p>
                </div>

                <table class="mt-6 w-full text-[14px]">
                    <thead>
                        <tr class="border-b border-stone-200 text-left text-[#888]">
                            <th class="py-2 pr-2 font-semibold">{{ __('Item') }}</th>
                            <th class="py-2 pr-2 text-right font-semibold">{{ __('Qty') }}</th>
                            <th class="py-2 pr-2 text-right font-semibold">{{ __('Price') }}</th>
                            <th class="py-2 text-right font-semibold">{{ __('Total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($order->items as $item)
                            <tr class="border-b border-stone-100">
                                <td class="py-2 pr-2">{{ $item->name }}@if ($item->variant_title) <span class="text-[#888]">({{ $item->variant_title }})</span>@endif</td>
                                <td class="py-2 pr-2 text-right">{{ $item->quantity }}</td>
                                <td class="py-2 pr-2 text-right">{{ Money::format($item->unit_price) }}</td>
                                <td class="py-2 text-right">{{ Money::format($item->line_total) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <dl class="mt-4 space-y-1 text-[14px] text-[#444]">
                    <div class="flex justify-between"><dt>{{ __('Subtotal') }}</dt><dd>{{ Money::format($order->subtotal) }}</dd></div>
                    @if ($order->discount_amount > 0)
                        <div class="flex justify-between"><dt>{{ __('Discount') }}</dt><dd>-{{ Money::format($order->discount_amount) }}</dd></div>
                    @endif
                    <div class="flex justify-between"><dt>{{ __('Delivery charge') }}</dt><dd>{{ Money::format($order->delivery_charge) }}</dd></div>
                    <div class="flex justify-between border-t border-stone-200 pt-2 text-[16px] font-bold text-[#232930]"><dt>{{ __('Total') }}</dt><dd>{{ Money::format($order->total) }}</dd></div>
                </dl>
            </div>
            <p class="mt-4 print:hidden"><a href="{{ route('account') }}" class="text-sm font-semibold text-accent underline underline-offset-2">{{ __('Back to my account') }}</a></p>
        </div>
    </div>
</x-layouts.store>
