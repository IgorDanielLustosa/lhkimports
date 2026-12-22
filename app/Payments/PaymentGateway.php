<?php

namespace App\Payments;

use App\Models\Order;

interface PaymentGateway
{
    public function name(): string;

    /** @return array{id: string, url: string} */
    public function createCheckout(Order $order): array;

    public function find(string $paymentId): ProviderPayment;

    public function refund(string $paymentId, string $idempotencyKey): void;
}
