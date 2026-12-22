<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'states', 'price_cents', 'free_above_cents', 'days', 'active'])]
class ShippingMethod extends Model
{
    protected function casts(): array
    {
        return ['states' => 'array', 'active' => 'boolean'];
    }

    public function serves(string $state): bool
    {
        return $this->active && (! $this->states || in_array($state, $this->states, true));
    }

    public function priceFor(int $itemsCents): int
    {
        return $this->free_above_cents !== null && $itemsCents >= $this->free_above_cents ? 0 : $this->price_cents;
    }
}
