<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StaffDueSettlement;
use App\Models\Technician;
use App\Models\TechnicianAdvance;
use App\Models\TechnicianBikeDeduction;
use App\Models\TechnicianDeduction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StaffDueService
{
    public const TYPES = ['staff_due' => 'Other due', 'staff_old_balance' => 'Old balance', 'staff_loan' => 'Loan'];

    public function summary(int $staffId, ?string $date = null, ?TechnicianAdvance $editing = null): array
    {
        $balances = app(SalaryBalanceService::class)->profileBalances($staffId);
        $rows = $balances['confirmed']->map(fn ($debt) => [
            'key' => 'debt_'.$debt->id, 'kind' => 'debt', 'id' => $debt->id,
            'label' => $debt->deduction_name, 'reference' => $debt->reference_no,
            'type' => self::TYPES[$debt->source_type] ?? 'Salary balance',
            'date' => $debt->deduction_date->toDateString(), 'original' => (float) $debt->amount,
            'recovered' => (float) $debt->recovered_amount,
            'remaining' => round((float) $debt->amount - (float) $debt->recovered_amount, 2),
            'note' => $debt->reason, 'recoverable' => true,
            'url' => $debt->source_type === 'salary_shortfall' ? route('technicians.salaries.show', $debt->source_id) : null,
        ])->values()->all();
        foreach (app(StaffRepairDueService::class)->items($staffId, $date ?? today()->toDateString()) as $repair) {
            $invoice = ! empty($repair['invoice_id']);
            $repairInvoice = $invoice ? Invoice::find($repair['invoice_id']) : null;
            if ($repairInvoice?->invoice_type === 'Quotation') {
                continue;
            }
            $rows[] = [
                'key' => ($invoice ? 'invoice_' : 'repair_').($repair['invoice_id'] ?? $repair['id']),
                'kind' => $invoice ? 'invoice' : 'repair', 'id' => $repair['invoice_id'] ?? $repair['id'],
                'label' => ($repair['invoice_type'] ?? null) === 'Parts Sale' ? 'Staff POS bill' : 'Bike repair · '.($repair['bike_number'] ?: 'Staff bike'),
                'reference' => $repair['invoice_number'] ?? $repair['reference_no'],
                'type' => ($repair['invoice_type'] ?? null) === 'Parts Sale' ? 'POS purchase' : 'Bike repair', 'date' => $repair['date'], 'original' => $repair['repair_total'],
                'recovered' => round($repair['repair_total'] - $repair['remaining_balance'], 2),
                'remaining' => $repair['remaining_balance'], 'note' => $repair['job_number'] ?? null, 'recoverable' => true,
                'url' => $repairInvoice?->job_card_id ? route('technicians.bike-repairs.show', $repairInvoice->job_card_id) : ($repairInvoice ? route('sales.invoices.show', $repairInvoice) : null),
            ];
        }
        // An edit restores only this advance's previous deductions in the preview.
        // No balances are mutated by this read-only request.
        if ($editing && $editing->technician_id === $staffId && $editing->status === 'Pending Deduction' && ! $editing->salary_sheet_id) {
            foreach ($this->advanceSettlement($editing)?->allocations ?? [] as $allocation) {
                $index = array_search($allocation['key'], array_column($rows, 'key'), true);
                if ($index === false) {
                    $model = $this->model($allocation);
                    if (! $model || ($allocation['kind'] === 'invoice' && $model->status === 'Cancelled')) {
                        continue;
                    }
                    $row = $allocation;
                    unset($row['amount'], $row['after'], $row['payment_id']);
                    $row['remaining'] = $this->remaining($allocation['kind'], $model);
                    $rows[] = $row;
                    $index = array_key_last($rows);
                }
                $rows[$index]['remaining'] = round($rows[$index]['remaining'] + $allocation['amount'], 2);
                $rows[$index]['recovered'] = round($rows[$index]['original'] - $rows[$index]['remaining'], 2);
            }
        }
        foreach ($balances['drafts'] as $draft) {
            $rows[] = ['key' => 'draft_'.$draft->id, 'kind' => 'draft', 'id' => $draft->id,
                'label' => $draft->number.' · Draft salary debt', 'reference' => $draft->number,
                'type' => 'Draft preview', 'date' => $draft->period_end->copy()->addDay()->toDateString(),
                'original' => $draft->salary_shortfall, 'recovered' => 0, 'remaining' => $draft->salary_shortfall,
                'recoverable' => false, 'note' => 'Finalize the paysheet before recovering this preview.',
                'url' => route('technicians.salaries.show', $draft)];
        }
        $rows = collect($rows)->filter(fn ($row) => $row['remaining'] > 0 && (! $date || $row['date'] <= $date))
            ->sortBy(fn ($row) => $row['date'].$row['key'])->values();

        return ['items' => $rows->all(), 'total' => round((float) $rows->sum('remaining'), 2),
            'recoverable_total' => round((float) $rows->where('recoverable', true)->sum('remaining'), 2)];
    }

    public function advanceSettlement(TechnicianAdvance $advance): ?StaffDueSettlement
    {
        return StaffDueSettlement::where('technician_advance_id', $advance->id)->where('status', 'Active')->first();
    }

    public function choices(?TechnicianAdvance $advance): array
    {
        return $advance ? collect($this->advanceSettlement($advance)?->allocations ?? [])->pluck('amount', 'key')->all() : [];
    }

    public function settle(int $staffId, array $choices, string $date, ?TechnicianAdvance $advance = null, ?int $accountId = null, string $method = 'Cash', ?string $note = null): ?StaffDueSettlement
    {
        return DB::transaction(function () use ($staffId, $choices, $date, $advance, $accountId, $method, $note) {
            Technician::whereKey($staffId)->lockForUpdate()->firstOrFail();
            $items = collect($this->summary($staffId, $date)['items'])->keyBy('key');
            if (array_diff(array_keys($choices), $items->keys()->all())) {
                throw ValidationException::withMessages(['due_allocations' => 'A due changed or belongs to another staff member. Refresh the balances.']);
            }
            $total = round(array_sum(array_map(fn ($amount) => (int) round((float) $amount * 100), $choices)) / 100, 2);
            if ($total <= 0) {
                return null;
            }
            if ($advance && $total > (float) $advance->amount) {
                throw ValidationException::withMessages(['due_allocations' => 'Deductions cannot exceed the advance amount.']);
            }
            $settlement = StaffDueSettlement::create(['number' => 'SDR-'.now()->format('ymd').'-'.Str::upper(Str::random(8)),
                'technician_id' => $staffId, 'technician_advance_id' => $advance?->id,
                'mode' => $advance ? 'Advance deduction' : 'Payment received', 'payment_date' => $date,
                'amount' => $total, 'account_id' => $advance ? null : $accountId,
                'payment_method' => $advance ? 'Advance Deduction' : $method, 'note' => $note,
                'allocations' => [], 'created_by' => auth()->id()]);
            $allocations = [];
            foreach ($choices as $key => $value) {
                $amount = round((float) $value, 2);
                if ($amount <= 0) {
                    continue;
                }
                $item = $items[$key];
                $model = $this->model($item, true);
                $remaining = $model ? $this->remaining($item['kind'], $model) : 0;
                if (! $item['recoverable'] || $amount > $remaining || $remaining <= 0) {
                    throw ValidationException::withMessages(['due_allocations' => 'A chosen amount exceeds the live due. Refresh and check each balance.']);
                }
                $item['remaining'] = $remaining;
                $item['amount'] = $amount;
                $item['after'] = round($remaining - $amount, 2);
                if ($item['kind'] === 'debt') {
                    $model->update(['recovered_amount' => round($model->recovered_amount + $amount, 2),
                        'status' => $item['after'] <= 0 ? 'deducted' : 'pending', 'updated_by' => auth()->id()]);
                } elseif ($item['kind'] === 'repair') {
                    $model->update(['deducted_amount' => round($model->deducted_amount + $amount, 2), 'status' => $item['after'] <= 0 ? 'Completed' : 'Active']);
                } else {
                    if ($model->status === 'Cancelled' || $model->invoice_type === 'Quotation') {
                        throw ValidationException::withMessages(['due_allocations' => 'This repair bill is no longer payable.']);
                    }
                    $model->update(['paid_amount' => round($model->paid_amount + $amount, 2), 'due_amount' => $item['after']]);
                    app(SettlementService::class)->saveStatus($model);
                    $payment = $model->payments()->create(['number' => 'STAFF-'.Str::upper(Str::random(12)), 'amount' => $amount,
                        'received_amount' => $advance ? 0 : $amount, 'balance_after' => $item['after'],
                        'method' => $advance ? 'Advance Deduction' : 'Staff Due Payment', 'reference' => $settlement->number,
                        'note' => $note ?: $settlement->mode, 'account_id' => $advance ? null : $accountId,
                        'paid_at' => Carbon::parse($date)->setTimeFrom(now()), 'status' => 'Completed', 'created_by' => auth()->id()]);
                    $item['payment_id'] = $payment->id;
                }
                $allocations[] = $item;
            }
            $settlement->update(['allocations' => $allocations]);
            if (! $advance) {
                $account = Account::findOrFail($accountId);
                app(AccountService::class)->recordTransaction($account->type, 'income', $total, 'Staff dues received · '.$settlement->number,
                    $settlement, $method, $note, accountId: $accountId, transactionDate: $date, category: 'staff_due_repayment');
            }

            return $settlement;
        }, 3);
    }

    public function reverse(StaffDueSettlement $settlement): void
    {
        DB::transaction(function () use ($settlement) {
            Technician::whereKey($settlement->technician_id)->lockForUpdate()->firstOrFail();
            $settlement = StaffDueSettlement::whereKey($settlement->id)->lockForUpdate()->firstOrFail();
            if ($settlement->status !== 'Active') {
                return;
            }
            foreach ($settlement->allocations as $item) {
                $model = $this->model($item, true);
                if ($item['kind'] === 'debt') {
                    if (! $model || $model->recovered_amount < $item['amount']) {
                        throw ValidationException::withMessages(['advance' => 'The recovered due changed. Review its source before reversing.']);
                    }
                    $model->update(['recovered_amount' => round($model->recovered_amount - $item['amount'], 2),
                        'status' => 'pending', 'salary_payment_id' => null, 'updated_by' => auth()->id()]);
                } elseif ($item['kind'] === 'repair') {
                    $model->update(['deducted_amount' => max(0, round($model->deducted_amount - $item['amount'], 2)), 'status' => 'Active']);
                } else {
                    $payment = Payment::whereKey($item['payment_id'])->lockForUpdate()->firstOrFail();
                    if (! $model || $model->status === 'Cancelled' || $payment->status !== 'Completed' || $model->paid_amount < $item['amount'] || $payment->refunded_amount > 0) {
                        throw ValidationException::withMessages(['advance' => 'The repair payment changed. Resolve the bill or refund before reversing this recovery.']);
                    }
                    $model->update(['paid_amount' => round($model->paid_amount - $item['amount'], 2), 'due_amount' => round($model->due_amount + $item['amount'], 2)]);
                    app(SettlementService::class)->saveStatus($model);
                    $payment->update(['status' => 'Cancelled', 'cancel_reason' => 'Staff due recovery reversed', 'cancelled_at' => now(), 'cancelled_by' => auth()->id()]);
                }
            }
            foreach (AccountTransaction::where('reference_type', $settlement->getMorphClass())->where('reference_id', $settlement->id)
                ->where('status', 'active')->where('transaction_type', '!=', 'reversal')->get() as $entry) {
                app(AccountService::class)->reverseTransaction($entry, 'Staff due recovery reversed');
            }
            $settlement->update(['status' => 'Cancelled']);
        }, 3);
    }

    private function model(array $item, bool $lock = false)
    {
        $query = match ($item['kind']) {
            'debt' => TechnicianDeduction::query(),
            'invoice' => Invoice::query(),
            'repair' => TechnicianBikeDeduction::query(),
            default => null,
        };

        return $query ? ($lock ? $query->lockForUpdate() : $query)->find($item['id']) : null;
    }

    private function remaining(string $kind, $model): float
    {
        return round((float) match ($kind) {
            'debt' => $model->amount - $model->recovered_amount,
            'invoice' => $model->due_amount,
            'repair' => $model->total_amount - $model->deducted_amount,
        }, 2);
    }
}
