<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\TechnicianBikeDeduction;
use App\Models\TechnicianSalarySheet;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StaffRepairDueService
{
    /** All unpaid staff POS and repair bills, including later scheduled recovery. */
    public function items(int $staffId, CarbonInterface|string $month): array
    {
        $month = Carbon::parse($month)->startOfMonth();
        $plans = TechnicianBikeDeduction::with(['invoice', 'jobCard', 'bike'])->where('technician_id', $staffId)
            ->where('status', 'Active')->orderBy('next_deduction_month')->orderBy('id')->get();
        $items = [];
        foreach ($this->invoices($staffId)->with(['jobCard.intake.bike', 'jobCard.quickBike', 'bike'])->orderBy('id')->get() as $invoice) {
            $plan = $plans->first(fn ($plan) => (int) $plan->invoice_id === $invoice->id);
            $remaining = round((float) $invoice->due_amount, 2);
            $scheduled = $plan && $plan->next_deduction_month && $plan->next_deduction_month->lte($month);
            $planBalance = $plan ? min($remaining, max(0, round((float) $plan->total_amount - (float) $plan->deducted_amount, 2))) : 0;
            $amount = $scheduled ? ($plan->deduction_type === 'Full deduction' ? $planBalance : min($planBalance, (float) $plan->installment_amount)) : 0;
            $items[] = [
                'id' => $plan->id ?? 'invoice_'.$invoice->id, 'kind' => 'bike_installment', 'source' => 'own_bike_repair',
                'invoice_id' => $invoice->id, 'reference_no' => $plan->number ?? $invoice->number,
                'name' => $invoice->staff_customer_id ? 'Staff POS bill' : 'Staff bike repair bill', 'date' => $invoice->bill_date?->toDateString(), 'reason' => $plan?->note,
                'invoice_type' => $invoice->invoice_type,
                'amount' => round($amount, 2), 'status' => 'pending',
                'job_number' => $invoice->jobCard?->number,
                'bike_number' => $invoice->bike->number ?? $plan->bike->number ?? $invoice->jobCard->bike->number ?? null,
                'invoice_number' => $invoice->number, 'repair_total' => (float) $invoice->total,
                'remaining_balance' => $remaining, 'invoice_balance' => $remaining,
                'next_deduction_month' => $plan?->next_deduction_month?->toDateString(),
            ];
        }
        // Keep older debts without an invoice available under their existing reference.
        foreach ($plans->whereNull('invoice_id') as $plan) {
            $remaining = max(0, round((float) $plan->total_amount - (float) $plan->deducted_amount, 2));
            if ($remaining <= 0) {
                continue;
            }
            $scheduled = $plan->next_deduction_month && $plan->next_deduction_month->lte($month);
            $items[] = [
                'id' => $plan->id, 'kind' => 'bike_installment', 'source' => 'own_bike_repair',
                'reference_no' => $plan->number, 'name' => 'Own bike repair instalment',
                'date' => $plan->next_deduction_month?->toDateString(), 'reason' => $plan->note,
                'amount' => $scheduled ? ($plan->deduction_type === 'Full deduction' ? $remaining : min($remaining, (float) $plan->installment_amount)) : 0,
                'status' => 'pending', 'job_number' => $plan->jobCard?->number, 'bike_number' => $plan->bike?->number,
                'invoice_number' => null, 'repair_total' => (float) $plan->total_amount,
                'remaining_balance' => $remaining, 'invoice_balance' => $remaining,
                'next_deduction_month' => $plan->next_deduction_month?->toDateString(),
            ];
        }

        return $items;
    }

    /** @return Builder<Invoice> */
    private function invoices(int $staffId): Builder
    {
        return Invoice::where('status', '!=', 'Cancelled')->where('invoice_type', '!=', 'Quotation')->where('due_amount', '>', 0)
            ->where(fn ($query) => $query->whereDoesntHave('jobCard')->orWhereHas('jobCard', fn ($job) => $job->where('status', '!=', 'Cancelled')))
            ->where(function ($query) use ($staffId) {
                $query->where('staff_customer_id', $staffId)
                    ->orWhereIn('id', TechnicianBikeDeduction::where('technician_id', $staffId)->whereNotNull('invoice_id')->select('invoice_id'))
                    ->orWhereHas('jobCard', function ($job) use ($staffId) {
                        $job->where(fn ($owner) => $owner->where('is_staff_bike', true)->where('staff_bike_owner_id', $staffId))
                            ->orWhere(fn ($owner) => $owner->where('is_staff_bike', false)->where(function ($bike) use ($staffId) {
                                $bike->whereHas('intake.bike', fn ($q) => $q->where('is_technician_bike', true)->where('technician_id', $staffId))
                                    ->orWhereHas('quickBike', fn ($q) => $q->where('is_technician_bike', true)->where('technician_id', $staffId));
                            }));
                    });
            });
    }

    /** Create a recovery plan only when a positive chosen amount is finalized. */
    public function planForRecovery(TechnicianSalarySheet $sheet, array $item, ?int $userId): TechnicianBikeDeduction
    {
        $plan = is_numeric($item['id']) ? TechnicianBikeDeduction::lockForUpdate()->find($item['id']) : null;
        if ($plan && ($plan->status !== 'Active' || (int) $plan->technician_id !== (int) $sheet->technician_id)) {
            throw ValidationException::withMessages(['month' => 'The repair recovery plan changed. Refresh the draft.']);
        }
        if ($plan && ! $plan->invoice_id) {
            return $plan;
        }
        $invoiceId = $plan->invoice_id ?? ($item['invoice_id'] ?? null);
        if (! $invoiceId || (! $plan && $item['id'] !== 'invoice_'.$invoiceId)) {
            throw ValidationException::withMessages(['month' => 'The repair bill changed. Refresh the draft.']);
        }
        $invoice = $this->invoices($sheet->technician_id)->whereKey($invoiceId)->lockForUpdate()->first();
        if (! $invoice || (float) $item['amount'] > round((float) $invoice->due_amount, 2)) {
            throw ValidationException::withMessages(['month' => 'The staff repair bill balance changed. Refresh the draft.']);
        }
        if ($plan) {
            // An explicit salary selection may exceed an older partial recovery plan,
            // but can never exceed the actual unpaid bill.
            if ((float) $item['amount'] > (float) $plan->total_amount - (float) $plan->deducted_amount) {
                $plan->update(['total_amount' => round((float) $plan->deducted_amount + (float) $item['amount'], 2)]);
            }

            return $plan;
        }
        if (TechnicianBikeDeduction::where('invoice_id', $invoiceId)->where('status', 'Active')->exists()) {
            throw ValidationException::withMessages(['month' => 'This bill now has a salary recovery plan. Refresh the draft.']);
        }
        $month = Carbon::parse(data_get($sheet->calculation_snapshot, 'salary_cycle.salary_month', $sheet->period_end))->startOfMonth();

        return TechnicianBikeDeduction::create([
            'number' => 'TBD-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
            'technician_id' => $sheet->technician_id, 'invoice_id' => $invoice->id, 'job_card_id' => $invoice->job_card_id,
            'bike_id' => $invoice->bike_id ?? $invoice->jobCard?->bike?->id,
            'total_amount' => $invoice->due_amount, 'deducted_amount' => 0, 'deduction_type' => 'Partial deduction',
            'installment_amount' => $item['amount'], 'installments' => (int) ceil((float) $invoice->due_amount / (float) $item['amount']),
            'start_month' => $month, 'next_deduction_month' => $month,
            'note' => 'Selected from unpaid bills on salary '.$sheet->number, 'created_by' => $userId,
        ]);
    }
}
