<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/** Configuração feita pelo painel. O valor é criptografado com a APP_KEY. */
#[Fillable(['name', 'value'])]
#[Hidden(['value'])]
class Setting extends Model
{
    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['value' => 'encrypted:array'];
    }
}
