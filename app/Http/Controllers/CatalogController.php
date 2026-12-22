<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        return response()->json([
            'data' => Category::orderBy('name')->get(['id', 'parent_id', 'name', 'slug']),
            'brands' => Brand::orderBy('name')->get(['id', 'name', 'slug']),
        ]);
    }

    public function home(): JsonResponse
    {
        $take = fn (Builder $query) => $query->limit(12)->get()->map(fn (Product $product) => self::summary($product));
        $sold = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_items.product_variant_id')
            ->whereNotNull('orders.paid_at')->where('orders.status', '!=', 'reembolsado')
            ->groupBy('product_variants.product_id')
            ->selectRaw('product_variants.product_id, sum(order_items.quantity) as sold');

        return response()->json(['data' => [
            'banners' => Banner::where('active', true)->latest('id')->limit(5)->get(['id', 'title', 'subtitle', 'link', 'image_path'])->makeHidden('image_path'),
            'featured' => $take(Product::visible()->select('products.*')->forListing()->where('featured', true)->latest('id')),
            'offers' => $take(Product::visible()->select('products.*')->forListing()->whereHas('variants', fn ($q) => $q
                ->where('active', true)->whereRaw(ProductVariant::CURRENT_PRICE_SQL.' < price_cents', [now(), now()]))->latest('id')),
            'best_sellers' => $take(Product::visible()->select('products.*')->forListing()
                ->joinSub($sold, 'sales', 'sales.product_id', '=', 'products.id')->orderByDesc('sales.sold')),
            'newest' => $take(Product::visible()->select('products.*')->forListing()->latest('id')),
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'busca' => ['nullable', 'string', 'max:80'],
            'categoria' => ['nullable', 'string', 'max:100'],
            'marca' => ['nullable', 'string', 'max:100'],
            'min' => ['nullable', 'integer', 'min:0'],
            'max' => ['nullable', 'integer', 'min:0'],
            'disponivel' => ['nullable', 'boolean'],
            'ordem' => ['nullable', 'in:recentes,menor-preco,maior-preco'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $query = Product::visible()->select('products.*')->forListing();

        if ($search = $filters['busca'] ?? null) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('summary', 'like', $like)
                ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', $like))
                ->orWhereHas('variants', fn ($v) => $v->where('sku', $search)));
        }
        if ($slug = $filters['categoria'] ?? null) {
            $category = Category::where('slug', $slug)->firstOrFail();
            $query->whereIn('category_id', Category::where('parent_id', $category->id)->pluck('id')->push($category->id));
        }
        if ($brand = $filters['marca'] ?? null) {
            $query->whereHas('brand', fn ($q) => $q->where('slug', $brand));
        }
        if (isset($filters['min']) || isset($filters['max']) || ($filters['disponivel'] ?? false)) {
            $query->whereHas('variants', fn ($q) => $q->where('active', true)
                ->when($filters['disponivel'] ?? false, fn ($v) => $v->where('stock', '>', 0))
                ->when(isset($filters['min']), fn ($v) => $v->whereRaw(ProductVariant::CURRENT_PRICE_SQL.' >= ?', [now(), now(), (int) $filters['min']]))
                ->when(isset($filters['max']), fn ($v) => $v->whereRaw(ProductVariant::CURRENT_PRICE_SQL.' <= ?', [now(), now(), (int) $filters['max']])));
        }

        match ($filters['ordem'] ?? 'recentes') {
            'menor-preco' => $query->orderBy('price_cents'),
            'maior-preco' => $query->orderByDesc('price_cents'),
            default => null,
        };
        $page = $query->orderByDesc('id')->paginate(24);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Product $product) => self::summary($product)),
            'meta' => ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $product = Product::visible()->where('slug', $slug)->with(['images', 'category:id,name,slug', 'brand:id,name,slug',
            'variants' => fn ($q) => $q->where('active', true)])->firstOrFail();
        $reviews = $product->reviews()->where('status', 'publicada')->with('user:id,name')->latest('id');

        return response()->json(['data' => [
            ...$product->only('id', 'name', 'slug', 'summary', 'description', 'weight_g', 'height_cm', 'width_cm', 'length_cm'),
            'brand' => $product->brand?->only('name', 'slug'),
            'category' => $product->category->only('name', 'slug'),
            'images' => $product->images->pluck('url'),
            'variants' => $product->variants->map(fn (ProductVariant $variant) => [
                ...$variant->only('id', 'name', 'sku', 'stock'),
                'price_cents' => $variant->currentPrice(),
                'regular_cents' => $variant->price_cents,
            ]),
            'rating' => ['average' => round((float) $product->reviews()->where('status', 'publicada')->avg('rating'), 1), 'count' => $reviews->count()],
            // Só o primeiro nome aparece publicamente.
            'reviews' => $reviews->limit(20)->get()->map(fn ($review) => [
                ...$review->only('id', 'rating', 'comment', 'created_at'), 'author' => strtok($review->user->name, ' '),
            ]),
            'related' => Product::visible()->select('products.*')->forListing()->where('category_id', $product->category_id)
                ->whereKeyNot($product->id)->latest('id')->limit(4)->get()->map(fn (Product $item) => self::summary($item)),
        ]]);
    }

    public static function summary(Product $product): array
    {
        return [
            ...$product->only('id', 'name', 'slug', 'summary'),
            'brand' => $product->brand?->name,
            'image' => $product->images->first()?->url,
            'price_cents' => (int) $product->price_cents,
            'regular_cents' => (int) $product->regular_cents,
            'in_stock' => $product->stock > 0,
            'rating' => $product->rating === null ? null : round((float) $product->rating, 1),
        ];
    }
}
