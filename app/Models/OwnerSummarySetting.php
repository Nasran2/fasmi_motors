<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OwnerSummarySetting extends Model
{
    protected $guarded = [];

    protected $hidden = ['pin_hash'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'sections' => 'array', 'scheduler_checked_at' => 'datetime'];
    }

    public static function instance(): self
    {
        return static::findOrFail(1);
    }
}
