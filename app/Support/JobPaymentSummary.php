<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Payment;

final class JobPaymentSummary
{
    public static function data(JobCard $job, ?Invoice $invoice = null, bool $selectedOnly = false): array
    {
        $invoice ??= $job->invoice;
        $allBalances = $selectedOnly ? PreviousCustomerBalance::selectedForJob($job, $invoice, includeSettled: true) : PreviousCustomerBalance::forJob($job, $invoice, includeSettled: true);
        $balances = $allBalances->filter(fn ($bill) => $bill['amount'] > 0);
        $olderIds = $allBalances->pluck('invoice_id');
        $allocated = Payment::where('source_job_card_id', $job->id)->whereIn('invoice_id', $olderIds)
            ->whereIn('status', ['Completed', 'Hold'])->get();
        $receiptAllocations = $selectedOnly
            ? Payment::where('source_job_card_id', $job->id)->whereIn('invoice_id', PreviousCustomerBalance::forJob($job, $invoice, includeSettled: true)->pluck('invoice_id'))->whereIn('status', ['Completed', 'Hold'])->get()
            : $allocated;
        $oldApplied = round((float) $allocated->sum('amount'), 2);
        $oldDue = PreviousCustomerBalance::total($balances);

        return [
            'allocationsByInvoice' => $allocated->groupBy('invoice_id')->map(fn ($items) => [
                'paid' => round((float) $items->where('status', 'Completed')->sum('amount'), 2),
                'hold' => round((float) $items->where('status', 'Hold')->sum('amount'), 2),
                'received' => round((float) $items->sum(fn ($payment) => $payment->received_amount ?? $payment->amount), 2),
                'change' => round((float) $items->sum('change_amount'), 2),
            ]),
            'previousDue' => $oldDue,
            'previousBalance' => round($oldDue + $oldApplied, 2),
            'paid' => round((float) $invoice?->paid_amount + $allocated->where('status', 'Completed')->sum('amount'), 2),
            'hold' => round((float) $invoice?->hold_amount + $allocated->where('status', 'Hold')->sum('amount'), 2),
            'received' => round((float) $invoice?->received_amount + $receiptAllocations->sum(fn ($payment) => $payment->received_amount ?? $payment->amount), 2),
            'change' => round((float) $invoice?->change_amount + $receiptAllocations->sum('change_amount'), 2),
            'excludedApplied' => round((float) $receiptAllocations->sum('amount') - $oldApplied, 2),
            'due' => round((float) ($invoice?->due_amount ?? $job->total) + $oldDue, 2),
        ];
    }
}
