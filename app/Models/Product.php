<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'brand', 'description', 'category_id'])]
class Product extends Model
{
    /** Produtos ativos de lojas aprovadas. */
    public function scopeVisible(Builder $query): void
    {
        $query->where('status', 'ativo')
            ->whereHas('store', fn (Builder $store) => $store->where('status', 'aprovada'))
            ->whereHas('variants', fn (Builder $variant) => $variant->where('active', true));
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position')->orderBy('id');
    }
}
