<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Audit;
use App\Services\Images;
use App\Services\Inventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    private const FIELDS = ['name', 'brand', 'description', 'category_id'];

    private const RULES = [
        'name' => ['required', 'string', 'min:3', 'max:160'],
        'brand' => ['nullable', 'string', 'max:80'],
        'description' => ['required', 'string', 'min:10', 'max:10000'],
        'category_id' => ['required', 'integer', 'exists:categories,id'],
        'status' => ['required', 'in:rascunho,ativo'],
        'variants' => ['required', 'array', 'min:1', 'max:30'],
        'variants.*.id' => ['nullable', 'integer', 'distinct'],
        'variants.*.name' => ['required', 'string', 'max:80'],
        'variants.*.price_cents' => ['required', 'integer', 'min:100', 'max:100000000'],
        'variants.*.active' => ['boolean'],
        'variants.*.stock' => ['nullable', 'integer', 'min:0', 'max:100000'],
    ];

    public function index(Request $request): JsonResponse
    {
        return response()->json($request->user()->store->products()->with('variants', 'images', 'category:id,name')->latest('id')->paginate(20));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->find($request, $id)->load('variants', 'images')]);
    }

    public function store(Request $request, Inventory $inventory): JsonResponse
    {
        $data = $request->validate(self::RULES);

        $product = DB::transaction(function () use ($request, $data, $inventory) {
            $product = $request->user()->store->products()->make(Arr::only($data, self::FIELDS));
            $product->forceFill([
                'slug' => Str::limit(Str::slug($data['name']), 170, '').'-'.Str::lower(Str::random(6)),
                'status' => $data['status'],
            ])->save();

            foreach ($data['variants'] as $input) {
                $variant = $product->variants()->create(collect($input)->only('name', 'price_cents', 'active')->all());
                if (($input['stock'] ?? 0) > 0) {
                    $inventory->move($variant->id, $input['stock'], 'entrada', userId: $request->user()->id);
                }
            }

            return $product;
        });
        Audit::log('produto.criado', $product);

        return response()->json(['data' => $product->load('variants', 'images')], 201);
    }

    /** O estoque de variações existentes só muda pela rota de estoque. */
    public function update(Request $request, int $id, Inventory $inventory): JsonResponse
    {
        $product = $this->find($request, $id);
        abort_if($product->status === 'bloqueado', 403, 'Produto bloqueado pela moderação.');
        $data = $request->validate(self::RULES);

        DB::transaction(function () use ($request, $product, $data, $inventory) {
            $product->fill(Arr::only($data, self::FIELDS))->forceFill(['status' => $data['status']])->save();

            foreach ($data['variants'] as $input) {
                $fields = collect($input)->only('name', 'price_cents', 'active')->all();
                if (! empty($input['id'])) {
                    $variant = $product->variants()->findOrFail($input['id']);
                    $before = $variant->price_cents;
                    $variant->update($fields);
                    if ($before !== $variant->price_cents) {
                        Audit::log('produto.preco', $product, ['variacao' => $variant->id, 'de' => $before, 'para' => $variant->price_cents]);
                    }
                } else {
                    $variant = $product->variants()->create($fields);
                    if (($input['stock'] ?? 0) > 0) {
                        $inventory->move($variant->id, $input['stock'], 'entrada', userId: $request->user()->id);
                    }
                }
            }
        });

        return response()->json(['data' => $product->load('variants', 'images')]);
    }

    public function moveStock(Request $request, int $id, int $variantId, Inventory $inventory): JsonResponse
    {
        $variant = $this->find($request, $id)->variants()->findOrFail($variantId);
        $data = $request->validate(['quantity' => ['required', 'integer', 'not_in:0', 'between:-100000,100000']]);
        $inventory->move($variant->id, $data['quantity'], $data['quantity'] > 0 ? 'entrada' : 'ajuste', userId: $request->user()->id);

        return response()->json(['data' => $variant->refresh()]);
    }

    public function storeImage(Request $request, int $id, Images $images): JsonResponse
    {
        $product = $this->find($request, $id);
        $request->validate(['image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=200,min_height=200,max_width=5000,max_height=5000']]);
        abort_if($product->images()->count() >= 8, 422, 'Limite de 8 fotos por produto.');

        $image = $product->images()->create([
            'path' => $images->store($request->file('image')),
            'position' => $product->images()->count(),
        ]);

        return response()->json(['data' => $image], 201);
    }

    public function destroyImage(Request $request, int $id, int $imageId): JsonResponse
    {
        $image = $this->find($request, $id)->images()->findOrFail($imageId);
        $image->delete();
        Storage::disk('public')->delete($image->path);

        return response()->json(['message' => 'Foto removida.']);
    }

    /** Produto de outra loja responde 404. */
    private function find(Request $request, int $id): Product
    {
        return $request->user()->store->products()->findOrFail($id);
    }
}
