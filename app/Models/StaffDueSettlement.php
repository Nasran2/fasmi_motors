<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffDueSettlement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['allocations' => 'array', 'payment_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }
}
