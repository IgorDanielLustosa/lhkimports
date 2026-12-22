<?php

namespace App\Models;

use App\Enums\ProfileChangeStatus;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Só o serviço ProfileChanges escreve aqui. */
#[Hidden(['token_hash', 'open_key'])]
class ProfileChangeRequest extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'from_role' => Role::class,
            'to_role' => Role::class,
            'status' => ProfileChangeStatus::class,
            'expires_at' => 'datetime',
            'invite_sent_at' => 'datetime',
            'invite_failed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'mfa_verified_at' => 'datetime',
            'activated_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->open_key !== null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
