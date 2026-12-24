<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Hidden(['idempotency_key', 'user_id', 'coupon_cpf_hash'])]
class Order extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['shipping_address' => 'encrypted:array', 'expires_at' => 'datetime', 'paid_at' => 'datetime',
            'shipped_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(OrderRequest::class)->latest('id');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderHistory::class)->orderBy('id');
    }
}
