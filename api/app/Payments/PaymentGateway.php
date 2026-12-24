<?php

namespace App\Payments;

use App\Models\Order;

interface PaymentGateway
{
    public function name(): string;

    /** @return array{id: string, url: string} */
    public function createCheckout(Order $order): array;

    public function find(string $paymentId): ProviderPayment;

    /**
     * Pagamentos feitos para um pedido, mesmo que nenhum aviso tenha chegado.
     *
     * @return list<string> identificadores para consultar com find()
     */
    public function paymentsOf(Order $order): array;

    /** Pede a devolução. A resposta é só o aceite: quem confirma é find(). */
    public function refund(string $paymentId, int $amountCents, bool $total, string $idempotencyKey): ProviderRefund;
}
