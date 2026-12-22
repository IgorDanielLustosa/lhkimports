<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\SellerOrder;
use App\Services\OrderFlow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $page = $request->user()->store->sellerOrders()->where('status', '!=', 'aguardando_pagamento')
            ->with('items', 'order')->latest('id')->paginate(20);

        // O endereço só aparece enquanto é necessário para o envio.
        return response()->json($page->through(fn (SellerOrder $sellerOrder) => [
            ...$sellerOrder->only('id', 'order_id', 'status', 'items_cents', 'shipping_cents', 'commission_cents', 'carrier', 'tracking_code', 'created_at', 'items'),
            'shipping_address' => in_array($sellerOrder->status, ['pago', 'enviado'], true) ? $sellerOrder->order->shipping_address : null,
        ]));
    }

    public function ship(Request $request, int $id, OrderFlow $flow): JsonResponse
    {
        $sellerOrder = $request->user()->store->sellerOrders()->findOrFail($id);
        $data = $request->validate([
            'carrier' => ['required', 'string', 'max:60'],
            'tracking_code' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-]+$/'],
        ]);
        $flow->ship($sellerOrder, $data['carrier'], $data['tracking_code'], $request->user()->id);

        return response()->json(['message' => 'Envio registrado.']);
    }
}
