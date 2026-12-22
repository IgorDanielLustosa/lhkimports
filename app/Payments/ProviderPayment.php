<?php

namespace App\Payments;

/** Pagamento como informado pelo provedor, já consultado pelo servidor. */
readonly class ProviderPayment
{
    public function __construct(
        public string $id,
        /** aprovado, pendente, recusado ou reembolsado */
        public string $status,
        public int $amountCents,
        public string $currency,
        public ?string $orderId,
    ) {}
}
