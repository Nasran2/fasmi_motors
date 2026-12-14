<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\AuditLog;
use App\Models\BikeIntake;
use App\Models\Cheque;
use App\Models\Invoice;
use App\Models\JobAdvance;
use App\Models\JobCard;
use App\Models\Payment;
use App\Support\PreviousCustomerBalance;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JobAdvanceService
{
    public function postIntake(BikeIntake $intake): void
    {
        if ($intake->advance_payment <= 0) {
            return;
        }

        abort_unless(auth()->user()->canAccess('sales.receive_payments'), 403);
        $method = $intake->payment_method ?: 'Cash';
        app(AccountService::class)->recordTransaction(
            $method === 'Cash' ? 'spare_parts' : 'bank', 'income', (float) $intake->advance_payment,
            "Advance for {$intake->intake_number} · {$intake->bike->number}", $intake, $method,
            transactionDate: $intake->intake_date->toDateString(), category: 'job_advance'
        );
    }

    public function attachIntake(JobCard $job, bool $confirmLegacy = false): void
    {
        DB::transaction(function () use ($job, $confirmLegacy) {
            $job = JobCard::lockForUpdate()->findOrFail($job->id);
            $intake = $job->intake;
            if (! $intake || $intake->advance_payment <= 0 || JobAdvance::where('job_card_id', $job->id)->exists()) {
                return;
            }

            $receipt = AccountTransaction::where('reference_type', $intake->getMorphClass())
                ->where('reference_id', $intake->id)->where('category', 'job_advance')
                ->where('status', 'active')->lockForUpdate()->first();
            if (! $receipt && ! $confirmLegacy) {
                return;
            }

            $this->receive($job, [
                'advance_paid_at' => ($intake->intake_date ?? $intake->created_at)->toDateString(),
                'advance_note' => "Bike intake {$intake->intake_number}",
            ], [
                'amount' => $intake->advance_payment,
                'method' => $intake->payment_method ?: 'Cash',
            ], $receipt);
        });
    }

    public function receive(JobCard $job, array $data, array $row, ?AccountTransaction $receipt = null): JobAdvance
    {
        return DB::transaction(function () use ($job, $data, $row, $receipt) {
            $job = JobCard::lockForUpdate()->findOrFail($job->id);
            if ($job->invoice || in_array($job->status, ['Cancelled', 'Delivered'], true)) {
                throw ValidationException::withMessages(['advance_amount' => 'Advances can only be added before billing an active job. Use Pay Due for an existing invoice.']);
            }
            $accountId = Account::systemAccount($row['method'] === 'Cash' ? 'spare_parts' : 'bank')->id;
            $cheque = null;
            if ($row['method'] === 'Cheque') {
                $customer = $job->customer;
                if (! $customer) {
                    throw ValidationException::withMessages(['advance_method' => 'Select a customer before receiving a cheque.']);
                }
                $cheque = Cheque::create([
                    'cheque_type' => 'Received', 'party_type' => $customer->getMorphClass(), 'party_id' => $customer->id,
                    'party_name' => $customer->name, 'reference_type' => $job->getMorphClass(), 'reference_id' => $job->id,
                    'related_reference' => $job->number, 'cheque_number' => $row['cheque_number'], 'bank_name' => $row['bank_name'],
                    'cheque_date' => $row['cheque_date'], 'amount' => $row['amount'], 'bank_account_id' => $accountId,
                    'status' => 'Pending', 'created_by' => auth()->id(), 'updated_by' => auth()->id(),
                ]);
            }
            $advance = JobAdvance::create([
                'job_card_id' => $job->id, 'number' => 'ADV-'.Str::upper(Str::random(12)),
                'amount' => $row['amount'], 'method' => $row['method'], 'account_id' => $accountId,
                'cheque_id' => $cheque?->id, 'status' => $cheque ? 'Hold' : 'Completed',
                'paid_at' => $data['advance_paid_at'], 'send_sms' => $data['send_advance_sms'] ?? false,
                'spare_parts_to_bank' => $row['method'] !== 'Cash',
                'note' => $data['advance_note'] ?? null, 'created_by' => auth()->id(),
            ]);
            if ($receipt) {
                // Preserve the original cashier entry and its collection date.
                $receipt->update(['reference_type' => $advance->getMorphClass(), 'reference_id' => $advance->id]);
                app(PaymentChargeService::class)->syncForAdvance($advance, $advance->paid_at);
            } elseif (! $cheque) {
                $this->postReceipt($advance);
            }
            DB::table('job_card_status_logs')->insert([
                'job_card_id' => $job->id, 'old_status' => $job->status, 'new_status' => $job->status,
                'changed_by' => auth()->id(), 'note' => "Advance {$advance->number}: Rs. ".number_format($advance->amount, 2)." · {$advance->method} · {$advance->status}. Customer SMS: ".($advance->send_sms ? 'requested' : 'not requested').'.',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $advance;
        });
    }

    public function postReceipt(JobAdvance $advance, ?string $date = null, bool $postBank = true): void
    {
        $accounts = app(AccountService::class);
        $description = "Advance for {$advance->jobCard->number} · {$advance->number}";
        $effectiveDate = $date ?? $advance->paid_at;
        // The Main share is determined from the finalized invoice. Until then
        // cash is held in Spare Parts and electronic receipts stay in Bank.
        $type = $postBank && $advance->method !== 'Cash' ? 'bank' : 'spare_parts';
        $accounts->recordTransaction($type, 'income', (float) $advance->amount, $description, $advance, $advance->method,
            $advance->note, transactionDate: $effectiveDate, category: 'job_advance');
        app(PaymentChargeService::class)->syncForAdvance($advance, $effectiveDate);
    }

    public function correct(JobCard $job, JobAdvance $advance, array $data, array $row): JobAdvance
    {
        return DB::transaction(function () use ($job, $advance, $data, $row) {
            $before = $advance->getAttributes();
            $this->cancel($job, $advance, $data['advance_reason'], 'corrected');
            $replacement = $this->receive($job, $data, $row);
            $this->audit($job, $advance, 'Advance corrected', $data['advance_reason'], $before, $replacement->getAttributes());

            return $replacement;
        });
    }

    public function cancel(JobCard $job, JobAdvance $advance, string $reason, string $action = 'deleted'): void
    {
        DB::transaction(function () use ($job, $advance, $reason, $action) {
            $job = JobCard::lockForUpdate()->findOrFail($job->id);
            $advance = JobAdvance::lockForUpdate()->findOrFail($advance->id);
            abort_unless($advance->job_card_id === $job->id, 404);
            if ($job->invoice || $advance->payment_id || ! in_array($advance->status, ['Completed', 'Hold'], true)) {
                throw ValidationException::withMessages(['advance_reason' => 'Only active advances on an unbilled job can be changed here. Correct billed receipts through Payments received.']);
            }
            $before = $advance->getAttributes();
            if ($advance->cheque_id) {
                $cheque = Cheque::withTrashed()->lockForUpdate()->findOrFail($advance->cheque_id);
                if ($cheque->trashed() || ! in_array($cheque->status, ['Pending', 'Deposited'], true) || $cheque->forwarded_supplier_id || $cheque->payments()->exists() || $cheque->supplierPayments()->exists()) {
                    throw ValidationException::withMessages(['advance_reason' => 'A settled, forwarded or shared cheque must be handled in the cheque register.']);
                }
                app(SettlementService::class)->resolve($cheque, 'Cancelled', reason: $reason);
            } else {
                AccountTransaction::where('reference_type', $advance->getMorphClass())->where('reference_id', $advance->id)
                    ->where('status', 'active')->where('transaction_type', '!=', 'reversal')->get()
                    ->each(fn ($entry) => app(AccountService::class)->reverseTransaction($entry, $reason));
            }
            app(PaymentChargeService::class)->reverseForRecord($advance, $reason);
            $advance->update(['status' => 'Cancelled']);
            if ($action === 'deleted') {
                $this->audit($job, $advance, 'Advance deleted', $reason, $before, $advance->getAttributes());
            }
        });
    }

    private function audit(JobCard $job, JobAdvance $advance, string $event, string $reason, array $before, array $after): void
    {
        AuditLog::create([
            'user_id' => auth()->id(), 'event' => $event, 'auditable_type' => $advance->getMorphClass(), 'auditable_id' => $advance->id,
            'old_values' => $before, 'new_values' => $after + ['reason' => $reason], 'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(),
        ]);
        $summary = function ($values) {
            $account = Account::find($values['account_id']);
            $cheque = empty($values['cheque_id']) ? null : Cheque::withTrashed()->find($values['cheque_id']);

            return ($values['number'] ?? '').' · Rs. '.number_format($values['amount'], 2).' · '.$values['method'].' · '.$values['paid_at'].' · '.$values['status']
                .' · '.($account?->name ?? 'Account '.$values['account_id'])
                .($cheque ? " · Cheque {$cheque->cheque_number} · {$cheque->bank_name} · ".$cheque->cheque_date->toDateString() : '');
        };
        DB::table('job_card_status_logs')->insert([
            'job_card_id' => $job->id, 'old_status' => $job->status, 'new_status' => $job->status, 'changed_by' => auth()->id(),
            'note' => $event.'. Before: '.$summary($before).'. After: '.$summary($after).'. Reason: '.$reason,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function applyToInvoice(JobCard $job, Invoice $invoice, bool $includePrevious = true): void
    {
        $advances = JobAdvance::where('job_card_id', $job->id)->whereNull('payment_id')->whereIn('status', ['Completed', 'Hold'])->orderBy('id')->lockForUpdate()->get();
        if ($advances->isEmpty()) {
            return;
        }
        $ids = collect([$invoice->id]);
        if ($includePrevious && $job->show_previous_balance_on_bill) {
            $ids = $ids->merge(PreviousCustomerBalance::selectedForJob($job, $invoice)->pluck('invoice_id'));
        }
        $invoices = Invoice::whereIn('id', $ids)->where('status', '!=', 'Cancelled')->where('invoice_type', '!=', 'Quotation')->orderBy('id')->lockForUpdate()->get()
            ->sortBy(fn ($bill) => $bill->bill_date->format('Y-m-d H:i:s').sprintf('%020d', $bill->id))->values();
        if (round((float) $advances->where('method', '!=', 'Cash')->sum('amount'), 2) > round((float) $invoices->sum('due_amount'), 2)) {
            throw ValidationException::withMessages(['advance_amount' => 'Non-cash advances exceed the available current and selected old balances. Review the advances before billing.']);
        }
        // Use non-cash first so only unused cash is returned as change.
        foreach ($advances->sortBy(fn ($advance) => $advance->method === 'Cash' ? 1 : 0) as $advance) {
            $remaining = min((float) $advance->amount, round((float) $invoices->sum('due_amount'), 2));
            $change = round((float) $advance->amount - $remaining, 2);
            $group = (string) Str::uuid();
            $pieces = collect();
            foreach ($invoices as $bill) {
                $amount = min($remaining, (float) $bill->due_amount);
                if ($amount <= 0) {
                    continue;
                }
                $pieces->push($this->invoicePiece($job, $advance, $bill, $amount, $group, $pieces->isEmpty()));
                $column = $advance->status === 'Hold' ? 'hold_amount' : 'paid_amount';
                $bill->$column = round((float) $bill->$column + $amount, 2);
                $bill->due_amount = round((float) $bill->due_amount - $amount, 2);
                app(SettlementService::class)->saveStatus($bill);
                $remaining = round($remaining - $amount, 2);
            }
            if ($pieces->isEmpty()) {
                $pieces->push($this->invoicePiece($job, $advance, $invoice, 0, $group, true));
            }
            if ($change > 0) {
                $last = $pieces->last();
                $last->updateQuietly(['received_amount' => round((float) $last->amount + $change, 2), 'change_amount' => $change]);
            }
            // Preserve the original receipt date and bank movement without posting new money.
            AccountTransaction::where('reference_type', $advance->getMorphClass())->where('reference_id', $advance->id)
                ->update(['reference_type' => (new Payment)->getMorphClass(), 'reference_id' => $pieces->first()->id]);
            if ($advance->charge_expense_id) {
                $pieces->first()->updateQuietly([
                    'charge_rate' => $advance->charge_rate,
                    'charge_amount' => $advance->charge_amount,
                    'charge_expense_id' => $advance->charge_expense_id,
                ]);
                $advance->updateQuietly(['charge_expense_id' => null]);
            }
            $advance->update(['payment_id' => $pieces->first()->id]);
        }
        foreach ($invoices as $bill) {
            app(AccountService::class)->reallocateInvoiceReceipts($bill);
        }
        $invoice->refresh();
    }

    private function invoicePiece(JobCard $job, JobAdvance $advance, Invoice $invoice, float $amount, string $group, bool $first): Payment
    {
        // Allocation of an existing advance must not send a new payment SMS.
        return Payment::withoutEvents(fn () => $invoice->payments()->create([
            'number' => $first ? $advance->number : 'RCPT-'.Str::upper(Str::random(12)), 'amount' => $amount,
            'received_amount' => $amount, 'change_amount' => 0, 'receipt_group_id' => $group, 'job_advance_id' => $advance->id,
            'method' => $advance->method, 'account_id' => $advance->account_id, 'cheque_id' => $advance->cheque_id,
            'paid_at' => $advance->paid_at, 'status' => $advance->status, 'source_job_card_id' => $job->id,
            'washing_to_main' => true, 'opening_due_to_spare_parts' => $invoice->isOpeningDue(), 'spare_parts_to_bank' => (bool) $advance->spare_parts_to_bank,
            'balance_after' => round((float) $invoice->due_amount - $amount, 2),
            'note' => $advance->note, 'created_by' => $advance->created_by,
        ]));
    }
}
