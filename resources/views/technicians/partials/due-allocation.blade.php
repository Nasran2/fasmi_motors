@php
    $dueChoices = $dueChoices ?? [];
    $dueMode = $dueMode ?? 'advance';
@endphp
<div class="mt-4 space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-4" data-staff-due-allocation data-url="{{ route('technicians.dues.data') }}" data-mode="{{ $dueMode }}" data-choices="{{ json_encode($dueChoices) }}" data-advance-id="{{ $dueAdvanceId ?? '' }}">
    <input type="hidden" name="due_allocations_present" value="1">
    <input type="hidden" name="net_amount_preview" value="0">
    <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-bold">{{ $dueMode === 'advance' ? 'Deduct from outstanding dues' : 'Choose dues to pay' }}</h3><button type="button" class="text-sm font-bold text-blue-700" data-refresh-staff-dues>Refresh dues</button></div>
    <p class="text-xs text-slate-600">{{ $dueMode === 'advance' ? 'Select any dues to deduct from this advance. Leave them unchecked to pay the full advance. The full advance is deducted from salary.' : 'Select each dated due and enter the amount received against it. Partial repayments are allowed.' }}</p>
    <p data-staff-due-status role="status" class="text-sm text-slate-500">Select a staff member to see their dues.</p>
    <div data-staff-due-rows class="space-y-2"></div>
    <template data-staff-due-template>
        <div class="rounded-lg border border-slate-200 bg-white p-3">
            <div class="flex items-start gap-3"><input type="checkbox" class="mt-1 size-4 accent-red-600" data-due-choose><div class="min-w-0 flex-1"><b data-due-title class="block break-words"></b><span data-due-reference class="block text-xs text-slate-500"></span><span data-due-date class="block text-xs text-slate-500"></span><span data-due-note class="block text-xs text-slate-500"></span></div><b data-due-before class="text-sm text-red-700"></b></div>
            <label class="mt-2 block" data-due-amount-label hidden><span class="label">{{ $dueMode === 'advance' ? 'Deduct from advance (LKR)' : 'Received for this due (LKR)' }}</span><input type="number" min="0" step=".01" class="field" data-due-amount disabled><span data-due-after class="mt-1 block text-xs font-bold text-slate-600"></span></label>
        </div>
    </template>
    <div class="grid gap-2 sm:grid-cols-3" aria-live="polite">
        <div class="rounded-lg bg-white p-3"><span class="block text-xs text-slate-500">Total outstanding dues</span><b data-total-staff-dues>Rs. 0.00</b></div>
        <div class="rounded-lg bg-white p-3"><span class="block text-xs text-slate-500">{{ $dueMode === 'advance' ? 'Dues deducted now' : 'Payment received' }}</span><b data-total-staff-recovery>Rs. 0.00</b><span data-staff-dues-left class="block text-xs text-slate-500"></span></div>
        @if($dueMode === 'advance')<div class="rounded-lg bg-emerald-50 p-3"><span class="block text-xs text-emerald-700">Cash / payment to give</span><b class="text-xl text-emerald-800" data-net-staff-advance>Rs. 0.00</b></div>@endif
    </div>
</div>
