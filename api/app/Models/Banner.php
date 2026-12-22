<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

#[Fillable(['title', 'subtitle', 'link', 'active'])]
class Banner extends Model
{
    protected $appends = ['image'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function getImageAttribute(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }
}
