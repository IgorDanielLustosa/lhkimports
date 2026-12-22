<?php

namespace App\Payments;

/** Estorno como informado pelo provedor. */
readonly class ProviderRefund
{
    public function __construct(
        public string $id,
        /** aprovado, pendente ou recusado */
        public string $status,
        public int $amountCents,
        public string $rawStatus,
    ) {}
}
