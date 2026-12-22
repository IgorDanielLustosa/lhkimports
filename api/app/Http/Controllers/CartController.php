<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Checkout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(private Checkout $checkout) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->checkout->quote($request->user())]);
    }

    /** Define a quantidade de uma variação; zero remove. */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:0', 'max:99'],
        ]);
        $cart = $request->user()->cartItems();

        if ($data['quantity'] === 0) {
            $cart->where('product_variant_id', $data['variant_id'])->delete();
        } else {
            ProductVariant::where('active', true)->whereIn('product_id', Product::visible()->select('id'))->findOrFail($data['variant_id']);
            abort_if($cart->count() >= 50, 422, 'Limite de 50 produtos no carrinho.');
            $request->user()->cartItems()->updateOrCreate(['product_variant_id' => $data['variant_id']], ['quantity' => $data['quantity']]);
        }

        return $this->show($request);
    }
}
