<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TechnicianAdvance extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['payment_date' => 'date', 'deduct_month' => 'date', 'cancelled_at' => 'datetime', 'amount' => 'decimal:2', 'net_amount' => 'decimal:2', 'due_recovered_amount' => 'decimal:2', 'funding_allocations' => 'array'];
    }

    public function getNetAmountAttribute($value): string
    {
        return number_format((float) ($value ?? $this->amount), 2, '.', '');
    }

    /** @return BelongsTo<Technician, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
