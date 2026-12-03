<div class="rounded-xl border border-slate-200 p-3" x-data="{ exactAllocation: false, billAmounts: {}, get allocatedTotal() { return Object.entries(this.billAmounts).reduce((sum, [id, amount]) => sum + (id === 'current' || (includePaymentBalance && repairPayment !== 'salary') ? Number(amount || 0) : 0), 0); } }" x-effect="if (exactAllocation) $dispatch('payment-due-selected', {due: allocatedTotal})">
    <label class="flex items-start gap-2 text-sm font-bold"><input type="checkbox" x-model="exactAllocation" class="mt-1 size-4 accent-red-600"><span>Choose payment amounts for each bill</span></label>
    <div x-show="exactAllocation" x-cloak class="mt-3 space-y-3">
        <p class="text-xs text-slate-500">Enter 0 to skip a bill. The allocated total must be covered by the payment below; extra cash is returned as change.</p>
        <label class="block"><span class="label">{{ $job->number }} · {{ $job->bike?->number ?: 'Current bike' }} · Current bill</span><input type="number" name="bill_allocations[current]" x-model="billAmounts.current" :disabled="!exactAllocation" min="0" step=".01" class="field" placeholder="0.00"></label>
        @foreach($previousBalances->where('amount', '>', 0) as $balance)
        <label class="block" x-show="includePaymentBalance && repairPayment !== 'salary'"><span class="label">{{ $balance['reference'] }} · {{ $balance['bike_number'] }} · Due Rs. {{ number_format($balance['amount'], 2) }}</span><input type="number" name="bill_allocations[{{ $balance['invoice_id'] }}]" x-model="billAmounts['{{ $balance['invoice_id'] }}']" :disabled="!exactAllocation || !includePaymentBalance || repairPayment === 'salary'" min="0" max="{{ $balance['amount'] }}" step=".01" class="field" placeholder="0.00"></label>
        @endforeach
        <p class="text-sm font-bold" x-text="'Allocated: Rs. ' + money(allocatedTotal)"></p>
    </div>
</div>
