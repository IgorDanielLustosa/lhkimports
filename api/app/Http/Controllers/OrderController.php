<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Review;
use App\Payments\MercadoPagoCredentials;
use App\Services\Audit;
use App\Services\Checkout;
use App\Services\OrderFlow;
use App\Services\Payments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json($request->user()->orders()->with('items')->latest()->paginate(20));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->find($request, $id)
            ->load('items.variant:id,product_id', 'histories:id,order_id,status,created_at', 'requests')]);
    }

    public function store(Request $request, Checkout $checkout, Payments $payments): JsonResponse
    {
        $data = $request->validate([
            'address_id' => ['required', 'integer'],
            'shipping_id' => ['required', 'integer'],
            'coupon' => ['nullable', 'string', 'max:30'],
            'idempotency_key' => ['required', 'uuid'],
            'total_cents' => ['required', 'integer', 'min:1'],
        ]);

        // Sem provedor pronto, não cria pedido: ele só prenderia o estoque.
        abort_if(config('loja.gateway') === 'mercadopago'
            && ! app(MercadoPagoCredentials::class)->complete(),
            503, 'As compras pela loja ainda não estão abertas.');

        $order = $checkout->place($request->user(), $data['address_id'], $data['shipping_id'], $data['coupon'] ?? null,
            $data['idempotency_key'], $data['total_cents']);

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

    public function confirmDelivery(Request $request, string $id, OrderFlow $flow): JsonResponse
    {
        $flow->advance($this->find($request, $id)->id, 'entregue', $request->user()->id);

        return response()->json(['message' => 'Recebimento confirmado.']);
    }

    /** Pedido de cancelamento (antes do envio), troca ou devolução (depois). A equipe analisa. */
    public function requestChange(Request $request, string $id): JsonResponse
    {
        $order = $this->find($request, $id);
        $allowed = match ($order->status) {
            'pago', 'em_preparacao', 'pronto_para_envio' => ['cancelamento'],
            'enviado', 'entregue' => ['troca', 'devolucao'],
            default => [],
        };
        abort_if($allowed === [], 422, 'Este pedido não aceita solicitações agora.');
        $data = $request->validate([
            'type' => ['required', Rule::in($allowed)],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        abort_if($order->requests()->where('status', 'solicitada')->exists(), 409, 'Já existe uma solicitação em análise.');

        $item = $order->requests()->create($data + ['user_id' => $request->user()->id]);
        Audit::log('solicitacao.criada', $item, ['tipo' => $data['type'], 'motivo' => $data['reason']], result: 'pendente', order: $order);

        return response()->json(['data' => $item], 201);
    }

    /** Só avalia quem recebeu o produto. A avaliação aparece depois de aprovada. */
    public function review(Request $request, int $productId): JsonResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        $received = $request->user()->orders()->where('status', 'entregue')
            ->whereHas('items.variant', fn ($q) => $q->where('product_id', $productId))->exists();
        abort_unless($received, 403, 'Só é possível avaliar produtos que você recebeu.');

        Review::updateOrCreate(
            ['product_id' => $productId, 'user_id' => $request->user()->id],
            ['rating' => $data['rating'], 'comment' => $data['comment'] ?? null, 'status' => 'pendente'],
        );

        return response()->json(['message' => 'Obrigado! Sua avaliação será publicada após a análise.'], 201);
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
