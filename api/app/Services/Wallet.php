<?php

namespace App\Services;

use App\Models\LedgerEntry;
use App\Models\Payout;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Wallet
{
    /** Dias após a entrega para o valor ficar disponível (prazo de arrependimento). */
    public const HOLD_DAYS = 7;

    /** @return array{available_cents: int, pending_cents: int} */
    public function balance(Store $store): array
    {
        $total = (int) $store->ledgerEntries()->sum('amount_cents');
        $available = (int) $store->ledgerEntries()
            ->leftJoin('seller_orders', 'seller_orders.id', '=', 'ledger_entries.seller_order_id')
            ->where(fn ($query) => $query
                ->whereNotNull('ledger_entries.payout_id')
                ->orWhere('seller_orders.delivered_at', '<=', now()->subDays(self::HOLD_DAYS)))
            ->sum('ledger_entries.amount_cents');

        return ['available_cents' => $available, 'pending_cents' => $total - $available];
    }

    public function request(Store $store, int $amount): Payout
    {
        return DB::transaction(function () use ($store, $amount) {
            Store::lockForUpdate()->findOrFail($store->id);

            if ($amount > $this->balance($store)['available_cents']) {
                throw ValidationException::withMessages(['amount_cents' => 'Valor maior que o saldo disponível.']);
            }

            $payout = Payout::forceCreate(['store_id' => $store->id, 'amount_cents' => $amount, 'status' => 'solicitado']);
            $this->entry($payout, 'repasse', -$amount);

            return $payout;
        });
    }

    public function settle(Payout $payout, bool $paid, ?string $reference, int $userId): Payout
    {
        return DB::transaction(function () use ($payout, $paid, $reference, $userId) {
            Store::lockForUpdate()->findOrFail($payout->store_id);
            $payout = Payout::lockForUpdate()->findOrFail($payout->id);

            if ($payout->status !== 'solicitado') {
                throw ValidationException::withMessages(['status' => 'Este repasse já foi processado.']);
            }

            $payout->forceFill([
                'status' => $paid ? 'pago' : 'recusado',
                'reference' => $reference,
                'processed_by' => $userId,
                'processed_at' => now(),
            ])->save();

            if (! $paid) {
                $this->entry($payout, 'repasse_devolvido', $payout->amount_cents);
            }

            return $payout;
        });
    }

    private function entry(Payout $payout, string $type, int $amount): void
    {
        LedgerEntry::forceCreate([
            'store_id' => $payout->store_id,
            'payout_id' => $payout->id,
            'type' => $type,
            'amount_cents' => $amount,
        ]);
    }
}
