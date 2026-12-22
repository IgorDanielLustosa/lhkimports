<?php

namespace App\Models;

use App\Enums\Role;
use App\Notifications\RedefinirSenha;
use App\Services\EmailCode;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes', 'mfa_last_step', 'cpf'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['role' => 'cliente'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'mfa_confirmed_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'cpf' => 'encrypted',
            'password' => 'hashed',
            'role' => Role::class,
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
        ];
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->role->permissions(), true);
    }

    public function isStaff(): bool
    {
        return $this->role->permissions() !== [];
    }

    public function hasMfa(): bool
    {
        return $this->mfa_confirmed_at !== null;
    }

    /** Saudação dos e-mails, com o primeiro nome. */
    public function greeting(): string
    {
        $first = mb_substr(explode(' ', $this->plainName())[0], 0, 30);

        return $first === '' ? 'Olá!' : "Olá, {$first}!";
    }

    /** Só letras: o nome é livre no cadastro e não pode levar links nem formatação para dentro de um e-mail. */
    public function plainName(): string
    {
        return trim(preg_replace("/[^\\p{L}\\p{M}'’\\- ]+|\\s+/u", ' ', $this->name) ?? '', " '’-");
    }

    public function sendEmailVerificationNotification(): void
    {
        app(EmailCode::class)->send($this);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new RedefinirSenha($token));
    }

    public function profileChanges(): HasMany
    {
        return $this->hasMany(ProfileChangeRequest::class);
    }

    public function latestProfileChange(): HasOne
    {
        return $this->hasOne(ProfileChangeRequest::class)->latestOfMany();
    }

    public function teamMember(): HasOne
    {
        return $this->hasOne(TeamMember::class);
    }

    public function latestAddress(): HasOne
    {
        return $this->hasOne(Address::class)->latestOfMany();
    }

    public function favorites(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'favorites');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
