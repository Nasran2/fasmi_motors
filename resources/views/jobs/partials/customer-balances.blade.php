<div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3">
    <input type="hidden" name="show_previous_balance_on_bill" form="job-update-form" :value="includePreviousBalance ? 1 : 0" value="{{ $job->show_previous_balance_on_bill ? 1 : 0 }}">
    <input type="hidden" name="balance_selection_present" form="job-update-form" value="1">
    <template x-for="id in excludedBalanceIds" :key="id"><input type="hidden" name="excluded_balance_invoice_ids[]" form="job-update-form" :value="id"></template>
    <label class="flex items-start gap-2 text-sm font-semibold text-slate-700">
        <input type="checkbox" x-model="includePreviousBalance" class="mt-0.5 size-4 accent-red-600" @checked(old('show_previous_balance_on_bill', $job->show_previous_balance_on_bill))>
        <span>Include outstanding balances on bill</span>
    </label>
    <p class="mt-2 text-xs text-slate-500">Outstanding customer bills, across every bike. Selected bills are included in this bill's balance and paid oldest first unless you enter exact payment amounts. Save with {{ $isLocked ? 'Update Status' : 'Update job' }}{{ $isLocked || $job->invoice ? '.' : ' or Generate invoice.' }}</p>
    <p class="mt-2 text-sm font-bold">Customer total due: <span class="text-red-600">Rs. {{ number_format($paymentSummary['due'], 2) }}</span></p>
    <div class="mt-3 space-y-3 border-t border-slate-200 pt-3 text-xs">
        @if($job->invoice && $job->invoice->due_amount > 0)
        <div class="flex flex-wrap items-start justify-between gap-2 rounded-lg border border-slate-200 bg-white p-3">
            <div class="min-w-0"><b>{{ $job->number }} · Current bill</b><span class="block text-slate-500">{{ $job->invoice->number }}</span><span class="block font-semibold">Bike: {{ $job->bike?->number ?: '—' }}</span><span class="block text-slate-500">{{ $job->invoice->bill_date->format('d M Y') }} · {{ $job->invoice->status }}</span></div>
            <div class="text-right"><b class="block {{ $job->invoice->due_amount > 0 ? 'text-red-600' : 'text-emerald-600' }}">Rs. {{ number_format($job->invoice->due_amount, 2) }}</b><x-due-payment-button :invoice-id="$job->invoice->id" :due="$job->invoice->due_amount" :number="$job->invoice->number" :paid="$job->invoice->paid_amount" :hold="$job->invoice->hold_amount" class="mt-1"/></div>
        </div>
        @endif
        @forelse($previousBalances->where('amount', '>', 0) as $balance)
        <div class="flex flex-wrap items-start justify-between gap-2 rounded-lg border border-slate-200 bg-white p-3">
            <label class="flex min-w-0 flex-1 items-start gap-2">
                <input type="checkbox" class="mt-1 size-4 shrink-0 accent-red-600" :checked="!excludedBalanceIds.includes('{{ $balance['invoice_id'] }}')" :disabled="!includePreviousBalance" @change="toggleBalance('{{ $balance['invoice_id'] }}', $event.target.checked)" aria-label="Include {{ $balance['invoice_number'] }} on this bill">
                <span class="min-w-0"><b class="break-words">{{ $balance['reference'] }}</b>@if($balance['invoice_number'] !== $balance['reference'])<span class="block text-slate-500">{{ $balance['invoice_number'] }}</span>@endif<span class="block font-semibold">Bike: {{ $balance['bike_number'] }}</span><span class="block text-slate-500">{{ $balance['date'] }}</span><span class="block font-bold {{ $balance['status'] === 'Paid' ? 'text-emerald-700' : 'text-slate-500' }}">{{ $balance['status'] }}</span>@if($balance['paid'] > 0)<span class="block text-emerald-700">Paid: Rs. {{ number_format($balance['paid'], 2) }}</span>@endif</span>
            </label>
            <div class="text-right"><span class="block font-bold {{ $balance['amount'] > 0 ? 'text-red-600' : 'text-emerald-600' }}">Rs. {{ number_format($balance['amount'],2) }}</span><x-due-payment-button :invoice-id="$balance['invoice_id']" :due="$balance['amount']" :number="$balance['invoice_number']" :paid="$balance['paid']" :hold="$balance['hold']" class="mt-1"/></div>
        </div>
        @empty
        <p class="text-slate-500">{{ $job->invoice && $job->invoice->due_amount > 0 ? 'No other outstanding customer bills.' : 'No outstanding customer bills.' }}</p>
        @endforelse
    </div>
</div>
