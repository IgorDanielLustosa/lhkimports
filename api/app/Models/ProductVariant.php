<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// O estoque só muda por App\Services\Inventory. O custo só aparece para quem tem permissão.
#[Fillable(['name', 'sku', 'barcode', 'price_cents', 'promo_price_cents', 'promo_starts_at', 'promo_ends_at', 'cost_cents', 'min_stock', 'active'])]
#[Hidden(['cost_cents'])]
class ProductVariant extends Model
{
    /** Mesma regra de currentPrice(), para ordenar no banco. Recebe a data atual duas vezes. */
    public const CURRENT_PRICE_SQL = 'case when promo_price_cents is not null and (promo_starts_at is null or promo_starts_at <= ?)'
        .' and (promo_ends_at is null or promo_ends_at > ?) then promo_price_cents else price_cents end';

    protected $attributes = ['stock' => 0, 'active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'promo_starts_at' => 'datetime', 'promo_ends_at' => 'datetime'];
    }

    public function currentPrice(): int
    {
        $onSale = $this->promo_price_cents !== null
            && ($this->promo_starts_at === null || $this->promo_starts_at->isPast())
            && ($this->promo_ends_at === null || $this->promo_ends_at->isFuture());

        return $onSale ? $this->promo_price_cents : $this->price_cents;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
