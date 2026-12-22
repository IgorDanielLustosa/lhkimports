<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Query\Builder as QueryBuilder;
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

    /** Banners e, se houver, o cupom que a loja decidiu anunciar. */
    public function home(): JsonResponse
    {
        $coupon = Coupon::where('announced', true)->latest('id')->get()->first(fn (Coupon $coupon) => $coupon->problem($coupon->min_items_cents) === null);

        return response()->json(['data' => [
            'banners' => Banner::where('active', true)->latest('id')->limit(5)->get(['id', 'title', 'subtitle', 'link', 'image_path'])->makeHidden('image_path'),
            'coupon' => $coupon?->only('code', 'type', 'value', 'min_items_cents'),
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'busca' => ['nullable', 'string', 'max:80'],
            'categoria' => ['nullable', 'string', 'max:100'],
            // Uma ou mais marcas, separadas por vírgula.
            'marca' => ['nullable', 'string', 'max:500'],
            'nota' => ['nullable', 'integer', 'between:1,5'],
            'ofertas' => ['nullable', 'boolean'],
            'min' => ['nullable', 'integer', 'min:0'],
            'max' => ['nullable', 'integer', 'min:0'],
            'disponivel' => ['nullable', 'boolean'],
            'ordem' => ['nullable', 'in:destaques,recentes,mais-vendidos,menor-preco,maior-preco'],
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
            $query->whereHas('brand', fn ($q) => $q->whereIn('slug', explode(',', $brand)));
        }
        if ($rating = $filters['nota'] ?? null) {
            $query->where(fn ($q) => $q->from('reviews')->selectRaw('avg(rating)')->whereColumn('product_id', 'products.id')
                ->where('status', 'publicada'), '>=', (int) $rating);
        }
        if ($filters['ofertas'] ?? false) {
            $query->whereHas('variants', fn ($q) => $q->where('active', true)
                ->whereRaw(ProductVariant::CURRENT_PRICE_SQL.' < price_cents', [now(), now()]));
        }
        if (isset($filters['min']) || isset($filters['max']) || ($filters['disponivel'] ?? false)) {
            $query->whereHas('variants', fn ($q) => $q->where('active', true)
                ->when($filters['disponivel'] ?? false, fn ($v) => $v->where('stock', '>', 0))
                ->when(isset($filters['min']), fn ($v) => $v->whereRaw(ProductVariant::CURRENT_PRICE_SQL.' >= ?', [now(), now(), (int) $filters['min']]))
                ->when(isset($filters['max']), fn ($v) => $v->whereRaw(ProductVariant::CURRENT_PRICE_SQL.' <= ?', [now(), now(), (int) $filters['max']])));
        }

        match ($filters['ordem'] ?? 'destaques') {
            'destaques' => $query->orderByRaw('stock > 0 desc')->orderByDesc('featured'),
            'mais-vendidos' => $query->orderByDesc($this->unitsSold()),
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

    /** Unidades pagas de cada produto, sem contar reembolsos. */
    private function unitsSold(): QueryBuilder
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_items.product_variant_id')
            ->whereColumn('product_variants.product_id', 'products.id')
            ->whereNotNull('orders.paid_at')->where('orders.status', '!=', 'reembolsado')
            ->selectRaw('coalesce(sum(order_items.quantity), 0)');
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
            // Com uma única opção, o produto pode ir direto da lista para o carrinho.
            'variant_id' => $product->options === 1 ? $product->only_variant : null,
            'reviews' => (int) $product->reviews_count,
            'rating' => $product->rating === null ? null : round((float) $product->rating, 1),
        ];
    }
}
