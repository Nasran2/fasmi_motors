<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property array<string, mixed> $snapshot
 */
class OwnerDailySummary extends Model
{
    protected $guarded = [];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['summary_date' => 'date', 'snapshot' => 'array', 'sent_at' => 'datetime'];
    }
}
