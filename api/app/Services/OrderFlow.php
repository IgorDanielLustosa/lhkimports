<?php

namespace App\Services;

use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderHistory;
use App\Models\SellerOrder;
use App\Notifications\PedidoAtualizado;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderFlow
{
    public function __construct(private Inventory $inventory) {}

    public function record(Order $order, string $status, ?SellerOrder $sellerOrder = null, ?int $userId = null): void
    {
        OrderHistory::forceCreate([
            'order_id' => $order->id,
            'seller_order_id' => $sellerOrder?->id,
            'status' => $status,
            'user_id' => $userId,
        ]);
    }

    /** Cancela um pedido ainda não pago e devolve o estoque. Retorna false se ele já mudou de situação. */
    public function cancelUnpaid(string $orderId, ?int $userId = null): bool
    {
        return DB::transaction(function () use ($orderId, $userId) {
            $order = Order::lockForUpdate()->findOrFail($orderId);

            if ($order->status !== 'aguardando_pagamento') {
                return false;
            }

            $this->close($order, 'cancelado', $userId);

            return true;
        }, attempts: 3);
    }

    /** Confirma o pagamento. Deve ser chamado com o pedido bloqueado. */
    public function markPaid(Order $order): void
    {
        $order->forceFill(['status' => 'pago', 'paid_at' => now()])->save();
        $order->sellerOrders()->update(['status' => 'pago']);

        foreach ($order->sellerOrders()->get() as $sellerOrder) {
            $this->entry($sellerOrder, 'venda', $sellerOrder->items_cents + $sellerOrder->shipping_cents);
            $this->entry($sellerOrder, 'comissao', -$sellerOrder->commission_cents);
        }

        $this->record($order, 'pago');
        $order->user->notify((new PedidoAtualizado($order->id, 'Pagamento confirmado', 'Recebemos seu pagamento. As lojas já podem preparar o envio.'))->afterCommit());
    }

    /** Registra a devolução do valor. Deve ser chamado com o pedido bloqueado. */
    public function markRefunded(Order $order, ?int $userId = null): void
    {
        foreach ($order->sellerOrders()->get() as $sellerOrder) {
            $net = $sellerOrder->items_cents + $sellerOrder->shipping_cents - $sellerOrder->commission_cents;
            $this->entry($sellerOrder, 'estorno', -$net);
        }

        $this->close($order, 'reembolsado', $userId);
        $order->user->notify((new PedidoAtualizado($order->id, 'Pedido reembolsado', 'O valor do seu pedido foi devolvido pelo meio de pagamento usado na compra.'))->afterCommit());
    }

    public function ship(SellerOrder $sellerOrder, string $carrier, string $trackingCode, int $userId): void
    {
        $this->transition($sellerOrder, 'pago', 'enviado', $userId, [
            'carrier' => $carrier, 'tracking_code' => $trackingCode, 'shipped_at' => now(),
        ]);
        $sellerOrder->order->user->notify(new PedidoAtualizado($sellerOrder->order_id, 'Pedido enviado', "Código de rastreio: {$trackingCode} ({$carrier})."));
    }

    public function deliver(SellerOrder $sellerOrder, int $userId): void
    {
        $this->transition($sellerOrder, 'enviado', 'entregue', $userId, ['delivered_at' => now()]);
    }

    private function transition(SellerOrder $sellerOrder, string $from, string $to, int $userId, array $data): void
    {
        DB::transaction(function () use ($sellerOrder, $from, $to, $userId, $data) {
            // Mesma ordem de bloqueio do pagamento e do reembolso: primeiro o pedido.
            $order = Order::lockForUpdate()->findOrFail($sellerOrder->order_id);
            $locked = SellerOrder::lockForUpdate()->findOrFail($sellerOrder->id);

            if ($locked->status !== $from) {
                throw ValidationException::withMessages(['status' => 'O pedido não permite essa mudança agora.']);
            }

            $locked->forceFill($data + ['status' => $to])->save();
            $this->record($order, $to, $locked, $userId);
        });
    }

    private function close(Order $order, string $status, ?int $userId): void
    {
        foreach ($order->sellerOrders()->with('items')->get() as $sellerOrder) {
            // O que já foi enviado só volta ao estoque quando o vendedor receber e lançar.
            if ($sellerOrder->shipped_at === null) {
                foreach ($sellerOrder->items->sortBy('product_variant_id') as $item) {
                    $this->inventory->move($item->product_variant_id, $item->quantity, $status, $order->id, $userId);
                }
            }
            $sellerOrder->forceFill(['status' => $status])->save();
        }

        $order->forceFill(['status' => $status])->save();
        $this->record($order, $status, userId: $userId);
    }

    private function entry(SellerOrder $sellerOrder, string $type, int $amount): void
    {
        LedgerEntry::forceCreate([
            'store_id' => $sellerOrder->store_id,
            'seller_order_id' => $sellerOrder->id,
            'type' => $type,
            'amount_cents' => $amount,
        ]);
    }
}
