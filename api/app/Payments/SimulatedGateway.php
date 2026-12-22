<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\Payment;

/** Somente para desenvolvimento e testes. O AppServiceProvider impede o uso em produção. */
class SimulatedGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'simulado';
    }

    public function createCheckout(Order $order): array
    {
        return ['id' => 'sim-'.$order->id, 'url' => config('app.frontend_url').'/conta/pedidos/'.$order->id];
    }

    public function find(string $paymentId): ProviderPayment
    {
        $payment = Payment::where('checkout_id', $paymentId)->firstOrFail();

        return new ProviderPayment($paymentId, 'aprovado', $payment->amount_cents, 'BRL', $payment->order_id);
    }

    public function refund(string $paymentId, string $idempotencyKey): void {}
}
