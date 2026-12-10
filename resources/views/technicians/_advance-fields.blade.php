@php
    $fieldValue = fn ($name, $default = null) => $retainInput ? old($name, $default) : $default;
    $debitRuleStart = \App\Models\TechnicianAdvance::ACCOUNT_DEBIT_RULE_START;
    $initialPaymentDate = $fieldValue('payment_date', $formAdvance?->payment_date?->toDateString() ?? today()->toDateString());
    $debitEligible = $initialPaymentDate >= $debitRuleStart && (!$formAdvance || $formAdvance->payment_date->toDateString() >= $debitRuleStart);
    $debitMode = $fieldValue('account_debit_mode', $formAdvance?->account_debit_mode ?? ($debitEligible ? 'full' : 'net'));
@endphp
        <div class="mt-4 grid gap-4 md:grid-cols-2 {{ $gridColumns }}">
            <label>
                <span class="label">Staff *</span>
                <select name="technician_id" class="field" required>
                    <option value="">Select staff</option>
                    @foreach($technicians as $technician)
                        <option value="{{ $technician->id }}" @selected($fieldValue('technician_id', $formAdvance?->technician_id ?? request('technician')) == $technician->id)>{{ $technician->name }}</option>
                    @endforeach
                </select>
            </label>
            <label><span class="label">Payment Date *</span><input type="date" name="payment_date" value="{{ $fieldValue('payment_date', $formAdvance?->payment_date?->toDateString() ?? today()->toDateString()) }}" class="field" required></label>
            <label><span class="label">Advance amount before dues *</span><input type="number" step=".01" min=".01" name="amount" value="{{ $fieldValue('amount', $formAdvance?->amount) }}" class="field" required></label>
            <div class="md:col-span-2 {{ $gridColumns ? 'xl:col-span-4' : '' }}">
                @include('technicians.partials.due-allocation', ['dueChoices' => $fieldValue('due_allocations', $formAdvance ? $advanceDueChoices : []), 'dueAdvanceId' => $formAdvance?->id])
            </div>
            <div class="md:col-span-2 {{ $gridColumns ? 'xl:col-span-4' : '' }}">
                <input type="hidden" name="account_debit_amount_preview" value="{{ $formAdvance?->account_debit_amount ?? 0 }}">
                <fieldset class="space-y-3 rounded-xl border-2 border-amber-400 bg-amber-50 p-4" data-advance-account-mode data-rule-start="{{ $debitRuleStart }}" data-original-date="{{ $formAdvance?->payment_date?->toDateString() ?? '' }}" @if(!$debitEligible) hidden @endif>
                    <legend class="px-2 font-black text-amber-950">How much should leave the selected account?</legend>
                    <p class="text-sm text-amber-950">Salary recovery uses the full advance. Dues deducted and payment given to staff stay the same with either option.</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="flex gap-3 rounded-xl border-2 border-amber-300 bg-white p-4 has-checked:border-red-600 has-checked:bg-red-50">
                            <input type="radio" name="account_debit_mode" value="full" class="mt-1 size-5 accent-red-600" @checked($debitMode === 'full')>
                            <span><b class="block text-red-800">Full advance · default</b><strong class="block text-xl text-red-800" data-full-advance-debit>Rs. 0.00</strong><span class="text-xs">Deduct the total advance from the account selected below, including dues recovered.</span></span>
                        </label>
                        <label class="flex gap-3 rounded-xl border-2 border-amber-300 bg-white p-4 has-checked:border-emerald-600 has-checked:bg-emerald-50">
                            <input type="radio" name="account_debit_mode" value="net" class="mt-1 size-5 accent-emerald-600" @checked($debitMode === 'net')>
                            <span><b class="block text-emerald-800">Only payment given to staff</b><strong class="block text-xl text-emerald-800" data-net-advance-debit>Rs. 0.00</strong><span class="text-xs">Deduct only the amount left after recovering dues.</span></span>
                        </label>
                    </div>
                    <p class="rounded-lg bg-white p-3 text-sm font-bold text-red-800" aria-live="polite">Selected account deduction: <strong data-selected-advance-debit>Rs. 0.00</strong></p>
                </fieldset>
                <p class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm text-slate-600" data-advance-legacy-note @if($debitEligible) hidden @endif>Advances before 10 December 2026 keep their existing payment-given account treatment.</p>
            </div>
            <x-outgoing-funding data-sync-single-amount="1" amount-name="account_debit_amount_preview" :default="app(\App\Services\OutgoingFundingService::class)->defaultSource($formAdvance?->account_id, $formAdvance?->payment_method ?? 'Cash')" :initial="$formAdvance?->funding_allocations" class="md:col-span-2"/>
            <label>
                <span class="label">Payment Method *</span>
                <select name="payment_method" class="field" required>
                    @foreach(collect(['Cash','Bank Transfer','Cheque','Card'])->push($formAdvance?->payment_method)->filter()->unique() as $method)
                        <option value="{{ $method }}" @selected($fieldValue('payment_method', $formAdvance?->payment_method ?? 'Cash') === $method)>{{ $method }}</option>
                    @endforeach
                </select>
            </label>
            <label><span class="label">Deduct From Salary Month *</span><input type="month" name="deduct_month" value="{{ $fieldValue('deduct_month', $formAdvance?->deduct_month?->format('Y-m') ?? now()->format('Y-m')) }}" class="field" required></label>
            <label class="md:col-span-2"><span class="label">Note</span><input name="note" value="{{ $fieldValue('note', $formAdvance?->note) }}" maxlength="1000" class="field"></label>
        </div>

@if(!($isAdvanceEdit ?? false))
<label class="mt-4 flex items-start gap-2 text-sm font-semibold"><input type="checkbox" name="send_sms" value="1" class="mt-1 size-4 accent-red-600" @checked($fieldValue('send_sms', true))><span>Send advance SMS with payment date, dues deducted, remaining dues and amount given.</span></label>
@endif
