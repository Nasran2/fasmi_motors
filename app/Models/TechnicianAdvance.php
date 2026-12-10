<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $payment_date
 * @property array<int, array{source: string, amount: string}>|null $funding_allocations
 * @property-read float $account_debit_amount
 */
class TechnicianAdvance extends Model
{
    public const ACCOUNT_DEBIT_RULE_START = '2026-12-10';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payment_date' => 'date', 'deduct_month' => 'date', 'cancelled_at' => 'datetime', 'amount' => 'decimal:2', 'net_amount' => 'decimal:2', 'due_recovered_amount' => 'decimal:2', 'funding_allocations' => 'array'];
    }

    public function getNetAmountAttribute($value): string
    {
        return number_format((float) ($value ?? $this->amount), 2, '.', '');
    }

    public function getAccountDebitAmountAttribute(): float
    {
        return round((float) ($this->account_debit_mode === 'full' ? $this->amount : $this->net_amount), 2);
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
