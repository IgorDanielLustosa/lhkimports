<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Checkout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function show(Request $request, Checkout $checkout): JsonResponse
    {
        $data = $request->validate([
            'cupom' => ['nullable', 'string', 'max:30'],
            'endereco' => ['nullable', 'integer'],
            'entrega' => ['nullable', 'integer'],
        ]);
        $int = fn (string $key) => isset($data[$key]) ? (int) $data[$key] : null;

        return response()->json(['data' => $checkout->quote($request->user(), $data['cupom'] ?? null, $int('endereco'), $int('entrega'))]);
    }

    /** Define a quantidade de uma variação; zero remove. */
    public function update(Request $request, Checkout $checkout): JsonResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:0', 'max:99'],
        ]);
        $user = $request->user();

        if ($data['quantity'] === 0) {
            $user->cartItems()->where('product_variant_id', $data['variant_id'])->delete();
        } else {
            ProductVariant::where('active', true)->whereIn('product_id', Product::visible()->select('id'))->findOrFail($data['variant_id']);
            abort_if($user->cartItems()->count() >= 50, 422, 'Limite de 50 produtos no carrinho.');
            $user->cartItems()->updateOrCreate(['product_variant_id' => $data['variant_id']], ['quantity' => $data['quantity']]);
        }

        return response()->json(['data' => $checkout->quote($user)]);
    }
}
