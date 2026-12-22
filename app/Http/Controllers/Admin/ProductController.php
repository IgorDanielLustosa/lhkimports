<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Audit;
use App\Services\Images;
use App\Services\Inventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    private const VARIANT_FIELDS = ['name', 'sku', 'barcode', 'price_cents', 'promo_price_cents', 'promo_starts_at', 'promo_ends_at', 'min_stock', 'active'];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['busca' => ['nullable', 'string', 'max:80']]);
        $like = '%'.addcslashes($data['busca'] ?? '', '%_\\').'%';
        $page = Product::with('variants', 'images', 'category:id,name')
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', $like)))
            ->latest('id')->paginate(20);

        return response()->json($page);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->respond($request, Product::findOrFail($id));
    }

    public function store(Request $request, Inventory $inventory): JsonResponse
    {
        $data = $this->validated($request);
        $product = DB::transaction(function () use ($request, $data, $inventory) {
            $product = new Product(Arr::except($data, 'variants'));
            $product->forceFill(['slug' => Str::limit(Str::slug($data['name']), 170, '').'-'.Str::lower(Str::random(6))])->save();
            Audit::log('produto.criado', $product, after: Audit::diff(new Product($product->only($product->getFillable())))[1]);
            $this->saveVariants($request, $product, $data['variants'], $inventory);

            return $product;
        });

        return $this->respond($request, $product->refresh(), 201);
    }

    /** O estoque de variações existentes só muda pela rota de estoque. */
    public function update(Request $request, int $id, Inventory $inventory): JsonResponse
    {
        $product = Product::findOrFail($id);
        $data = $this->validated($request, $product);

        DB::transaction(function () use ($request, $product, $data, $inventory) {
            $product->fill(Arr::except($data, 'variants'));
            [$before, $after] = Audit::diff($product);
            if ($after) {
                Audit::log(($after['status'] ?? null) === 'arquivado' ? 'produto.arquivado' : 'produto.alterado', $product, before: $before, after: $after);
            }
            $product->save();
            $this->saveVariants($request, $product, $data['variants'], $inventory);
        });

        return $this->respond($request, $product->refresh());
    }

    public function moveStock(Request $request, int $variantId, Inventory $inventory): JsonResponse
    {
        $variant = ProductVariant::findOrFail($variantId);
        $data = $request->validate(['quantity' => ['required', 'integer', 'not_in:0', 'between:-100000,100000']]);
        $inventory->move($variant->id, $data['quantity'], $data['quantity'] > 0 ? 'entrada' : 'ajuste', userId: $request->user()->id);

        return response()->json(['data' => $variant->refresh()]);
    }

    public function movements(): JsonResponse
    {
        return response()->json(InventoryMovement::query()
            ->join('product_variants', 'product_variants.id', '=', 'inventory_movements.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->select('inventory_movements.*', 'products.name as product', 'product_variants.name as variant')
            ->latest('inventory_movements.id')->paginate(30));
    }

    public function storeImage(Request $request, int $id, Images $images): JsonResponse
    {
        $product = Product::findOrFail($id);
        $request->validate(['image' => Images::RULES]);
        abort_if($product->images()->count() >= 8, 422, 'Limite de 8 fotos por produto.');
        $image = $product->images()->create(['path' => $images->store($request->file('image')), 'position' => $product->images()->count()]);
        Audit::log('produto.foto_adicionada', $product, ['foto' => $image->id]);

        return response()->json(['data' => $image], 201);
    }

    public function destroyImage(int $id, int $imageId): JsonResponse
    {
        $product = Product::findOrFail($id);
        $image = $product->images()->findOrFail($imageId);
        $image->delete();
        Audit::log('produto.foto_removida', $product, ['foto' => $image->id]);
        Storage::disk('public')->delete($image->path);

        return response()->json(['message' => 'Foto removida.']);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        return $this->storeGroup($request, new Category, ['parent_id' => ['nullable', 'integer', 'exists:categories,id']]);
    }

    public function storeBrand(Request $request): JsonResponse
    {
        return $this->storeGroup($request, new Brand);
    }

    public function destroyCategory(int $id): JsonResponse
    {
        abort_if(Product::where('category_id', $id)->exists() || Category::where('parent_id', $id)->exists(), 422, 'Esta categoria está em uso.');
        $category = Category::findOrFail($id);
        $category->delete();
        Audit::log('categoria.excluida', $category);

        return response()->json(['message' => 'Categoria excluída.']);
    }

    private function storeGroup(Request $request, Category|Brand $model, array $rules = []): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']] + $rules);
        $slug = Str::slug($data['name']);
        if ($slug === '' || $model->newQuery()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['name' => 'Este nome já existe ou não é válido.']);
        }
        $model->fill($data)->forceFill(['slug' => $slug])->save();
        Audit::log(Str::lower(class_basename($model)).'.criada', $model);

        return response()->json(['data' => $model], 201);
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $ids = $product?->variants()->pluck('id')->all() ?? [];
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:160'],
            'summary' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'min:10', 'max:10000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'status' => ['required', 'in:rascunho,ativo,arquivado'],
            'featured' => ['boolean'],
            'weight_g' => ['nullable', 'integer', 'between:1,1000000'],
            'height_cm' => ['nullable', 'integer', 'between:1,1000'],
            'width_cm' => ['nullable', 'integer', 'between:1,1000'],
            'length_cm' => ['nullable', 'integer', 'between:1,1000'],
            'variants' => ['required', 'array', 'min:1', 'max:30'],
            'variants.*.id' => ['nullable', 'integer', 'distinct', Rule::in($ids)],
            'variants.*.name' => ['required', 'string', 'max:80'],
            'variants.*.sku' => ['nullable', 'string', 'max:60', 'distinct:ignore_case'],
            'variants.*.barcode' => ['nullable', 'regex:/^\d{8,14}$/'],
            'variants.*.price_cents' => ['required', 'integer', 'min:100', 'max:100000000'],
            'variants.*.promo_price_cents' => ['nullable', 'integer', 'min:100', 'lt:variants.*.price_cents'],
            'variants.*.promo_starts_at' => ['nullable', 'date'],
            'variants.*.promo_ends_at' => ['nullable', 'date'],
            'variants.*.cost_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'variants.*.min_stock' => ['nullable', 'integer', 'between:0,100000'],
            'variants.*.active' => ['boolean'],
            'variants.*.stock' => ['nullable', 'integer', 'between:0,100000'],
        ]);

        foreach ($data['variants'] as $i => $variant) {
            if (filled($variant['sku'] ?? null) && ProductVariant::where('sku', $variant['sku'])->whereKeyNot($variant['id'] ?? 0)->exists()) {
                throw ValidationException::withMessages(["variants.{$i}.sku" => "O SKU {$variant['sku']} já está em uso."]);
            }
        }

        return $data;
    }

    private function saveVariants(Request $request, Product $product, array $variants, Inventory $inventory): void
    {
        $fields = $request->user()->hasPermission('custos.ver') ? [...self::VARIANT_FIELDS, 'cost_cents'] : self::VARIANT_FIELDS;

        foreach ($variants as $input) {
            $values = ['min_stock' => $input['min_stock'] ?? 0] + Arr::only($input, $fields);
            if (! empty($input['id'])) {
                $variant = $product->variants()->findOrFail($input['id'])->fill($values);
                $prices = array_intersect_key($variant->getDirty(), array_flip(['price_cents', 'promo_price_cents']));
                if ($prices) {
                    Audit::log('produto.preco', $product, ['opcao' => $variant->name, 'variacao' => $variant->id], before: Arr::only($variant->getRawOriginal(), array_keys($prices)), after: $prices);
                }
                [$before, $after] = Audit::diff($variant, ['price_cents', 'promo_price_cents']);
                if ($after) {
                    Audit::log('produto.variacao', $product, ['opcao' => $variant->name, 'variacao' => $variant->id], before: $before, after: $after);
                }
                $variant->save();
            } else {
                $variant = $product->variants()->create($values);
                Audit::log('produto.variacao_criada', $product, ['variacao' => $variant->id], after: Arr::except($values, 'cost_cents'));
                if (($input['stock'] ?? 0) > 0) {
                    $inventory->move($variant->id, $input['stock'], 'entrada', userId: $request->user()->id);
                }
            }
        }
    }

    private function respond(Request $request, Product $product, int $status = 200): JsonResponse
    {
        $product->load('variants', 'images');
        if ($request->user()->hasPermission('custos.ver')) {
            $product->variants->each->makeVisible('cost_cents');
        }

        return response()->json(['data' => $product], $status);
    }
}
