<?php

namespace App\Payments;

use App\Models\Order;

interface PaymentGateway
{
    public function name(): string;

    /** @return array{id: string, url: string} */
    public function createCheckout(Order $order): array;

    public function find(string $paymentId): ProviderPayment;

    /** Pede a devolução. A resposta é só o aceite: quem confirma é find(). */
    public function refund(string $paymentId, int $amountCents, bool $total, string $idempotencyKey): ProviderRefund;
}
