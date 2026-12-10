<?php

namespace App\Services;

use App\Models\AccountTransaction;
use App\Models\AuditLog;
use App\Models\Technician;
use App\Models\TechnicianAdvance;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffAdvanceAccountService
{
    public function post(TechnicianAdvance $advance): void
    {
        $amount = $advance->account_debit_amount;
        if ($amount <= 0) {
            return;
        }
        $funding = app(OutgoingFundingService::class);
        $plan = $advance->funding_allocations ?? $funding->plan([], $amount, $funding->defaultSource((int) $advance->account_id, $advance->payment_method));
        $funding->post($plan, $amount, "Staff advance {$advance->number}", $advance, $advance->payment_method, $advance->payment_date, 'salary_advance', $advance->note);
    }

    public function reverse(TechnicianAdvance $advance, string $reason): void
    {
        $entries = AccountTransaction::where('reference_type', $advance->getMorphClass())
            ->where('reference_id', $advance->id)->where('status', 'active')
            ->where('transaction_type', '!=', 'reversal')->orderBy('account_id')->orderBy('id')->get();
        foreach ($entries as $entry) {
            app(AccountService::class)->reverseTransaction($entry, $reason);
        }
    }

    /** Explicit one-time correction: only unreviewed advances paid on the rule's start date. */
    public function correctStartDate(TechnicianAdvance $advance): bool
    {
        return DB::transaction(function () use ($advance) {
            Technician::whereKey($advance->technician_id)->lockForUpdate()->firstOrFail();
            $advance = TechnicianAdvance::lockForUpdate()->findOrFail($advance->id);
            if ($advance->payment_date->toDateString() !== TechnicianAdvance::ACCOUNT_DEBIT_RULE_START
                || $advance->account_debit_mode !== null || $advance->status !== 'Pending Deduction'
                || $advance->salary_sheet_id !== null || (float) $advance->due_recovered_amount <= 0) {
                return false;
            }
            $funding = app(OutgoingFundingService::class);
            $plan = $advance->funding_allocations;
            if (count($plan ?? []) > 1) {
                throw ValidationException::withMessages(['funding' => 'This advance has split funding. Choose its account allocations in Edit Advance instead.']);
            }
            $source = $plan[0]['source'] ?? $funding->defaultSource((int) $advance->account_id, $advance->payment_method);
            $entries = AccountTransaction::where('reference_type', $advance->getMorphClass())->where('reference_id', $advance->id)
                ->where('status', 'active')->where('transaction_type', '!=', 'reversal')->lockForUpdate()->get();
            if (round((float) $entries->sum('debit') - (float) $entries->sum('credit'), 2) !== round((float) $advance->net_amount, 2)) {
                throw ValidationException::withMessages(['advance' => 'The existing ledger does not match this advance. Review it before correcting the account deduction.']);
            }
            $before = $advance->getAttributes();
            $this->reverse($advance, '10 December advance account deduction changed to full advance');
            $advance->update(['account_debit_mode' => 'full', 'funding_allocations' => $funding->plan([], (float) $advance->amount, $source)]);
            $this->post($advance);
            AuditLog::create(['user_id' => auth()->id(), 'event' => 'Staff Advance Account Deduction Corrected',
                'auditable_type' => $advance->getMorphClass(), 'auditable_id' => $advance->id,
                'old_values' => $before, 'new_values' => $advance->getAttributes()]);

            return true;
        });
    }
}
