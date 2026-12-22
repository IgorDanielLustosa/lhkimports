<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Checkout;
use App\Services\OrderFlow;
use App\Services\Payments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json($request->user()->orders()->with('sellerOrders.items', 'sellerOrders.store:id,name')->latest()->paginate(20));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->find($request, $id)
            ->load('sellerOrders.items', 'sellerOrders.store:id,name', 'histories:id,order_id,seller_order_id,status,created_at')]);
    }

    public function store(Request $request, Checkout $checkout, Payments $payments): JsonResponse
    {
        $data = $request->validate([
            'address_id' => ['required', 'integer'],
            'idempotency_key' => ['required', 'uuid'],
            'total_cents' => ['required', 'integer', 'min:1'],
        ]);

        // Sem provedor pronto, não cria pedido: ele só prenderia o estoque.
        abort_if(config('marketplace.gateway') === 'mercadopago'
            && (blank(config('marketplace.mercadopago.token')) || blank(config('marketplace.mercadopago.webhook_secret'))),
            503, 'As compras pela loja ainda não estão abertas.');

        $order = $checkout->place($request->user(), $data['address_id'], $data['idempotency_key'], $data['total_cents']);

        return response()->json(['data' => ['id' => $order->id, 'payment_url' => $this->paymentUrl($order, $payments)]], 201);
    }

    public function pay(Request $request, string $id, Payments $payments): JsonResponse
    {
        $order = $this->find($request, $id);
        abort_unless($order->status === 'aguardando_pagamento' && $order->expires_at->isFuture(), 422, 'Este pedido não pode mais ser pago.');

        $url = $this->paymentUrl($order, $payments);
        abort_if($url === null, 503, 'Pagamento indisponível no momento. Tente novamente em instantes.');

        return response()->json(['data' => ['payment_url' => $url]]);
    }

    public function cancel(Request $request, string $id, OrderFlow $flow): JsonResponse
    {
        $order = $this->find($request, $id);
        abort_unless($flow->cancelUnpaid($order->id, $request->user()->id), 422, 'Este pedido não pode mais ser cancelado aqui.');

        return response()->json(['message' => 'Pedido cancelado.']);
    }

    public function confirmDelivery(Request $request, string $id, int $sellerOrderId, OrderFlow $flow): JsonResponse
    {
        $flow->deliver($this->find($request, $id)->sellerOrders()->findOrFail($sellerOrderId), $request->user()->id);

        return response()->json(['message' => 'Recebimento confirmado.']);
    }

    /** Pedido de outra pessoa responde 404, como se não existisse. */
    private function find(Request $request, string $id): Order
    {
        return $request->user()->orders()->findOrFail($id);
    }

    /** O pedido continua válido se o provedor falhar; o cliente pode tentar pagar de novo. */
    private function paymentUrl(Order $order, Payments $payments): ?string
    {
        return rescue(fn () => $payments->start($order)->checkout_url);
    }
}
