<?php

namespace App\Models;

class AuditLog extends AppendOnly
{
    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
