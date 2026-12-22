<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'shipping_cents', 'shipping_days'])]
#[Hidden(['document', 'document_hash'])]
class Store extends Model
{
    protected function casts(): array
    {
        return ['document' => 'encrypted'];
    }

    public static function hashDocument(string $document): string
    {
        return hash_hmac('sha256', $document, config('app.key'));
    }

    public function isApproved(): bool
    {
        return $this->status === 'aprovada';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function sellerOrders(): HasMany
    {
        return $this->hasMany(SellerOrder::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }
}
