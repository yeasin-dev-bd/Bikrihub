<?php

namespace App\Http\Controllers\Internal;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Settings\SettingsRepository;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Internal API for the owner's own Bikri Hub MCP server (sales automation).
 * Auth: Bearer token; only its SHA-256 hash is stored
 * (settings key internal_api.token_hash, or env BIKRIHUB_INTERNAL_TOKEN_HASH).
 * No token configured = every endpoint answers 404 (feature off).
 * Status changes go through OrderStatusService, so Telegram alerts fire as usual.
 */
class InternalOrderController extends Controller
{
    public function __construct(private SettingsRepository $settings) {}

    private function authorize(Request $request): ?JsonResponse
    {
        $hash = (string) ($this->settings->get('internal_api.token_hash') ?: env('BIKRIHUB_INTERNAL_TOKEN_HASH', ''));
        if ($hash === '') {
            return response()->json(['error' => 'not_found'], 404);
        }
        $token = (string) $request->bearerToken();
        if ($token === '' || ! hash_equals($hash, hash('sha256', $token))) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        return null;
    }

    private function present(Order $order): array
    {
        return [
            'order_number' => $order->order_number,
            'status' => $order->status->value,
            'delivery_status' => $order->delivery_status ?? null,
            'shopbase_order_id' => $order->shopbase_order_id ?? null,
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status,
            'selling_price_bdt' => $order->subtotal / 100,
            'delivery_charge_bdt' => $order->delivery_charge / 100,
            'discount_bdt' => $order->discount_amount / 100,
            'total_bdt' => $order->total / 100,
            'paid_bdt' => $order->paid_amount / 100,
            'due_bdt' => max(0, $order->total - $order->paid_amount) / 100,
            'customer' => [
                'name' => $order->shipping_name,
                'phone' => $order->shipping_phone,
                'email' => $order->customer_email,
                'address' => $order->shipping_address,
                'thana' => $order->thana_name,
                'district' => $order->district_name,
            ],
            'note' => $order->customer_note,
            'placed_at' => $order->placed_at?->toIso8601String(),
            'items' => $order->items->map(fn ($i) => [
                'name' => $i->name,
                'variant' => $i->variant_title,
                'sku' => $i->sku,
                'quantity' => $i->quantity,
                'unit_price_bdt' => $i->unit_price / 100,
            ])->all(),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        if ($deny = $this->authorize($request)) {
            return $deny;
        }
        $query = Order::query()->with('items')->latest('placed_at');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($request->boolean('needs_supplier')) {
            $query->whereNull('shopbase_order_id')
                ->whereNotIn('status', OrderStatus::voidValues());
        }

        return response()->json(['orders' => $query->limit(100)->get()->map(fn ($o) => $this->present($o))->all()]);
    }

    public function show(Request $request, string $number): JsonResponse
    {
        if ($deny = $this->authorize($request)) {
            return $deny;
        }
        $order = Order::query()->with('items')->where('order_number', $number)->first();
        if (! $order) {
            return response()->json(['error' => 'order_not_found'], 404);
        }

        return response()->json(['order' => $this->present($order)]);
    }

    public function updateStatus(Request $request, string $number, OrderStatusService $service): JsonResponse
    {
        if ($deny = $this->authorize($request)) {
            return $deny;
        }
        $data = $request->validate([
            'status' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:500'],
            'return_reason' => ['nullable', 'string'],
            'return_condition' => ['nullable', 'in:restock,damaged'],
        ]);
        $order = Order::query()->with('items')->where('order_number', $number)->first();
        if (! $order) {
            return response()->json(['error' => 'order_not_found'], 404);
        }
        $to = OrderStatus::tryFrom($data['status']);
        if (! $to) {
            return response()->json(['error' => 'unknown_status'], 422);
        }
        try {
            $updated = $service->transition(
                $order, $to, null, $data['note'] ?? 'MCP sync',
                returnCondition: $data['return_condition'] ?? 'restock',
                returnReason: $data['return_reason'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['order' => $this->present($updated->load('items'))]);
    }

    /** Record the ShopBase order id. Duplicate guard: refuse if already set to a different id. */
    public function setSupplier(Request $request, string $number): JsonResponse
    {
        if ($deny = $this->authorize($request)) {
            return $deny;
        }
        $data = $request->validate(['shopbase_order_id' => ['required', 'string', 'max:80']]);
        $order = Order::query()->with('items')->where('order_number', $number)->first();
        if (! $order) {
            return response()->json(['error' => 'order_not_found'], 404);
        }
        if (! empty($order->shopbase_order_id) && $order->shopbase_order_id !== $data['shopbase_order_id']) {
            return response()->json([
                'error' => 'supplier_already_set',
                'shopbase_order_id' => $order->shopbase_order_id,
            ], 409);
        }
        $order->forceFill([
            'shopbase_order_id' => $data['shopbase_order_id'],
            'delivery_status' => 'submitted',
        ])->save();

        return response()->json(['order' => $this->present($order)]);
    }
}
