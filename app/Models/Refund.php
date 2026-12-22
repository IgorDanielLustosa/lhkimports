<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Só o serviço Refunds escreve aqui. */
class Refund extends Model
{
    use HasUlids;

    /** Ainda podem virar dinheiro devolvido, por isso reservam saldo. */
    public const OPEN = ['solicitado', 'em_processamento', 'aguardando_confirmacao', 'falha'];

    public const STATUSES = [...self::OPEN, 'confirmado', 'recusado'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['processed_at' => 'datetime', 'checked_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
