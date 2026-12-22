<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'provider', 'status', 'amount_cents'])]
class Payment extends Model
{
    protected $attributes = ['currency' => 'BRL'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
