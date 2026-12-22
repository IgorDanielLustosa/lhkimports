<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderHistory;
use App\Notifications\PedidoAtualizado;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderFlow
{
    /** Mudanças feitas pela equipe. Pagamento, cancelamento e reembolso têm regras próprias. */
    private const STEPS = [
        'em_preparacao' => ['pago'],
        'pronto_para_envio' => ['em_preparacao'],
        'enviado' => ['pago', 'em_preparacao', 'pronto_para_envio'],
        'entregue' => ['enviado'],
    ];

    public function __construct(private Inventory $inventory) {}

    public function record(Order $order, string $status, ?int $userId = null): void
    {
        OrderHistory::forceCreate(['order_id' => $order->id, 'status' => $status, 'user_id' => $userId]);
    }

    /** Cancela um pedido ainda não pago e devolve o estoque. Retorna false se ele já mudou de situação. */
    public function cancelUnpaid(string $orderId, ?int $userId = null): bool
    {
        return DB::transaction(function () use ($orderId, $userId) {
            $order = Order::lockForUpdate()->findOrFail($orderId);
            if ($order->status !== 'aguardando_pagamento') {
                return false;
            }
            if ($order->coupon_id !== null) {
                Coupon::whereKey($order->coupon_id)->where('uses', '>', 0)->decrement('uses');
            }
            $this->close($order, 'cancelado', $userId);

            return true;
        }, attempts: 3);
    }

    /** Confirma o pagamento. Deve ser chamado com o pedido bloqueado. */
    public function markPaid(Order $order): void
    {
        $order->forceFill(['status' => 'pago', 'paid_at' => now()])->save();
        $this->record($order, 'pago');
        $this->notify($order, 'Pagamento confirmado', 'Recebemos seu pagamento e vamos preparar o envio.');
    }

    /** Registra a devolução do valor. Deve ser chamado com o pedido bloqueado. */
    public function markRefunded(Order $order, ?int $userId = null): void
    {
        $this->close($order, 'reembolsado', $userId);
        $this->notify($order, 'Pedido reembolsado', 'O valor do seu pedido foi devolvido pelo meio de pagamento usado na compra.');
    }

    public function advance(string $orderId, string $to, int $userId, ?string $carrier = null, ?string $trackingCode = null): Order
    {
        return DB::transaction(function () use ($orderId, $to, $userId, $carrier, $trackingCode) {
            $order = Order::lockForUpdate()->findOrFail($orderId);

            if (! in_array($order->status, self::STEPS[$to] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'O pedido não permite essa mudança agora.']);
            }

            $order->forceFill(['status' => $to] + match ($to) {
                'enviado' => ['carrier' => $carrier, 'tracking_code' => $trackingCode, 'shipped_at' => now()],
                'entregue' => ['delivered_at' => now()],
                default => [],
            })->save();
            $this->record($order, $to, $userId);

            if ($to === 'enviado') {
                $this->notify($order, 'Pedido enviado', "Código de rastreio: {$trackingCode} ({$carrier}).");
            }

            return $order;
        }, attempts: 3);
    }

    private function close(Order $order, string $status, ?int $userId): void
    {
        // O que já foi enviado só volta ao estoque quando a equipe receber e lançar a entrada.
        if ($order->shipped_at === null) {
            foreach ($order->items()->orderBy('product_variant_id')->get() as $item) {
                $this->inventory->move($item->product_variant_id, $item->quantity, $status, $order->id, $userId);
            }
        }
        $order->forceFill(['status' => $status])->save();
        $this->record($order, $status, $userId);
    }

    private function notify(Order $order, string $subject, string $text): void
    {
        $order->user->notify((new PedidoAtualizado($order->id, $subject, $text))->afterCommit());
    }
}
