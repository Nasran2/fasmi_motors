@php
    $fieldValue = fn ($name, $default = null) => $retainInput ? old($name, $default) : $default;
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
            <x-outgoing-funding data-sync-single-amount="1" amount-name="net_amount_preview" :default="app(\App\Services\OutgoingFundingService::class)->defaultSource($formAdvance?->account_id, $formAdvance?->payment_method ?? 'Cash')" :initial="$formAdvance?->funding_allocations" class="md:col-span-2"/>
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
