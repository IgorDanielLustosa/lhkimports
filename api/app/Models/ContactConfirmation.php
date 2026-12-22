<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/** Situações: enviando, enviado, confirmado, falha, vencido, bloqueado e substituido. */
#[Fillable(['user_id', 'channel', 'provider', 'phone_hash', 'phone_end', 'code_hash', 'status', 'attempts', 'expires_at', 'confirmed_at'])]
#[Hidden(['phone_hash', 'code_hash'])]
class ContactConfirmation extends Model
{
    protected function casts(): array
    {
        return ['attempts' => 'integer', 'expires_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }
}
