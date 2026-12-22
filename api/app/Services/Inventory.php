<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Inventory
{
    /** Única porta de entrada para mudar o estoque: bloqueia a linha, impede negativo e registra. */
    public function move(int $variantId, int $quantity, string $reason, ?string $reference = null, ?int $userId = null): void
    {
        DB::transaction(function () use ($variantId, $quantity, $reason, $reference, $userId) {
            $variant = ProductVariant::lockForUpdate()->findOrFail($variantId);
            $after = $variant->stock + $quantity;

            if ($after < 0) {
                throw ValidationException::withMessages(['estoque' => 'Estoque insuficiente.']);
            }

            $variant->forceFill(['stock' => $after])->save();

            InventoryMovement::forceCreate([
                'product_variant_id' => $variant->id,
                'quantity' => $quantity,
                'stock_after' => $after,
                'reason' => $reason,
                'reference' => $reference,
                'user_id' => $userId,
            ]);
            Audit::log('estoque.'.$reason, $variant, ['quantidade' => $quantity, 'pedido' => $reference], userId: $userId,
                before: ['estoque' => $after - $quantity], after: ['estoque' => $after]);
        });
    }
}
