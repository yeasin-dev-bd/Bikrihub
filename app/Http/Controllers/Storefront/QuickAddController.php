<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Support\Money;
use App\Domain\Tracking\Tracking;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * "Add To Cart" / "Buy now" buttons on product cards. The browser only sends
 * which product; price and stock come from the database (CartService).
 * Products with options (size, weight) need a choice, so they go to the product page.
 */
class QuickAddController extends Controller
{
    public function __invoke(Request $request, CartService $cart): JsonResponse
    {
        $data = $request->validate(['product' => ['required', 'integer']]);
        $product = Product::query()->visible()->with(Product::cardRelations())->find($data['product']);

        if (! $product) {
            return response()->json(['message' => __('This product is no longer available.')], 404);
        }
        if ($product->isWaitlist()) {
            return response()->json(['redirect' => $product->url()]);
        }
        $variant = null;
        if ($product->isVariable()) {
            if (! $request->filled('variant')) {
                return response()->json([
                    'needs_size' => true,
                    'message' => __('Please select a size'),
                    'product' => $product->name,
                    'variants' => $product->variants->where('is_active', true)->map(fn ($v) => [
                        'id' => $v->id, 'title' => $v->title, 'stock' => (int) $v->stock,
                        'price' => Money::format((int) $v->price),
                    ])->values(),
                ]);
            }
            $variant = $product->variants->firstWhere('id', (int) $request->input('variant'));
            if (! $variant || ! $variant->is_active || (int) $variant->stock <= 0) {
                return response()->json(['message' => __('Please select an available size')], 422);
            }
        }
        if (! $product->inStock()) {
            return response()->json(['message' => __('Sorry, this is out of stock.')], 422);
        }

        try {
            $cart->add($product, $variant, 1);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $subtotal = $cart->subtotal();

        return response()->json([
            'count' => $cart->count(),
            'subtotal' => $subtotal,
            'subtotal_formatted' => Money::format($subtotal),
            'redirect' => $request->boolean('buy_now') ? route('checkout') : null,
            'message' => __('Added to cart.'),
            'track' => Tracking::shopEvent('AddToCart', [
                'value' => round(($variant?->price ?? $product->price) / 100, 2),
                'items' => [Tracking::item(Tracking::itemIdFor($product, $variant), $product->name, ($variant?->price ?? $product->price), 1, $variant?->title)],
            ]),
        ]);
    }
}
