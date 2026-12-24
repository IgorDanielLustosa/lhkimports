<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'type', 'value', 'min_items_cents', 'max_uses', 'starts_at', 'ends_at', 'active', 'announced'])]
class Coupon extends Model
{
    public const TYPES = ['percentual', 'valor', 'frete'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'announced' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** Motivo da recusa, ou null se o cupom vale. */
    public function problem(int $itemsCents): ?string
    {
        return match (true) {
            ! $this->active, $this->starts_at?->isFuture(), $this->ends_at?->isPast() => 'Este cupom não está valendo.',
            $this->max_uses !== null && $this->uses >= $this->max_uses => 'Este cupom já atingiu o limite de usos.',
            $itemsCents < $this->min_items_cents => 'O valor dos produtos é menor que o mínimo deste cupom.',
            default => null,
        };
    }

    /** Cada cliente usa cada cupom uma única vez. Pedido cancelado devolve o uso. */
    public function problemFor(User $user, int $itemsCents): ?string
    {
        return $this->problem($itemsCents)
            ?? ($user->orders()->where('coupon_id', $this->id)->where('status', '!=', 'cancelado')->exists() ? 'Você já usou este cupom.' : null);
    }

    public function discount(int $itemsCents, int $shippingCents): int
    {
        return match ($this->type) {
            'percentual' => intdiv($itemsCents * $this->value, 100),
            'valor' => min($this->value, $itemsCents),
            'frete' => $shippingCents,
        };
    }
}
