<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\HomeLayout;
use App\Domain\Content\Models\Banner;
use App\Domain\Reviews\Models\Review;
use App\Http\Controllers\Controller;
use App\Domain\Content\StorefrontPreview;
use App\Support\CatalogueCache;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;

class HomeController extends Controller
{
    public function __invoke(): View { $data = StorefrontPreview::active() ? $this->homeData() : CatalogueCache::remember("home", fn () => $this->homeData()); return view("storefront.home", $data); } private function homeData(): array
    {
        // The owner's section order (Settings → Storefront); switched-off sections are not even loaded.
        $order = array_values(array_filter(HomeLayout::order(), HomeLayout::on(...)));
        $on = fn (string $key): bool => in_array($key, $order, true);
        $none = new Collection;

        // Each section loads on its own: if one fails, the error is logged and only that
        // section is left out, so the home page itself still opens.
        $section = fn (bool $show, Closure $load, mixed $empty = null): mixed => $show ? rescue($load, $empty ?? $none) : ($empty ?? $none);

        $categories = $section($on('categories'), fn () => Category::query()->active()->whereIn('slug',['solid-shirt','saree','three-piece','gadgets','hoodies','jackets','sweatshirts','t-shirts','pants','smart-watch','earbuds'])->whereHas('products')->ordered()->limit(16)->get());

        // "Top selling": the best sellers, shown as wide cards.
        $topSelling = $section($on('best_sellers'), fn () => Product::query()->visible()->orderByDesc('sold_count')->latest('published_at')->limit(HomeLayout::count('best_sellers'))->get());

        // One product carousel per home-page category (up to 10 products each).
        // Products from the category and its active sub-categories.
        $rows = $section($on('category_rows'), fn () => Category::query()->active()->where('show_on_home', true)->ordered()->limit(8)
            ->with(['children' => fn ($q) => $q->where('is_active', true)->select(['id', 'parent_id'])])->get()
            ->map(fn (Category $c) => [
                'category' => $c,
                'products' => Product::query()->visible()
                    ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $c->children->pluck('id')->push($c->id)))
                    ->latest('published_at')->limit(12)->get(),
            ])->filter(fn ($row) => $row['products']->isNotEmpty())->values()->toBase(), collect());

        $rows=$rows->map(function($row){ $groups=[]; foreach($row['products'] as $pr){ $sub=\Illuminate\Support\Facades\DB::table('category_product')->join('categories','categories.id','=','category_product.category_id')->where('category_product.product_id',$pr->id)->where('categories.parent_id',$row['category']->id)->value('categories.id') ?? 0; $groups[$sub][]=$pr; } $out=[]; for($i=0;$i<12 && count($out)<12;$i++){ foreach($groups as $g){ if(isset($g[$i])) $out[]=$g[$i]; if(count($out)>=12) break; } } $row['products']=collect($out); return $row; });
// "All products" grid, with Load more.
        $more = $section($on('all_products'), fn () => Product::query()->visible()->orderByDesc('is_featured')->latest('published_at')->limit(HomeLayout::count('all_products'))->get());

        // Card data (image, variants, bundle parts) for every list in one go, instead of once per list.
        rescue(fn () => (new Collection(array_merge($topSelling->all(), $more->all(), ...$rows->map(fn ($r) => $r['products']->all())->all())))
            ->load(Product::cardRelations()));

        $showHero = $on('hero');
        $heroBanners = $section($showHero, fn () => Banner::query()->live('home_hero')->limit(6)->get());
        $sideBanner = $showHero ? rescue(fn () => Banner::query()->live('home_side')->first()) : null;
        $wideBanner = $on('wide_banner') ? rescue(fn () => Banner::query()->live('home_middle')->first()) : null;

        $testimonials = $section($on('reviews'), fn () => Review::query()->published()->where('rating', '>=', 4)
            ->whereRaw('LENGTH(body) >= 20')->latest()->limit(9)->get(['id', 'name', 'avatar_path', 'rating', 'body', 'is_verified', 'source']));

        return compact('order', 'categories', 'topSelling', 'rows', 'more', 'heroBanners', 'sideBanner', 'wideBanner', 'testimonials', 'showHero');
    }
}
