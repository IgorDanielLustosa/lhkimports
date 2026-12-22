<?php

namespace App\Models;

class AuditSeal extends AppendOnly
{
    protected $primaryKey = 'seq';

    public $incrementing = false;
}
