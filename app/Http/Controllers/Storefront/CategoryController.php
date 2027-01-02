<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\Models\Category;
use App\Domain\Content\StorefrontPreview;
use App\Support\CatalogueCache;
use App\Domain\Catalog\Models\Product;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class CategoryController extends Controller
{
    public const SORTS = ['popular', 'newest', 'price_asc', 'price_desc'];

    public const PER_PAGE = [12, 24, 36, 48];

    /** Products sold at least this many times carry the "Best Selling" flag. */
    public const BEST_SELLING_FROM = 300;

    /** All products ("Shop"). */
    public function index(Request $request): View { $q = $request->query(); $cacheable = (count($q) === 0 || array_keys($q) === ["page"]) && StorefrontPreview::active() === false; $data = $cacheable ? CatalogueCache::remember("category-index.p".max(1, (int) $request->query("page", 1)), fn () => $this->indexData($request)) : $this->indexData($request); return view("storefront.category", $data); } private function indexData(Request $request): array
    {
        $query = Product::query()->visible()->forCards();
        // "Offer Zone": products sold below their regular price.
        if ($offers = $request->boolean('offers')) {
            $query->whereColumn('compare_at_price', '>', 'price');
        }
        $children = Category::query()->active()->whereNull('parent_id')->ordered()->get();
        [$bounds, $filters] = $this->filter($query, $request, $children);

        return [
            'offers' => $offers,
            'offersOnly' => $offers,
            'category' => null,
            'children' => $children,
            'products' => $this->sorted($query, $request)->paginate($this->perPage($request))->withQueryString(),
            'sort' => $this->sortKey($request),
            'bounds' => $bounds,
            'filters' => $filters,
            'perPage' => $this->perPage($request),
        ];
    }

    public function show(Request $request, Category $category): View { $q = $request->query(); $cacheable = (count($q) === 0 || array_keys($q) === ["page"]) && StorefrontPreview::active() === false; $data = $cacheable ? CatalogueCache::remember("category.".$category->slug.".p".max(1, (int) $request->query("page", 1)), fn () => $this->showData($request, $category)) : $this->showData($request, $category); return view("storefront.category", $data); } private function showData(Request $request, Category $category): array
    {
        abort_unless($category->is_active, 404);

        // Include products from active sub-categories (one level deep is typical).
        $childIds = $category->children()->where('is_active', true)->pluck('id');
        $ids = $childIds->push($category->id)->all();

        $query = Product::query()->visible()->forCards()->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids));
        $children = $category->children()->where('is_active', true)->orderBy('position')->get();
        [$bounds, $filters] = $this->filter($query, $request, $children);


        // Parent categories render as a homepage-style feed: one carousel
        // section per populated subcategory (grandchildren flattened).
        $feedRows = collect();
        if (! $category->parent_id) {
            $preferred = [
                'mens-outfits' => ['hoodies', 'solid-shirt', 'mens-jackets', 'mens-sweatshirts', 't-shirts'],
                'womens-outfits' => ['saree', 'three-piece', 'womens-hoodies', 'womens-sweatshirts', 'womens-jackets', 'womens-sweaters'],
                'gadgets' => ['smart-watch', 'earbuds', 'power-bank', 'speaker', 'massage-gun', 'trimmer'],
            ][$category->slug] ?? [];
            $sections = collect();
            foreach ($children as $child) {
                $grand = $child->children()->where('is_active', true)->orderBy('position')->get()
                    ->filter(fn ($g) => $g->products()->visible()->exists());
                if ($grand->isNotEmpty()) { $sections = $sections->merge($grand); if ($child->products()->visible()->exists()) { $sections->push($child); } }
                elseif ($child->products()->visible()->exists()) { $sections->push($child); }
            }
            $sections = $sections->sortBy(fn ($s) => [($i = array_search($s->slug, $preferred, true)) === false ? 99 : $i, $s->position])->values();
            $feedRows = $sections->map(function ($section) {
                $ids = $section->children()->where('is_active', true)->pluck('id')->push($section->id);
                $products = Product::query()->visible()->forCards()
                    ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids))
                    ->latest()->limit(12)->get();
                $groups = $products->groupBy(fn ($p) => preg_replace('/\s*[-\x{2013}]\s*Design\s*\d+.*$/iu', '', preg_replace('/\s*\([^)]*\)\s*$/', '', $p->name)))->map(fn ($g) => $g->values());
                $mixed = collect();
                for ($i = 0; $mixed->count() < $products->count(); $i++) {
                    foreach ($groups as $g) { if (isset($g[$i])) { $mixed->push($g[$i]); } }
                }
                return ['category' => $section, 'products' => $mixed->values()];
            })->filter(fn ($r) => $r['products']->isNotEmpty())->values();
        }

        return [
            'category' => $category->load('parent'),
            'feedRows' => $feedRows,
            'children' => $children,
            'products' => $this->sorted($query, $request)->paginate($this->perPage($request))->withQueryString(),
            'sort' => $this->sortKey($request),
            'bounds' => $bounds,
            'filters' => $filters,
            'perPage' => $this->perPage($request),
        ];
    }

    private function perPage(Request $request): int
    {
        $n = (int) $request->query('per_page', 24);

        return in_array($n, self::PER_PAGE, true) ? $n : 24;
    }

    /**
     * Sidebar filters: sub-category (?sub[]=slug), price in taka (?min=&max=), flags (?flag[]=best|new|offer).
     * Returns the price bounds of the unfiltered list (for the slider) and the active filters.
     *
     * @param  Builder<Product>  $query
     * @param  Collection<int, Category>  $children
     * @return array{0: array{min: int, max: int}, 1: array{sub: list<string>, min: ?int, max: ?int, flag: list<string>}}
     */
    private function filter(Builder $query, Request $request, $children): array
    {
        $hsIds = (clone $query)->pluck('id'); // hsBounds
        $hsVar = \App\Domain\Catalog\Models\ProductVariant::query()->whereIn('product_id', $hsIds)->where('is_active', true)->where('price', '>', 0)->selectRaw('MIN(price) as mn, MAX(price) as mx')->first();
        $hsPrices = collect([(clone $query)->where('price', '>', 0)->min('price'), (clone $query)->where('price', '>', 0)->max('price'), $hsVar?->mn, $hsVar?->mx])->filter(fn ($v) => $v !== null && (int) $v > 0);
        $bounds = ['min' => (int) floor(($hsPrices->min() ?? 0) / 100), 'max' => (int) ceil(($hsPrices->max() ?? 0) / 100)];

        $sub = array_values(array_intersect(array_filter((array) $request->query('sub', []), 'is_string'), $children->pluck('slug')->all()));
        if ($sub !== []) {
            $ids = $children->whereIn('slug', $sub)->pluck('id');
            $query->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids));
        }
        $min = is_numeric($request->query('min')) ? max(0, (int) $request->query('min')) : null;
        $max = is_numeric($request->query('max')) ? max(0, (int) $request->query('max')) : null;
        if ($min !== null && $min > $bounds['min']) {
            $query->where(fn ($w) => $w->where('price', '>=', $min * 100)->orWhereHas('variants', fn ($v) => $v->where('is_active', true)->where('price', '>=', $min * 100)));
        }
        if ($max !== null && $max < $bounds['max']) {
            $query->where(fn ($w) => $w->where(fn ($x) => $x->where('price', '>', 0)->where('price', '<=', $max * 100))->orWhereHas('variants', fn ($v) => $v->where('is_active', true)->where('price', '<=', $max * 100)));
        }
        $flag = array_values(array_intersect(array_filter((array) $request->query('flag', []), 'is_string'), ['best', 'new', 'offer']));
        if ($flag !== []) {
            $query->where(function (Builder $q) use ($flag) {
                if (in_array('best', $flag, true)) {
                    $q->orWhere('sold_count', '>=', self::BEST_SELLING_FROM);
                }
                if (in_array('new', $flag, true)) {
                    $q->orWhere('published_at', '>=', now()->subDays(14));
                }
                if (in_array('offer', $flag, true)) {
                    $q->orWhereColumn('compare_at_price', '>', 'price');
                }
            });
        }

        return [$bounds, ['sub' => $sub, 'min' => $min, 'max' => $max, 'flag' => $flag]];
    }

    private function sortKey(Request $request): string
    {
        $sort = (string) $request->query('sort', 'popular');

        return in_array($sort, self::SORTS, true) ? $sort : 'popular';
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    private function sorted(Builder $query, Request $request): Builder
    {
        return match ($this->sortKey($request)) {
            'newest' => $query->latest('published_at'),
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            default => $query->orderByDesc('is_featured')->orderByDesc('sold_count')->latest('published_at'),
        };
    }
}
