<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'summary', 'description', 'category_id', 'brand_id', 'featured', 'status', 'weight_g', 'height_cm', 'width_cm', 'length_cm'])]
class Product extends Model
{
    protected function casts(): array
    {
        return ['featured' => 'boolean', 'options' => 'integer', 'only_variant' => 'integer'];
    }

    public function scopeVisible(Builder $query): void
    {
        $query->where('status', 'ativo')->whereHas('variants', fn (Builder $variant) => $variant->where('active', true));
    }

    /** Acrescenta menor preço vigente, preço normal dessa faixa, estoque e nota. */
    public function scopeForListing(Builder $query): void
    {
        $variants = fn () => ProductVariant::whereColumn('product_id', 'products.id')->where('active', true);

        $query->with('images', 'category:id,name,slug', 'brand:id,name,slug')->addSelect([
            'price_cents' => $variants()->selectRaw('min('.ProductVariant::CURRENT_PRICE_SQL.')', [now(), now()]),
            'regular_cents' => $variants()->selectRaw('min(price_cents)'),
            'options' => $variants()->selectRaw('count(*)'),
            'only_variant' => $variants()->selectRaw('min(id)'),
            'stock' => $variants()->selectRaw('sum(stock)'),
        ])->withAvg(['reviews as rating' => fn ($reviews) => $reviews->where('status', 'publicada')], 'rating')
            ->withCount(['reviews' => fn ($reviews) => $reviews->where('status', 'publicada')]);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position')->orderBy('id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }
}
