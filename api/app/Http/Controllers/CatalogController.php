<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        return response()->json(['data' => Category::orderBy('name')->get(['id', 'parent_id', 'name', 'slug'])]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'busca' => ['nullable', 'string', 'max:80'],
            'categoria' => ['nullable', 'string', 'max:100'],
            'loja' => ['nullable', 'string', 'max:100'],
            'ordem' => ['nullable', 'in:recentes,menor-preco,maior-preco'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $query = Product::visible()
            ->with('images', 'store:id,name,slug', 'category:id,name,slug')
            ->withMin(['variants as price_cents' => fn ($q) => $q->where('active', true)], 'price_cents')
            ->withSum(['variants as stock' => fn ($q) => $q->where('active', true)], 'stock');

        if ($search = $filters['busca'] ?? null) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('brand', 'like', $like));
        }
        if ($slug = $filters['categoria'] ?? null) {
            $category = Category::where('slug', $slug)->firstOrFail();
            $query->whereIn('category_id', Category::where('parent_id', $category->id)->pluck('id')->push($category->id));
        }
        if ($store = $filters['loja'] ?? null) {
            $query->whereHas('store', fn ($q) => $q->where('slug', $store));
        }

        match ($filters['ordem'] ?? 'recentes') {
            'menor-preco' => $query->orderBy('price_cents'),
            'maior-preco' => $query->orderByDesc('price_cents'),
            default => null,
        };

        $page = $query->orderByDesc('id')->paginate(24);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Product $product) => $this->summary($product)),
            'meta' => ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $product = Product::visible()->where('slug', $slug)
            ->with(['images', 'category:id,name,slug', 'store:id,name,slug,description,shipping_cents,shipping_days',
                'variants' => fn ($q) => $q->where('active', true)->orderBy('id')])
            ->firstOrFail();

        return response()->json(['data' => [
            'name' => $product->name,
            'slug' => $product->slug,
            'brand' => $product->brand,
            'description' => $product->description,
            'images' => $product->images->pluck('url'),
            'category' => $product->category->only('name', 'slug'),
            'store' => $product->store->only('name', 'slug', 'description', 'shipping_cents', 'shipping_days'),
            'variants' => $product->variants->map->only('id', 'name', 'price_cents', 'stock'),
        ]]);
    }

    private function summary(Product $product): array
    {
        return [
            'name' => $product->name,
            'slug' => $product->slug,
            'brand' => $product->brand,
            'image' => $product->images->first()?->url,
            'price_cents' => (int) $product->price_cents,
            'in_stock' => $product->stock > 0,
            'store' => $product->store->only('name', 'slug'),
            'category' => $product->category->only('name', 'slug'),
        ];
    }
}
