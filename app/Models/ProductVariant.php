<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// O estoque só muda por App\Services\Inventory.
#[Fillable(['name', 'price_cents', 'active'])]
class ProductVariant extends Model
{
    protected $attributes = ['stock' => 0, 'active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
