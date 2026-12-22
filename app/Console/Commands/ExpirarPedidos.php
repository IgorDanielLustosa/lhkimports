<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\Audit;
use App\Services\OrderFlow;
use Illuminate\Console\Command;

class ExpirarPedidos extends Command
{
    protected $signature = 'pedidos:expirar';

    protected $description = 'Cancela pedidos não pagos no prazo e devolve o estoque';

    public function handle(OrderFlow $flow): int
    {
        $ids = Order::where('status', 'aguardando_pagamento')->where('expires_at', '<', now())->limit(200)->pluck('id');
        $count = $ids->filter(fn ($id) => Audit::automatic('rotina', fn () => $flow->cancelUnpaid($id)))->count();
        $this->info("Pedidos cancelados: {$count}");

        return self::SUCCESS;
    }
}
