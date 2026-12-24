<?php

namespace App\Models;

use App\Support\Cpf;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'type', 'value', 'min_items_cents', 'max_uses', 'starts_at', 'ends_at', 'active', 'announced'])]
class Coupon extends Model
{
    public const TYPES = ['percentual', 'valor', 'frete'];

    public const NEEDS_CPF = 'Informe seu CPF para usar o cupom.';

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

    /**
     * Cada cliente e cada CPF usam cada cupom uma única vez. Pedido cancelado devolve o uso.
     * Ao criar o pedido, $lock enxerga o que outra compra acabou de gravar.
     */
    public function problemFor(User $user, int $itemsCents, bool $lock = false): ?string
    {
        if ($problem = $this->problem($itemsCents)) {
            return $problem;
        }
        $used = fn (string $column, int|string $value) => Order::where($column, $value)->where('coupon_id', $this->id)
            ->where('status', '!=', 'cancelado')->when($lock, fn ($query) => $query->lockForUpdate())->value('id') !== null;

        return match (true) {
            $user->isStaff() => 'Cupom é só para contas de cliente.',
            $used('user_id', $user->id) => 'Você já usou este cupom.',
            $user->cpf === null => self::NEEDS_CPF,
            $used('coupon_cpf_hash', Cpf::digest($user->cpf)) => 'Este CPF já usou este cupom.',
            default => null,
        };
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
