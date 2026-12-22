<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['recipient', 'phone', 'zip', 'street', 'number', 'complement', 'district', 'city', 'state'])]
class Address extends Model {}
