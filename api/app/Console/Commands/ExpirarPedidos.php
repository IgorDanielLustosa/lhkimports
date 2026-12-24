<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\Audit;
use App\Services\OrderFlow;
use App\Services\Payments;
use Illuminate\Console\Command;
use Throwable;

class ExpirarPedidos extends Command
{
    protected $signature = 'pedidos:expirar';

    protected $description = 'Cancela pedidos não pagos no prazo e devolve o estoque';

    /** Sem resposta do provedor, espera até isto depois do prazo antes de cancelar assim mesmo. */
    private const GRACE_MINUTES = 60;

    public function handle(OrderFlow $flow): int
    {
        $ids = Order::where('status', 'aguardando_pagamento')->where('expires_at', '<', now())->orderBy('expires_at')->limit(50)->pluck('id');
        $count = $ids->filter(fn ($id) => $this->unpaid($id) && Audit::automatic('rotina', fn () => $flow->cancelUnpaid($id)))->count();
        $this->info("Pedidos cancelados: {$count}");

        return self::SUCCESS;
    }

    /** O aviso de pagamento pode ter se perdido: pergunta ao provedor antes de cancelar. */
    private function unpaid(string $id): bool
    {
        $order = Order::with('payment')->findOrFail($id);
        try {
            app(Payments::class)->recover($order);
        } catch (Throwable $error) {
            report($error);

            return $order->expires_at->lt(now()->subMinutes(self::GRACE_MINUTES));
        }

        return $order->refresh()->status === 'aguardando_pagamento';
    }
}
