<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Vínculo com a equipe: um por pessoa, reativado quando ela volta. */
class TeamMember extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['role' => Role::class, 'active' => 'boolean', 'joined_at' => 'datetime', 'rejoined_at' => 'datetime', 'left_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function sync(User $user): void
    {
        $member = self::where('user_id', $user->id)->lockForUpdate()->first();

        if (! $user->isStaff()) {
            if ($member?->active) {
                $member->forceFill(['active' => false, 'left_at' => now()])->save();
            }

            return;
        }

        $returning = $member !== null && ! $member->active;
        ($member ?? (new self)->forceFill(['user_id' => $user->id, 'joined_at' => now()]))->forceFill([
            'role' => $user->role, 'active' => true, 'left_at' => null, ...($returning ? ['rejoined_at' => now()] : []),
        ])->save();
    }
}
