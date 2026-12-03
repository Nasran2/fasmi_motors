@props(['job', 'balances', 'due', 'reactiveSelection' => false])
@if(auth()->user()->canAccess('sales.receive_payments') && $due > 0)
@php
    $bills = $balances->filter(fn ($balance) => $balance['amount'] > 0)->map(fn ($balance) => $balance + ['is_current' => false])->values();
    $invoice = $job->invoice;
    if ($invoice && $invoice->status !== 'Cancelled' && $invoice->invoice_type !== 'Quotation' && $invoice->due_amount > 0) {
        $bills->push([
            'invoice_id' => $invoice->id, 'invoice_number' => $invoice->number, 'reference' => $job->number,
            'date' => $invoice->bill_date->format('d M Y'), 'sort_date' => $invoice->bill_date->format('Y-m-d H:i:s'), 'amount' => (float) $invoice->due_amount,
            'paid' => (float) $invoice->paid_amount, 'hold' => (float) $invoice->hold_amount, 'status' => $invoice->status,
            'is_current' => true, 'bike_number' => $job->bike?->number ?? '—',
        ]);
    }
    $bills = $bills->sortBy(fn ($bill) => $bill['sort_date'].sprintf('%020d', $bill['invoice_id']))->values();
@endphp
<button type="button" class="btn-secondary mt-2 text-xs" @if($reactiveSelection) @click="openDuePaymentModal($el, {includePrevious: includePreviousBalance, excludedIds: [...excludedBalanceIds]})" @else onclick="openDuePaymentModal(this)" @endif
    data-balance-selection="{{ json_encode(['includePrevious' => (bool) $job->show_previous_balance_on_bill, 'excludedIds' => $job->excluded_balance_invoice_ids ?? []]) }}" data-job-id="{{ $job->id }}" data-job-number="{{ $job->number }}" data-due="{{ $due }}" data-bills="{{ json_encode($bills) }}">Pay</button>
@endif
