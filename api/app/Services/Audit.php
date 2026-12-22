<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Audit
{
    /** Nunca inclua senhas, tokens, documentos ou endereços em $details. */
    public static function log(string $action, ?Model $subject = null, array $details = [], ?int $userId = null): void
    {
        AuditLog::forceCreate([
            'user_id' => $userId ?? Auth::id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'details' => $details ?: null,
            'ip' => request()->ip(),
        ]);
    }
}
