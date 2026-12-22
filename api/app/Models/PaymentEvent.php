<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['provider', 'event_id', 'provider_payment_id'])]
class PaymentEvent extends Model
{
    protected function casts(): array
    {
        return ['processed_at' => 'datetime'];
    }
}
