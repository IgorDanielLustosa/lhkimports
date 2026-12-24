<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;

/** Somente para desenvolvimento e testes. O AppServiceProvider impede o uso em produção. */
class SimulatedGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'simulado';
    }

    public function createCheckout(Order $order): array
    {
        return ['id' => 'sim-'.$order->id, 'url' => config('app.frontend_url').'/pedido/'.$order->id];
    }

    public function find(string $paymentId): ProviderPayment
    {
        $payment = Payment::where('checkout_id', $paymentId)->firstOrFail();

        // O estorno aceito aparece como concluído na consulta seguinte.
        $refunds = Refund::where('payment_id', $payment->id)->whereNotNull('provider_refund_id')->get()
            ->map(fn (Refund $refund) => new ProviderRefund($refund->provider_refund_id, 'aprovado', $refund->amount_cents, 'approved'))->all();

        return new ProviderPayment($paymentId, 'aprovado', $payment->amount_cents, 'BRL', $payment->order_id,
            method: 'pix', rawStatus: 'approved', refunds: $refunds);
    }

    public function paymentsOf(Order $order): array
    {
        return [];
    }

    public function refund(string $paymentId, int $amountCents, bool $total, string $idempotencyKey): ProviderRefund
    {
        return new ProviderRefund('sim-'.$idempotencyKey, 'pendente', $amountCents, 'in_process');
    }
}
