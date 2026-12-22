<?php

namespace App\Payments;

/** Pagamento como informado pelo provedor, já consultado pelo servidor. */
readonly class ProviderPayment
{
    public function __construct(
        public string $id,
        /** aprovado, pendente, em_processamento, recusado, cancelado, expirado ou reembolsado */
        public string $status,
        public int $amountCents,
        public string $currency,
        public ?string $orderId,
        /** pix, credito, debito, boleto ou outros */
        public ?string $method = null,
        public ?string $rawStatus = null,
        public ?string $detail = null,
        /** @var list<ProviderRefund> */
        public array $refunds = [],
    ) {}
}
