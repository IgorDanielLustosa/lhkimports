<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Registros que podem ser criados, mas nunca alterados ou excluídos pela aplicação. */
abstract class AppendOnly extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Este registro não pode ser alterado.'));
        static::deleting(fn () => throw new LogicException('Este registro não pode ser excluído.'));
    }
}
