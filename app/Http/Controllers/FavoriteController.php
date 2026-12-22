<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $products = Product::visible()->select('products.*')->forListing()
            ->whereIn('products.id', $request->user()->favorites()->select('products.id'))->latest('id')->limit(100)->get();

        return response()->json(['data' => $products->map(fn (Product $product) => CatalogController::summary($product))]);
    }

    public function store(Request $request, int $id): JsonResponse
    {
        abort_if($request->user()->favorites()->count() >= 100, 422, 'Limite de 100 favoritos.');
        $request->user()->favorites()->syncWithoutDetaching([Product::visible()->findOrFail($id)->id]);

        return response()->json(['message' => 'Produto salvo.']);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $request->user()->favorites()->detach($id);

        return response()->json(['message' => 'Produto removido.']);
    }
}
