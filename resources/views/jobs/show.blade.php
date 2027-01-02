<x-layouts::app title="{{ $job->bike?->number ?: 'Quick Job' }} · {{ $job->technician?->name ?: 'Unassigned' }} · {{ $job->number }}">
@php
  $advancePaid = (float) $advances->where('status', 'Completed')->sum('amount');
  $advanceHold = (float) $advances->where('status', 'Hold')->sum('amount');
  $advanceTotal = $advancePaid + $advanceHold;
  $advanceOldApplied = old('include_previous_balance', true) ? min($oldDue, $advanceTotal) : 0;
  $initialExcludedBalanceIds = array_values(array_intersect(array_map('strval', old('balance_selection_present') ? old('excluded_balance_invoice_ids', []) : ($job->excluded_balance_invoice_ids ?? [])), $previousBalances->pluck('invoice_id')->map(fn ($id) => (string) $id)->all()));
  $balanceRows = $previousBalances->map(function ($balance) use ($paymentSummary) {
      $applied = $paymentSummary['allocationsByInvoice']->get($balance['invoice_id'], ['paid' => 0, 'hold' => 0, 'received' => 0, 'change' => 0]);
      return $balance + ['applied' => $applied];
  })->values();
  $statusColors = [
      'Received'          => 'bg-slate-100 text-slate-700 border border-slate-200',
      'Assigned'          => 'bg-blue-100 text-blue-700 border border-blue-200',
      'In Progress'       => 'bg-cyan-100 text-cyan-700 border border-cyan-200',
      'Waiting for Parts' => 'bg-orange-100 text-orange-700 border border-orange-200',
      'On Hold'           => 'bg-amber-100 text-amber-700 border border-amber-200',
      'Repair Ready'      => 'bg-emerald-100 text-emerald-700 border border-emerald-200',
      'Completed'         => 'bg-green-100 text-green-700 border border-green-200',
      'Billed'            => 'bg-purple-100 text-purple-700 border border-purple-200',
      'Delivered'         => 'bg-teal-100 text-teal-700 border border-teal-200',
      'Cancelled'         => 'bg-rose-100 text-rose-700 border border-rose-200',
  ];
  $savedMainAccountCharges = $job->main_account_charges ?? [];
  $isLocked = in_array($job->status, ['Completed', 'Billed', 'Delivered', 'Cancelled']);
  $mainAccountCharges = !$isLocked && old('main_account_charges_present')
      ? collect((array) old('main_account_charges', []))->filter(fn ($charge) => is_array($charge))->values()->all()
      : $savedMainAccountCharges;
@endphp
<div class="space-y-5">
<x-job-card-heading :job="$job" :status-class="$statusColors[$job->status] ?? 'bg-slate-100 text-slate-700'" />
<x-flash/>
<x-bill-details-form :job="$job"/>
@include('jobs.partials.spare-parts')
@if($job->status !== 'Cancelled')
<section class="panel mb-5"><form method="POST" action="{{ route('jobs.washing-assignment', $job) }}" class="space-y-4">@csrf<x-submission-token />@method('PUT')<div class="flex flex-wrap justify-between gap-2"><h2 class="font-bold">Washing Assignment</h2><p class="text-sm text-blue-700">@if($job->washing_person_id)Washing commission: Rs. {{ number_format((float) $job->washing_total > 0 ? (float) $job->washing_commission_amount : 0, 2) }}@else Assign a washing person to earn commission @endif</p></div><x-washing-assignment :job="$job" :technicians="$technicians" /><div class="flex justify-end"><button class="btn-secondary">Update Washing Assignment</button></div></form></section>
@endif
<div class="grid gap-5 xl:grid-cols-3" x-data="{
    discountPercentage: @js(old('discount_percentage', $job->discount_percentage ?? 0)),
    fixedDiscount: @js(old('fixed_discount', $job->fixed_discount ?? 0)),
    partsTotal: @js((float) $job->parts_total),
    mainAccountCharges: @js($mainAccountCharges).map((charge, index) => ({
        ...charge, key: index, source: charge.source ?? 'main', show_on_bill: Number(charge.show_on_bill ?? 1) === 1,
    })),
    nextChargeKey: @js(count($mainAccountCharges)),
    get mainAccountChargeTotal() {
        return this.mainAccountCharges.reduce((total, charge) => total + Math.round((Number(charge.amount) || 0) * 100), 0) / 100;
    },
    serviceTotal: @js((float) $job->service_total),
    laborTotal: @js((float) $job->labor_total),
    washingTotal: @js((float) $job->washing_total),
    otherTotal: @js((float) $job->other_total),
    serviceName: @js(old('service_name', $job->service_name ?: 'Service')),
    otherIncomeName: @js(old('other_income_name', $job->other_income_name ?: 'Other Income')),
    taxTotal: @js((float) $job->tax),
    get subtotal() {
        return this.partsTotal + this.mainAccountChargeTotal + (Number(this.serviceTotal) || 0) + (Number(this.laborTotal) || 0) + (Number(this.washingTotal) || 0) + (Number(this.otherTotal) || 0);
    },
    get percentageDiscountAmount() {
        return Math.round(this.subtotal * (Number(this.discountPercentage) || 0)) / 100;
    },
    get discountAmount() {
        return Math.round((this.percentageDiscountAmount + (Number(this.fixedDiscount) || 0)) * 100) / 100;
    },
    get jobTotal() {
        return Math.max(0, Math.round((this.subtotal - this.discountAmount + (Number(this.taxTotal) || 0)) * 100) / 100);
    },
    get hasUnsavedBillChanges() {
        const saved = @js([(float) $job->service_total, (float) $job->labor_total, (float) $job->washing_total, (float) $job->other_total, (float) $job->discount_percentage, (float) $job->fixed_discount, (float) $job->tax]);
        const savedCharges = @js($savedMainAccountCharges);
        const chargesChanged = this.mainAccountCharges.length !== savedCharges.length || this.mainAccountCharges.some((charge, index) => {
            const savedCharge = savedCharges[index];
            return String(charge.name ?? '').trim() !== savedCharge.name || Number(charge.amount) !== Number(savedCharge.amount)
                || charge.show_on_bill !== (Number(savedCharge.show_on_bill ?? 1) === 1)
                || charge.source !== (savedCharge.source ?? 'main');
        });
        return chargesChanged || [this.serviceTotal, this.laborTotal, this.washingTotal, this.otherTotal, this.discountPercentage, this.fixedDiscount, this.taxTotal].some((value, index) => (Number(value) || 0) !== saved[index]);
    },
    money(amount) {
        return Number(amount).toLocaleString('en-LK', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }
}"><div class="panel xl:col-span-2"><h2 class="mb-4 font-bold">Work details</h2><div class="rounded-xl p-4 border border-slate-200" style="background-color: #f8fafc !important; color: #1e293b !important;"><span class="block text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Customer Complaint</span><p class="text-sm font-semibold text-slate-800" style="color: #1e293b !important;">{{ $job->complaint }}</p></div><form id="job-update-form" method="POST" action="{{ route('jobs.update',$job) }}" class="mt-4 grid gap-4 sm:grid-cols-2">@csrf<x-submission-token/> @method('PUT')<label><span class="label">Status</span><select name="status" class="field">
    @foreach($statuses as $s)
        <option @selected($job->status===$s)>{{ $s }}</option>
    @endforeach
</select></label><label><span class="label">Main technician</span><select name="main_technician_id" class="field" @disabled($isLocked)><option value="">Unassigned</option>@foreach($technicians as $t)<option value="{{ $t->id }}" @selected($job->main_technician_id===$t->id)>{{ $t->name }}</option>@endforeach</select></label><label class="sm:col-span-2"><span class="label">Change reason / notes</span><input name="change_reason" class="field" placeholder="Enter reason for status change (optional)..."></label>

<div class="relative">
    <input type="hidden" name="service_name" id="hidden_service_name" x-model="serviceName" value="{{ old('service_name', $job->service_name ?: 'Service') }}">
    <label class="flex justify-between items-end mb-1.5"><span class="label !mb-0 flex items-center gap-1"><span id="lbl_service_name" x-text="serviceName">{{ $job->service_name ?: 'Service' }}</span> (LKR) <button type="button" onclick="editName('Service', 'hidden_service_name')" class="text-blue-500 hover:text-blue-700" @disabled($isLocked)>✏️</button></span></label>
    <input type="number" step=".01" name="service_total" x-model.number="serviceTotal" value="{{ $job->service_total }}" class="field" @disabled($isLocked)>
</div>

<div class="relative">
    <label class="flex justify-between items-end mb-1.5"><span class="label !mb-0">Labor (LKR)</span><span class="flex items-center gap-1 text-[10px] text-slate-500 font-bold"><input type="checkbox" name="show_labor_on_bill" value="1" class="size-3 accent-red-600" @checked($job->show_labor_on_bill) @disabled($isLocked)> Show on bill</span></label>
    <input type="number" step=".01" name="labor_total" x-model.number="laborTotal" value="{{ $job->labor_total }}" class="field" @disabled($isLocked)>
</div>

<div class="relative">
    <label class="flex justify-between items-end mb-1.5"><span class="label !mb-0">Washing (LKR)</span><span class="flex items-center gap-1 text-[10px] text-slate-500 font-bold"><input type="checkbox" name="show_washing_on_bill" value="1" class="size-3 accent-red-600" @checked($job->show_washing_on_bill) @disabled($isLocked)> Show on bill</span></label>
    <input type="number" step=".01" name="washing_total" x-model.number="washingTotal" value="{{ $job->washing_total }}" class="field" @disabled($isLocked)>
</div>

<div class="relative">
    <input type="hidden" name="other_income_name" id="hidden_other_income_name" x-model="otherIncomeName" value="{{ old('other_income_name', $job->other_income_name ?: 'Other Income') }}">
    <label class="flex justify-between items-end mb-1.5"><span class="label !mb-0 flex items-center gap-1"><span id="lbl_other_income_name" x-text="otherIncomeName">{{ $job->other_income_name ?: 'Other Income' }}</span> (LKR) <button type="button" onclick="editName('Other Income', 'hidden_other_income_name')" class="text-blue-500 hover:text-blue-700" @disabled($isLocked)>✏️</button></span></label>
    <input type="number" step=".01" name="other_total" x-model.number="otherTotal" value="{{ $job->other_total }}" class="field" @disabled($isLocked)>
    <p class="mt-2 text-xs text-slate-500">Cash received for Other goes to Spare Parts Cashier.</p>
</div>

@include('jobs.partials.main-account-charges')

<div class="sm:col-span-2 grid gap-4 sm:grid-cols-3">
    <div>
        <label for="job-discount-percentage" class="label">Percentage discount (%)</label>
        <input id="job-discount-percentage" type="number" step=".01" min="0" max="100" name="discount_percentage" x-model.number="discountPercentage" value="{{ old('discount_percentage', $job->discount_percentage ?? 0) }}" class="field text-right" aria-describedby="job-percentage-discount-amount" @disabled($isLocked)>
        <p id="job-percentage-discount-amount" class="mt-2 rounded-lg bg-emerald-50 px-2 py-1.5 text-xs font-semibold text-emerald-700" aria-live="polite">Rs. <span x-text="money(percentageDiscountAmount)">{{ number_format($job->percentage_discount_amount, 2) }}</span> added to discount</p>
    </div>
    <label><span class="label">Fixed discount (LKR)</span><input type="number" step=".01" min="0" max="999999999999.99" name="fixed_discount" x-model.number="fixedDiscount" value="{{ old('fixed_discount', $job->fixed_discount ?? 0) }}" class="field text-right" @disabled($isLocked)></label>
    <label><span class="label">Tax (LKR)</span><input type="number" step=".01" name="tax" x-model.number="taxTotal" value="{{ $job->tax }}" class="field" @disabled($isLocked)></label>
    <p class="sm:col-span-3 text-sm font-bold text-slate-700" aria-live="polite">Total discount: Rs. <span x-text="discountAmount.toLocaleString('en-LK', {minimumFractionDigits: 2, maximumFractionDigits: 2})">{{ number_format($job->discount, 2) }}</span></p>
    <p class="sm:col-span-3 text-xs text-slate-500">Percentage and fixed discounts are deducted from Spare Parts Account.</p>
</div>

<div class="sm:col-span-2 flex flex-col sm:flex-row justify-between items-center gap-3 mt-2">@if($isLocked)<button type="button" onclick="openUnlockModal()" class="w-full sm:w-auto btn-primary bg-amber-500 hover:bg-amber-600 text-white font-extrabold text-xs py-3 px-4 shadow-lg shadow-amber-100 transition-colors order-2 sm:order-1">🔓 Request Changes / Edit Job</button><button class="w-full sm:w-auto btn-primary bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs py-3 px-6 shadow-lg shadow-emerald-100 transition-colors order-1 sm:order-2">Update Status</button>@else<button class="btn-primary">Update job</button>@endif</div></form></div>
<div class="space-y-4">
    <div class="panel" x-data="{ includePreviousBalance: @js((bool) old('show_previous_balance_on_bill', $job->show_previous_balance_on_bill)), get includePaymentBalance() { return this.includePreviousBalance; }, balanceRows: @js($balanceRows), excludedBalanceIds: @js($initialExcludedBalanceIds),
            toggleBalance(id, checked) { this.excludedBalanceIds = checked ? this.excludedBalanceIds.filter(value => value !== id) : [...this.excludedBalanceIds, id]; },
            get includedBalances() { return this.balanceRows.filter(bill => !this.excludedBalanceIds.includes(String(bill.invoice_id))); },
            get selectedOtherDue() { return this.includedBalances.reduce((sum, bill) => sum + Number(bill.amount), 0); },
            get selectedOtherValue() { return this.includedBalances.reduce((sum, bill) => sum + Number(bill.amount) + bill.applied.paid + bill.applied.hold, 0); },
            get selectedPaid() { return {{ (float) $job->invoice?->paid_amount }} + this.includedBalances.reduce((sum, bill) => sum + bill.applied.paid, 0); },
            get selectedHold() { return {{ (float) $job->invoice?->hold_amount }} + this.includedBalances.reduce((sum, bill) => sum + bill.applied.hold, 0); },
            get selectedReceived() { return {{ $paymentSummary['received'] }}; },
            get selectedChange() { return {{ $paymentSummary['change'] }}; },
            get excludedApplied() { return this.balanceRows.filter(bill => this.excludedBalanceIds.includes(String(bill.invoice_id))).reduce((sum, bill) => sum + bill.applied.paid + bill.applied.hold, 0); },
            get advanceOnOld() { return this.includePaymentBalance ? Math.min(this.selectedOtherDue, {{ $advanceTotal }}) : 0; }, get advanceBalanceDue() { return Math.max(0, this.jobTotal - ({{ $advanceTotal }} - this.advanceOnOld)) + (this.includePaymentBalance ? this.selectedOtherDue : 0) - this.advanceOnOld; } }">
        <h2 class="mb-4 font-bold">Bill summary</h2>
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between"><dt>Parts</dt><dd>Rs. {{ number_format($job->parts_total,2) }}</dd></div>
            <div class="flex justify-between"><dt>Service & labor</dt><dd id="job-summary-service-labor" x-text="'Rs. ' + money((Number(serviceTotal) || 0) + (Number(laborTotal) || 0))">Rs. {{ number_format($job->service_total+$job->labor_total,2) }}</dd></div>
            <div class="flex justify-between"><dt>Washing</dt><dd id="job-summary-washing" x-text="'Rs. ' + money(washingTotal)">Rs. {{ number_format($job->washing_total,2) }}</dd></div>
            <div class="flex justify-between gap-2" x-cloak x-show="mainAccountCharges.length"><dt>Main Account income</dt><dd x-text="'Rs. ' + money(mainAccountChargeTotal)">Rs. {{ number_format($job->main_account_charge_total, 2) }}</dd></div>
            <div class="flex justify-between"><dt>Other charges</dt><dd x-text="'Rs. ' + money(otherTotal)">Rs. {{ number_format($job->other_total,2) }}</dd></div>
            <div class="flex justify-between"><dt>Discount</dt><dd id="job-summary-discount" x-text="'- Rs. ' + money(discountAmount)">- Rs. {{ number_format($job->discount,2) }}</dd></div>
            <div class="flex justify-between border-t pt-3 text-lg font-bold"><dt>Total</dt><dd id="job-summary-total" x-text="'Rs. ' + money(jobTotal)">Rs. {{ number_format($job->total,2) }}</dd></div>
            <div class="flex justify-between text-sm font-semibold text-slate-500"><dt>Customer balances included</dt><dd class="font-bold text-red-600" x-text="'Rs. ' + money(selectedOtherValue)">Rs. {{ number_format($paymentSummary['previousBalance'],2) }}</dd></div>
            <div class="flex justify-between border-t pt-3 text-lg font-bold" x-show="includePreviousBalance" x-cloak><dt>Grand Total</dt><dd id="job-summary-grand-total" x-text="'Rs. ' + money(jobTotal + selectedOtherValue)">Rs. {{ number_format($job->total + $paymentSummary['previousBalance'],2) }}</dd></div>
            @if(!$job->invoice && ($advancePaid > 0 || $advanceHold > 0))
            <div class="flex justify-between border-t pt-2"><dt>Advance paid</dt><dd class="font-bold text-emerald-600">Rs. {{ number_format($advancePaid, 2) }}</dd></div>
            @if($advanceHold > 0)<div class="flex justify-between"><dt>Advance cheque hold</dt><dd class="font-bold text-amber-600">Rs. {{ number_format($advanceHold, 2) }}</dd></div>@endif
            <div class="flex justify-between font-bold"><dt>Current job balance</dt><dd x-text="'Rs. ' + money(Math.max(0, jobTotal - ({{ $advancePaid + $advanceHold }} - advanceOnOld)))">Rs. {{ number_format(max(0, $job->total - $advancePaid - $advanceHold), 2) }}</dd></div>
            @if($oldDue > 0)
            <div class="flex justify-between"><dt>Advance towards old dues</dt><dd id="advance-old-allocation" class="font-bold text-emerald-600" x-text="'Rs. ' + money(advanceOnOld)">Rs. {{ number_format($advanceOldApplied, 2) }}</dd></div>
            <div class="flex justify-between"><dt>Old dues after advance</dt><dd class="font-bold text-red-600" x-text="'Rs. ' + money((includePaymentBalance ? selectedOtherDue : 0) - advanceOnOld)">Rs. {{ number_format($oldDue - $advanceOldApplied, 2) }}</dd></div>
            @endif
            <div class="flex justify-between" x-show="{{ $advanceTotal }} > jobTotal + (includePaymentBalance ? selectedOtherDue : 0)" x-cloak><dt>Unused advance / cash change at billing</dt><dd x-text="'Rs. ' + money(Math.max(0, {{ $advanceTotal }} - jobTotal - (includePaymentBalance ? selectedOtherDue : 0)))"></dd></div>
            @endif
            @if($job->invoice)
            <div class="flex justify-between border-t border-dashed pt-2 text-xs font-semibold text-slate-500"><dt>Paid</dt><dd class="text-emerald-600 font-bold" x-text="'Rs. ' + money(includePreviousBalance ? selectedPaid : {{ (float) $job->invoice->paid_amount }})">Rs. {{ number_format($paymentSummary['paid'],2) }}</dd></div>
            <div class="flex justify-between text-xs font-semibold text-slate-500"><dt>Amount received</dt><dd class="font-bold" x-text="'Rs. ' + money(includePreviousBalance ? selectedReceived : {{ $job->invoice->received_amount }})">Rs. {{ number_format($paymentSummary['received'],2) }}</dd></div>
            <div class="flex justify-between text-xs font-semibold text-slate-500" x-show="includePreviousBalance && excludedApplied > 0" x-cloak><dt>Allocated to bills not included</dt><dd x-text="'Rs. ' + money(excludedApplied)"></dd></div>
            <div class="flex justify-between text-xs font-semibold text-violet-700"><dt>Change to return</dt><dd class="font-bold" x-text="'Rs. ' + money(includePreviousBalance ? selectedChange : {{ $job->invoice->change_amount }})">Rs. {{ number_format($paymentSummary['change'],2) }}</dd></div>
            <div class="flex justify-between text-xs font-semibold text-slate-500"><dt>Cheque Hold</dt><dd class="text-amber-600 font-bold" x-text="'Rs. ' + money(includePreviousBalance ? selectedHold : {{ (float) $job->invoice->hold_amount }})">Rs. {{ number_format($paymentSummary['hold'],2) }}</dd></div>
            <div class="flex justify-between text-xs font-semibold text-slate-500"><dt>Due</dt><dd class="text-red-600 font-bold" x-text="'Rs. ' + money(Math.max(0, jobTotal - {{ (float) $job->invoice->paid_amount }} - {{ (float) $job->invoice->hold_amount }}))">Rs. {{ number_format($job->invoice->due_amount,2) }}</dd></div>
            <div class="flex justify-between text-xs font-semibold text-slate-500"><dt>Payment status</dt><dd>{{ $job->invoice->status }}</dd></div>
            @endif
            @if($oldDue > 0)
            <div class="flex justify-between border-t pt-3 text-sm font-bold" x-show="includePreviousBalance" x-cloak><dt>Total Due Balance</dt>
                @if($job->invoice)
                <dd class="text-red-600" x-text="'Rs. ' + money(Math.max(0, jobTotal - {{ (float) $job->invoice->paid_amount }} - {{ (float) $job->invoice->hold_amount }}) + selectedOtherDue)">Rs. {{ number_format($job->invoice->due_amount + $oldDue, 2) }}</dd>
                @else
                <dd id="advance-total-balance" class="text-red-600" x-text="'Rs. ' + money(advanceBalanceDue)">Rs. {{ number_format(max(0, $job->total - ($advanceTotal - $advanceOldApplied)) + $oldDue - $advanceOldApplied, 2) }}</dd>
                @endif
            </div>
            @endif
        </dl>
        @if($staffRepairSummary)
            @include('technicians.partials.repair-payment-summary')
        @elseif($job->invoice && $job->invoice->status !== 'Cancelled' && $job->status !== 'Cancelled' && auth()->user()->canAccess('technician.bike_deductions'))
            <details class="mt-4 rounded-2xl border border-slate-200 bg-slate-50 p-3">
                <summary class="cursor-pointer text-xs font-extrabold text-blue-700">Staff bike? Link to staff member for salary recovery</summary>
                <form method="POST" action="{{ route('technicians.bike-repairs.link', $job) }}" class="mt-3 space-y-3">
                    @csrf<x-submission-token/>
                    <label class="block"><span class="label">Staff bike owner</span>
                        <select name="technician_id" class="field" required>
                            <option value="">Select staff member</option>
                            @foreach(\App\Models\Technician::where('active', true)->orderBy('name')->get() as $staffMember)
                                <option value="{{ $staffMember->id }}" @selected((int) $job->main_technician_id === (int) $staffMember->id || ($job->customer?->name && strcasecmp($staffMember->name, $job->customer->name) === 0))>{{ $staffMember->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="btn-secondary w-full">Link as Staff Bike</button>
                </form>
            </details>
        @endif
        @include('jobs.partials.customer-balances')
        @if(auth()->user()->canAccess('job_card.edit') && $job->status !== 'Cancelled' && $job->invoice?->status !== 'Cancelled')
        @php
            $previousBalanceLatestDate = min(today()->toDateString(), $job->invoice?->created_at->toDateString() ?? today()->toDateString());
        @endphp
        <details class="mt-3 rounded-xl border border-slate-200 p-3" @if($errors->has('previous_balance_amount') || $errors->has('previous_balance_date')) open @endif>
            <summary class="cursor-pointer text-sm font-bold text-blue-600">+ Add opening balance</summary>
            <p class="mt-2 text-xs text-slate-500">Forgot to enter the opening balance when adding the customer or intake? Add only the missing amount here. Existing unpaid bills are included automatically.</p>
            <form method="POST" action="{{ route('jobs.previous-balance.store', $job) }}" class="mt-3 space-y-3">
                @csrf<x-submission-token/>
                <label class="block"><span class="label">Opening balance amount (LKR)</span><input type="number" name="previous_balance_amount" min="0.01" max="999999999999.99" step="0.01" value="{{ old('previous_balance_amount') }}" placeholder="0.00" class="field" required></label>
                <label class="block"><span class="label">Opening balance date</span><input type="date" name="previous_balance_date" max="{{ $previousBalanceLatestDate }}" value="{{ old('previous_balance_date', $previousBalanceLatestDate) }}" class="field" required></label>
                <button class="btn-secondary w-full">Add opening balance</button>
            </form>
        </details>
        @endif
        @if(!$job->invoice && !in_array($job->status, ['Cancelled', 'Delivered']) && auth()->user()->canAccess('sales.receive_payments'))
        @if($advances->isEmpty() && $job->intake?->advance_payment > 0)
        <form method="POST" action="{{ route('jobs.advances.store', $job) }}" class="mt-4 rounded-xl bg-amber-50 p-3">
            @csrf<x-submission-token/>
            <p class="text-sm">Intake shows Rs. {{ number_format($job->intake->advance_payment, 2) }} ({{ $job->intake->payment_method ?: 'Cash' }}) without a job receipt. Confirm only if received and not recorded elsewhere.</p>
            <input type="hidden" name="confirm_intake" value="1">
            <button class="btn-secondary mt-2 w-full">Record intake advance</button>
        </form>
        @endif
        <button type="button" class="btn-secondary mt-4 w-full" onclick="document.getElementById('job-advance-dialog').showModal()">+ Add advance</button>
        @endif
        @if($job->invoice)
        <div class="flex flex-col gap-2 mt-5">
            <a target="_blank" href="{{ route('invoices.public',$job->invoice->public_token) }}" class="btn-primary w-full text-center">View {{ $job->invoice->number }}</a>
            @if($paymentSummary['due'] > 0 && $job->invoice->status !== 'Cancelled')
            <x-job-balances-payment-button :job="$job" :balances="$previousBalances" :due="$paymentSummary['due']" reactive-selection/>
            @endif
        </div>
        @elseif($job->status === 'Cancelled')
        <div class="mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-center text-xs text-rose-700">
            <p class="font-bold text-sm uppercase">Job Card Cancelled</p>
            <p class="mt-1 text-slate-500">This job card is cancelled. Re-billing is not permitted.</p>
            @if($job->cancelledInvoice)
                <a href="{{ route('invoices.public', $job->cancelledInvoice->public_token) }}" target="_blank" class="mt-2 inline-block font-bold text-rose-600 underline">View Cancelled Bill ({{ $job->cancelledInvoice->number }})</a>
            @endif
        </div>
        @else
        @if($job->cancelledInvoice)
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-xs text-rose-800 space-y-1 mt-5">
            <div class="flex items-center justify-between">
                <span class="font-bold text-rose-700 text-sm">⚠️ Previous Bill ({{ $job->cancelledInvoice->number }}) Cancelled</span>
                <a href="{{ route('invoices.public', $job->cancelledInvoice->public_token) }}" target="_blank" class="font-bold text-rose-600 underline hover:text-rose-800">View Cancelled Bill</a>
            </div>
            <p class="text-slate-600">The previous bill {{ $job->cancelledInvoice->number }} was cancelled{{ $job->cancelledInvoice->cancel_reason ? ' (' . $job->cancelledInvoice->cancel_reason . ')' : '' }}. You can generate a new bill and collect payment below.</p>
        </div>
        @endif
        <form method="POST" action="{{ route('jobs.invoice',$job) }}" class="mt-5 space-y-3" x-data="{ repairPayment: @js(old('staff_repair_payment', 'normal')), exactAllocation: false, billAmounts: {},
            canPayOld(id) { return includePaymentBalance && this.repairPayment !== 'salary' && !excludedBalanceIds.includes(String(id)); },
            get allocatedTotal() { return Object.entries(this.billAmounts).reduce((sum, [id, amount]) => sum + (id === 'current' || this.canPayOld(id) ? Number(amount || 0) : 0), 0); } }"
            x-effect="$dispatch('payment-due-selected', {due: exactAllocation ? allocatedTotal : Math.max(0, jobTotal + (includePaymentBalance && repairPayment !== 'salary' ? selectedOtherDue : 0) - {{ $advanceTotal }}), balanceDue: Math.max(0, jobTotal + (includePaymentBalance && repairPayment !== 'salary' ? selectedOtherDue : 0) - {{ $advanceTotal }})})">
            @csrf<x-submission-token/>
            @php
                $activeCashier = \App\Models\CashierSession::active();
                $defaultCashierDate = $activeCashier?->session_date?->toDateString() ?? today()->toDateString();
            @endphp
            @if($activeCashier && ! $activeCashier->session_date->isToday())
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs font-semibold text-amber-900">
                Operating under open cashier session for {{ $activeCashier->session_date->format('d M Y') }}. Bill date and payment date default to {{ $activeCashier->session_date->format('d M Y') }} so collections credit that open session.
            </div>
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
                <label><span class="label">Bill date</span><input type="date" name="bill_date" value="{{ old('bill_date', $job->bill_date?->toDateString() ?? $defaultCashierDate) }}" min="1900-01-01" max="{{ today()->toDateString() }}" class="field" required></label>
                <label><span class="label">Payment date</span><input type="date" name="paid_at" value="{{ old('paid_at', $defaultCashierDate) }}" min="1900-01-01" max="{{ today()->toDateString() }}" class="field" required></label>
            </div>
            <p class="text-xs text-slate-500">Sales use the bill date. Receipts and cash movements use the payment date.</p>
            @if($job->repair_staff)
            <div class="space-y-3 rounded-xl border border-blue-200 bg-blue-50 p-3">
                <p class="text-sm font-bold">Staff bike payment · {{ $job->repair_staff->name }}</p>
                <label><span class="label">Repair payment method</span><select name="staff_repair_payment" class="field" x-model="repairPayment"><option value="normal">Pay normally (cash, bank, card, cheque, or due)</option><option value="salary">Deduct from salary</option></select></label>
                <div x-show="repairPayment === 'salary'" x-cloak><fieldset :disabled="repairPayment !== 'salary'">@include('technicians.partials.repair-plan-fields', ['prefix' => 'repair_', 'plan' => null])</fieldset><p class="mt-2 text-xs text-slate-600">Any payment below is paid upfront. Only this repair's unpaid balance goes to salary recovery.</p></div>
            </div>
            @endif
            <input type="hidden" name="service_name" :value="serviceName" value="{{ old('service_name', $job->service_name ?: 'Service') }}">
            <input type="hidden" name="other_income_name" :value="otherIncomeName" value="{{ old('other_income_name', $job->other_income_name ?: 'Other Income') }}">
            <input type="hidden" name="show_previous_balance_on_bill" :value="includePreviousBalance ? 1 : 0" value="{{ $job->show_previous_balance_on_bill ? 1 : 0 }}">
            <input type="hidden" name="balance_selection_present" value="1">
            <template x-for="id in excludedBalanceIds" :key="id"><input type="hidden" name="excluded_balance_invoice_ids[]" :value="id"></template>
            <input type="hidden" name="include_previous_balance" :value="includePaymentBalance && repairPayment !== 'salary' ? 1 : 0">
            <p class="text-xs text-slate-500" x-show="repairPayment !== 'salary'">Payments follow the bills selected under “Include outstanding balances on bill”. Without exact amounts, the oldest selected balance is paid first, then this bill.</p>
            @include('jobs.partials.invoice-allocations')
            <x-split-payments :accounts="$accounts" :change-total="max(0, $job->total + $oldDue - $advanceTotal)" due-preview />
            <div class="mt-3">
                <label class="block text-xs font-semibold text-slate-700 mb-1">Assign Parts Commission (Optional)</label>
                <select name="parts_technician_id" class="field">
                    <option value="">-- Same as Main Technician --</option>
                    @foreach(\App\Models\Technician::where('active', true)->orderBy('name')->get() as $tech)
                        <option value="{{ $tech->id }}">{{ $tech->name }}</option>
                    @endforeach
                </select>
            </div>
            <p x-show="hasUnsavedBillChanges" x-cloak class="text-xs font-semibold text-amber-700">Save these changes with Update job before generating the invoice.</p>
            <button class="btn-primary w-full mt-3 disabled:opacity-50" :disabled="hasUnsavedBillChanges">Generate invoice</button>
        </form>
        @endif
        @if($job->repair_staff && auth()->user()->canAccess('technician.bike_deductions'))<a href="{{ route('technicians.bike-repairs.show',$job) }}" class="btn-secondary mt-4 w-full text-center">Staff bike repair & salary recovery</a>@endif
    </div>

    @if($advances->isNotEmpty())
    <div class="panel"><h2 class="mb-3 font-bold">Advance receipts</h2><div class="space-y-3">
        @foreach($advances as $advance)
        <div class="rounded-xl border border-slate-200 p-3 text-xs">
            <div class="flex justify-between gap-3 font-bold"><span>{{ $advance->number }}</span><span>Rs. {{ number_format($advance->amount, 2) }}</span></div>
            <p class="mt-1">{{ $advance->paid_at->format('d M Y') }} · {{ $advance->method }} · {{ $advance->status }} · {{ $advance->account?->name }}</p>
            <x-cheque-reference :cheque="$advance->cheque"/>
            @if($advance->note)<p class="mt-1 text-slate-500">{{ $advance->note }}</p>@endif
            @if(auth()->user()->canAccess('sales.receive_payments') && !$job->invoice)
                @if(!$advance->change_block_reason)
                <div class="mt-3 flex gap-2"><button type="button" class="btn-secondary" onclick="document.getElementById('job-advance-edit-{{ $advance->id }}').showModal()">Edit advance</button><button type="button" class="btn-secondary text-red-600" onclick="document.getElementById('job-advance-delete-{{ $advance->id }}').showModal()">Delete advance</button></div>
                @elseif(in_array($advance->status, ['Completed', 'Hold']))<p class="mt-2 text-amber-700">{{ $advance->change_block_reason }}</p>@endif
            @endif
        </div>
        @endforeach
    </div></div>
    @endif
    @include('jobs.partials.payment-receipts')
    <div class="panel">
        <h2 class="mb-4 font-bold text-slate-800">👤 Customer & Vehicle</h2>
        <div class="space-y-3 text-xs leading-relaxed">
            <div>
                <span class="block text-[10px] text-slate-400 font-bold uppercase tracking-wider">Customer Name</span>
                <span class="font-extrabold text-slate-800">{{ $job->customer?->name ?: 'Walk-in Customer' }}</span>
            </div>
            <div>
                <span class="block text-[10px] text-slate-400 font-bold uppercase tracking-wider">Phone Number</span>
                <span class="font-extrabold text-slate-800">{{ $job->customer?->phone ?: 'N/A' }}</span>
            </div>
            @if($job->customer?->address)
            <div>
                <span class="block text-[10px] text-slate-400 font-bold uppercase tracking-wider">Address</span>
                <span class="font-semibold text-slate-700">{{ $job->customer?->address }}</span>
            </div>
            @endif
            <hr class="border-slate-100 my-2">
            <div>
                <span class="block text-[10px] text-slate-400 font-bold uppercase tracking-wider">Vehicle Details</span>
                <span class="font-extrabold text-red-600 text-sm">{{ $job->bike?->number }}</span>
                <span class="block text-slate-600 font-bold mt-0.5">{{ $job->bike?->brand }} {{ $job->bike?->model }} ({{ $job->bike?->year ?: 'N/A' }})</span>
            </div>
            @if($job->bike?->chassis_number)
            <div>
                <span class="block text-[10px] text-slate-400 font-bold uppercase tracking-wider">Chassis Number</span>
                <span class="font-mono text-slate-700">{{ $job->bike?->chassis_number }}</span>
            </div>
            @endif
            @if($job->bike?->engine_number)
            <div>
                <span class="block text-[10px] text-slate-400 font-bold uppercase tracking-wider">Engine Number</span>
                <span class="font-mono text-slate-700">{{ $job->bike?->engine_number }}</span>
            </div>
            @endif
        </div>
    </div>
</div></div>
<div class="panel mt-4">
    <h2 class="mb-4 font-bold text-slate-800 flex items-center gap-2">
        <span>⏱️ Status History & Change Logs</span>
    </h2>
    <div class="flow-root">
        <ul role="list" class="-mb-8">
            @forelse($history as $index => $entry)
            @php $log = $entry['record']; @endphp
            <li>
                <div class="relative pb-8">
                    @if($index !== count($history) - 1)
                    <span class="absolute left-4 top-4 -ml-px h-full w-0.5 bg-slate-200" aria-hidden="true"></span>
                    @endif
                    <div class="relative flex space-x-3">
                        <div>
                            <span class="flex size-8 items-center justify-center rounded-full bg-slate-100 ring-8 ring-white text-xs">
                                📌
                            </span>
                        </div>
                        <div class="flex min-w-0 flex-1 flex-col gap-1 pt-1.5 sm:flex-row sm:justify-between sm:gap-4">
                            <div>
                                @if($entry['kind'] === 'payment')
                                <p class="text-xs font-bold text-slate-700">Payment corrected by {{ $log->changer?->name ?: 'System' }} · {{ $log->before['invoice_number'] }}</p>
                                <div class="mt-2 space-y-1 text-xs text-slate-600">
                                    @foreach(['before' => 'Before', 'after' => 'After'] as $key => $label)
                                    @php $details = $log->$key; @endphp
                                    <p><b>{{ $label }}:</b> {{ $details['number'] }} · {{ $details['method'] }} · Received Rs. {{ number_format($details['received_amount'], 2) }} · Applied Rs. {{ number_format($details['amount'], 2) }} · Change Rs. {{ number_format($details['change_amount'], 2) }} · {{ $details['paid_at'] }} · {{ $details['account_name'] }}</p>
                                    @if($details['cheque_id'])<p class="text-amber-700">Cheque {{ $details['cheque_number'] }} · {{ $details['bank_name'] }} · {{ $details['cheque_date'] }} · {{ $details['status'] }}</p>@endif
                                    @foreach($details['allocations'] ?? [] as $allocation)
                                    <p>{{ $allocation['invoice_number'] }} · Applied Rs. {{ number_format($allocation['amount'], 2) }}</p>
                                    @endforeach
                                    @if(array_key_exists('include_previous_balance', $details))<p>Include old balances: {{ $details['include_previous_balance'] ? 'Yes' : 'No' }}</p>@endif
                                    @endforeach
                                    <p class="rounded border border-slate-200 bg-slate-50 p-2"><b>Reason:</b> {{ $log->reason }}</p>
                                </div>
                                @else
                                <p class="text-xs text-slate-600">
                                    @if(str_starts_with($log->note ?? '', 'Bike number:'))
                                    Bike number corrected by <span class="font-bold text-slate-800">{{ $log->changer_name ?: 'System' }}</span>
                                    @elseif(str_starts_with($log->note ?? '', 'Bill details:'))
                                    Bill details corrected by <span class="font-bold text-slate-800">{{ $log->changer_name ?: 'System' }}</span>
                                    @elseif(str_starts_with($log->note ?? '', 'Advance '))
                                    Advance recorded by <span class="font-bold text-slate-800">{{ $log->changer_name ?: 'System' }}</span>
                                    @else
                                    Status changed from <span class="font-extrabold text-slate-500">{{ $log->old_status }}</span> to <span class="font-extrabold text-emerald-600">{{ $log->new_status }}</span> by <span class="font-bold text-slate-800">{{ $log->changer_name ?: 'System' }}</span>
                                    @endif
                                </p>
                                @if($log->note)
                                <p class="mt-1 text-[11px] font-semibold text-slate-500 bg-slate-50 border border-slate-100 rounded p-1.5 inline-block">
                                    Note: {{ $log->note }}
                                </p>
                                @endif
                                @endif
                            </div>
                            <div class="text-[10px] font-bold text-slate-400 sm:text-right">
                                <time datetime="{{ $log->created_at }}">{{ \Carbon\Carbon::parse($log->created_at)->format('d M Y, h:i A') }}</time>
                            </div>
                        </div>
                    </div>
                </div>
            </li>
            @empty
            <p class="text-xs font-semibold text-slate-400 text-center py-4">No status logs recorded for this Job Card.</p>
            @endforelse
        </ul>
    </div>
</div>
</div>

@include('jobs.partials.product-dialogs')

{{-- Price Edit Modal --}}
<dialog id="part-edit-modal" class="m-auto rounded-2xl p-0 shadow-2xl open:animate-in open:fade-in open:zoom-in-95" style="background-color: #ffffff !important; color: #0f172a !important; border: 1px solid #e2e8f0 !important; width: calc(100% - 2rem) !important; max-width: 28rem !important; max-height: 90vh; overflow-y: auto;">
    <div class="p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <h2 class="text-base font-black text-slate-900" style="color: #0f172a !important;">Edit Part Details</h2>
            <button type="button" class="text-slate-400 hover:text-slate-700" aria-label="Close part details" onclick="document.getElementById('part-edit-modal').close()">✕</button>
        </div>
        <form id="part-edit-form" method="POST" action="">
            @csrf<x-submission-token/>
            <div class="space-y-4">
                <div>
                    <label for="pe-name" class="label" style="color: #475569 !important;">Product Name</label>
                    <input id="pe-name" name="display_name" required maxlength="255" class="field">
                </div><label class="block"><span class="label">Part Note</span><input name="note" id="pe-note" maxlength="255" class="field" placeholder="Shown in brackets after the product name"></label>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <label for="pe-cost" class="label" style="color: #475569 !important;">Cost Price</label>
                        <input id="pe-cost" name="cost_price" type="number" step="0.01" min="0" required class="field">
                    </div>
                    <div>
                        <label for="pe-qty" class="label" style="color: #475569 !important;">Quantity *</label>
                        <input type="number" step="0.01" min="0.01" name="quantity" id="pe-qty" required class="w-full font-mono bg-white text-slate-900 p-2.5 rounded-lg" style="background-color: #ffffff !important; color: #0f172a !important; border: 1px solid #cbd5e1 !important;">
                    </div>
                    <div>
                        <label for="pe-price" class="label" style="color: #475569 !important;">Unit Price *</label>
                        <input type="number" step="0.01" min="0" name="unit_price" id="pe-price" required class="w-full font-mono bg-white text-slate-900 p-2.5 rounded-lg" style="background-color: #ffffff !important; color: #0f172a !important; border: 1px solid #cbd5e1 !important;">
                    </div>
                </div>
                <label class="block"><span class="label">Discount · LKR for this line</span><input id="pe-discount" name="discount" type="number" min="0" max="99999999.99" step="0.01" required value="0" class="field" aria-describedby="pe-discount-note"><span id="pe-discount-note" class="mt-1 block text-xs text-slate-500">Deducted once from quantity × unit price. Enter 0 for no discount.</span></label>
                <p class="rounded-xl bg-emerald-50 p-3 text-sm font-bold text-emerald-800" aria-live="polite">Line total after discount: <span id="pe-total">Rs. 0.00</span></p>
                <fieldset id="pe-account-field" hidden disabled><x-outgoing-funding default="main" amount-name="cost_price" quantity-name="quantity" account-id="pe-account"/></fieldset>
                <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                    <button type="button" id="btn-delete-part" class="btn-secondary text-xs text-red-600 border-red-200 bg-red-50 hover:bg-red-100" onclick="workshopConfirm('Are you sure you want to remove this part?').then(ok => { if (ok) document.getElementById('part-delete-form').requestSubmit(); })">🗑 Delete Part</button>
                    <div class="flex gap-2">
                        <button type="button" class="btn-secondary text-xs" style="background-color: #f1f5f9 !important; color: #334155 !important; border: 1px solid #cbd5e1 !important;" onclick="document.getElementById('part-edit-modal').close()">Cancel</button>
                        <button type="submit" class="btn-primary text-xs">Save Changes</button>
                    </div>
                </div>
            </div>
        </form>
        <form id="part-delete-form" method="POST" action="" class="hidden">
            @csrf<x-submission-token/>
            @method('DELETE')
        </form>
    </div>
</dialog>

<dialog id="batch-modal" class="m-auto rounded-2xl p-0 shadow-2xl open:animate-in open:fade-in open:zoom-in-95" style="background-color: #ffffff !important; color: #0f172a !important; border: 1px solid #e2e8f0 !important; width: calc(100% - 2rem) !important; max-width: 32rem !important;">
    <div class="p-6">
        <h2 class="text-xl font-black text-slate-900" style="color: #0f172a !important;">Select Stock Batch</h2>
        <p class="mb-4 text-sm text-slate-500" style="color: #64748b !important;">This product has stock across multiple price batches. Choose which batch to issue from.</p>
        <div id="batch-list" class="max-h-[60vh] space-y-3 overflow-y-auto"></div>
        <div class="mt-6 flex justify-end gap-3">
            <button type="button" class="btn-secondary" style="background-color: #f1f5f9 !important; color: #334155 !important; border: 1px solid #cbd5e1 !important;" onclick="document.getElementById('batch-modal').close()">Cancel</button>
        </div>
    </div>
</dialog>
<template id="batch-item-tpl">
    <label class="flex cursor-pointer items-center justify-between rounded-xl border-2 p-4 transition hover:border-blue-600 hover:bg-blue-50 [&:has(:checked)]:border-blue-600 [&:has(:checked)]:bg-blue-50" style="background-color: #ffffff !important; border-color: #e2e8f0 !important; color: #0f172a !important;">
        <div>
            <div class="flex items-center gap-2">
                <input type="radio" name="selected_batch" class="text-blue-600 focus:ring-blue-600">
                <span class="font-bold text-slate-900" data-batch-no style="color: #0f172a !important;"></span>
            </div>
            <p class="mt-1 text-xs text-slate-500" style="color: #64748b !important;">Cost: <span data-cost style="color: #0f172a !important; font-weight: bold;"></span> | Selling: <span data-selling style="color: #0f172a !important; font-weight: bold;"></span></p>
        </div>
        <div class="text-right">
            <span class="block text-xl font-black text-emerald-600" data-qty></span>
            <span class="text-[10px] uppercase tracking-wider text-slate-400" style="color: #94a3b8 !important;">Available</span>
        </div>
    </label>
</template>
<script>
(() => {
    const products = {{ Illuminate\Support\Js::from($productBatchOptions) }};
    const partsForm = document.getElementById('dynamic-parts-builder');
    if (!partsForm) return;
    const storeSel = document.getElementById('part-store');
    const productIdInput = document.getElementById('job-part-product').querySelector('[data-product-id]');
    const searchInput = document.getElementById('job-part-product').querySelector('[data-product-search]');
    const priceInput = document.getElementById('part-price');
    const qtyInput = document.getElementById('part-qty');
    const costLabel = document.getElementById('part-cost-label');
    const discountInput = document.getElementById('part-discount');
    const liveTotalSpan = document.getElementById('live-line-total');
    const batchIdInput = document.getElementById('part-batch');
    const batchMsg = document.getElementById('batch-msg');
    const btnAddPart = document.getElementById('btn-add-part');

    const modal = document.getElementById('batch-modal');
    const list = document.getElementById('batch-list');
    const tpl = document.getElementById('batch-item-tpl');
    const money = n => 'Rs. ' + Number(n || 0).toFixed(2);

    function calculateLiveLineTotal() {
        const qty = parseFloat(qtyInput.value) || 0;
        const price = parseFloat(priceInput.value) || 0;
        const discount = parseFloat(discountInput.value) || 0;
        const total = Math.max(0, (qty * price) - discount);
        liveTotalSpan.textContent = money(total);
        return total;
    }

    qtyInput.addEventListener('input', calculateLiveLineTotal);
    priceInput.addEventListener('input', calculateLiveLineTotal);
    discountInput.addEventListener('input', calculateLiveLineTotal);

    const checkBatch = () => {
        batchIdInput.value = '';
        batchMsg.textContent = '';
        costLabel.textContent = money(0);
        
        const pid = parseInt(productIdInput.value);
        if (!pid) return;
        
        const p = products.find(x => x.id === pid);
        if (!p) return;
        
        const storeId = +storeSel.value;
        const batches = p.batches.filter(b => b.store_id === storeId);
        
        priceInput.value = p.price;
        costLabel.textContent = money(p.cost);
        
        const currentStock = p.stocks ? (p.stocks[storeId] || 0) : 0;
        const minStock = p.minimum_stock || 0;
        let stockIndicator = '';
        if (currentStock <= 0) {
            stockIndicator = `<span class="text-red-600 block mt-1">🔴 Out of stock (Current stock: ${currentStock})</span>`;
        } else if (currentStock <= minStock) {
            stockIndicator = `<span class="text-amber-500 block mt-1">🟡 Low stock (Current stock: ${currentStock})</span>`;
        } else {
            stockIndicator = `<span class="text-emerald-600 block mt-1">🟢 In stock (Current stock: ${currentStock})</span>`;
        }
        
        const setBatchMsg = (msg) => {
            batchMsg.innerHTML = stockIndicator + (msg ? `<span class="text-indigo-600 block mt-1">${msg}</span>` : '');
        };
        setBatchMsg('');
        
        if (batches.length > 1) {
            list.innerHTML = '';
            batches.forEach(b => {
                const el = tpl.content.cloneNode(true);
                const radio = el.querySelector('input');
                radio.value = b.id;
                el.querySelector('[data-batch-no]').textContent = b.batch_no;
                el.querySelector('[data-cost]').textContent = money(b.cost);
                el.querySelector('[data-selling]').textContent = money(b.selling);
                el.querySelector('[data-qty]').textContent = b.qty;
                
                radio.addEventListener('change', () => {
                    batchIdInput.value = b.id;
                    priceInput.value = b.selling;
                    costLabel.textContent = money(b.cost);
                    setBatchMsg(`Selected Batch: ${b.batch_no}`);
                    modal.close();
                    calculateLiveLineTotal();
                });
                list.appendChild(el);
            });
            modal.showModal();
        } else if (batches.length === 1) {
            batchIdInput.value = batches[0].id;
            priceInput.value = batches[0].selling;
            costLabel.textContent = money(batches[0].cost);
            setBatchMsg(`Selected Batch: ${batches[0].batch_no}`);
        }
        calculateLiveLineTotal();
    };

    searchInput.addEventListener('input', () => setTimeout(checkBatch, 50));
    storeSel.addEventListener('change', checkBatch);

    partsForm.addEventListener('submit', event => {
        if (!productIdInput.value || !partsForm.checkValidity()) {
            event.preventDefault();
            partsForm.reportValidity();
            return;
        }

        btnAddPart.disabled = true;
        btnAddPart.textContent = 'Saving...';
    });

    if (productIdInput.value) checkBatch();
    calculateLiveLineTotal();

})();

function confirmDeletePart(partId) {
    const dialog = document.getElementById('delete-part-dialog');
    const form = document.getElementById('delete-part-form');
    const route = "{{ route('jobs.parts.destroy', ['job' => $job->id, 'part' => ':part']) }}";
    form.action = route.replace(':part', partId);
    dialog.showModal();
}

document.querySelectorAll('[data-edit-part]').forEach(button => button.addEventListener('click', () => openPartModal(JSON.parse(button.dataset.editPart))));

function openPartModal(details) {
    const {id: partId, name, cost, price, quantity: qty, discount, note, external, account_id, funding} = details;
    const modal = document.getElementById('part-edit-modal');
    const form = document.getElementById('part-edit-form');
    const delForm = document.getElementById('part-delete-form');
    
    // Set form action route dynamically
    const updateRoute = "{{ route('jobs.parts.update', ['job' => $job->id, 'part' => ':part']) }}";
    const deleteRoute = "{{ route('jobs.parts.destroy', ['job' => $job->id, 'part' => ':part']) }}";
    
    form.action = updateRoute.replace(':part', partId);
    delForm.action = deleteRoute.replace(':part', partId);
    
    document.getElementById('pe-name').value = name;
    document.getElementById('pe-note').value = note || '';
    document.getElementById('pe-account-field').hidden = !external;
    document.getElementById('pe-account-field').disabled = !external;
    document.getElementById('pe-account').disabled = !external;
    if (external) document.getElementById('pe-account').value = account_id;
    document.getElementById('pe-cost').value = parseFloat(cost).toFixed(2);
    document.getElementById('pe-qty').value = parseFloat(qty);
    document.getElementById('pe-price').value = parseFloat(price);
    document.getElementById('pe-discount').value = Number(discount) || 0;
    updatePartEditTotal();
    if (external) form.querySelector('[data-outgoing-funding]').dispatchEvent(new CustomEvent('funding-reset', { detail: funding }));
    modal.showModal();
}

function updatePartEditTotal() {
    const qty = Number(document.getElementById('pe-qty').value) || 0;
    const price = Number(document.getElementById('pe-price').value) || 0;
    const input = document.getElementById('pe-discount');
    const discount = Number(input.value) || 0;
    const gross = Math.round((qty * price + Number.EPSILON) * 100) / 100;
    input.max = Math.min(99999999.99, Math.max(0, gross)).toFixed(2);
    const net = qty * price - discount;
    const rounded = Math.sign(net) * Math.round((Math.abs(net) + Number.EPSILON) * 100) / 100;
    input.setCustomValidity(rounded < 0 ? 'Discount cannot exceed the line amount.' : '');
    const total = Math.max(0, rounded);
    document.getElementById('pe-total').textContent = 'Rs. ' + total.toLocaleString('en-LK', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}
['pe-qty', 'pe-price', 'pe-discount'].forEach(id => document.getElementById(id).addEventListener('input', updatePartEditTotal));

let currentEditingHiddenInputId = '';

function editName(defaultLabel, hiddenInputId) {
    currentEditingHiddenInputId = hiddenInputId;
    
    const hiddenInput = document.getElementById(hiddenInputId);
    const currentName = hiddenInput.value || defaultLabel;
    
    document.getElementById('edit-name-title').textContent = `Enter custom name for ${defaultLabel}`;
    document.getElementById('edit-name-input').value = currentName;
    document.getElementById('edit-name-dialog').showModal();
}

function saveEditedName() {
    const editInput = document.getElementById('edit-name-input');
    if (!editInput.reportValidity()) return;
    const newName = editInput.value.trim();
    if (newName !== "") {
        const input = document.getElementById(currentEditingHiddenInputId);
        input.value = newName;
        input.dispatchEvent(new Event('input', {bubbles: true}));
    }
    document.getElementById('edit-name-dialog').close();
}
</script>

<x-job-due-payment-dialog :accounts="$accounts" select-bills />
@if(!$job->invoice && !in_array($job->status, ['Cancelled', 'Delivered']) && auth()->user()->canAccess('sales.receive_payments'))
@include('jobs.partials.advance-dialog')
@foreach($advances as $editableAdvance)
@if(!$editableAdvance->change_block_reason)
@include('jobs.partials.advance-dialog', ['editingAdvance' => $editableAdvance])
@include('jobs.partials.advance-delete-dialog', ['editingAdvance' => $editableAdvance])
@endif
@endforeach
@endif
@include('jobs.partials.payment-edit-dialog')
@include('jobs.partials.payment-delete-dialog')
<script>
function openUnlockModal() {
    document.getElementById('unlock-job-dialog').showModal();
}
</script>

{{-- Unlock Job Dialog --}}
<dialog id="delete-part-dialog" class="m-auto rounded-2xl p-0 shadow-2xl open:animate-in open:fade-in open:zoom-in-95" style="background-color: #ffffff !important; color: #0f172a !important; border: 1px solid #e2e8f0 !important; width: calc(100% - 2rem) !important; max-width: 24rem !important;">
    <div class="p-6 text-center space-y-4">
        <div class="mx-auto flex items-center justify-center size-12 rounded-full bg-red-100 mb-4">
            <svg class="size-6 text-red-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
            </svg>
        </div>
        <h3 class="text-lg font-bold text-slate-900" style="color: #0f172a !important;">Remove Part?</h3>
        <p class="text-sm text-slate-500" style="color: #64748b !important;">Remove this part from the job? Stock parts return to inventory; outer product expenses are reversed.</p>
        <form id="delete-part-form" method="POST" action="" class="mt-6 flex justify-center gap-3">
            @csrf<x-submission-token/>
            @method('DELETE')
            <button type="button" class="btn-secondary text-sm px-4" style="background-color: #f1f5f9 !important; color: #334155 !important; border: 1px solid #cbd5e1 !important;" onclick="document.getElementById('delete-part-dialog').close()">Cancel</button>
            <button type="submit" class="btn-primary bg-red-600 hover:bg-red-700 text-sm px-4 shadow-red-200" style="background-color: #dc2626 !important;">Yes, Remove it</button>
        </form>
    </div>
</dialog>
<dialog id="unlock-job-dialog" class="m-auto rounded-2xl p-0 shadow-2xl open:animate-in open:fade-in open:zoom-in-95" style="background-color: #ffffff !important; color: #0f172a !important; border: 1px solid #e2e8f0 !important; width: calc(100% - 2rem) !important; max-width: 28rem !important; max-height: 90vh; overflow-y: auto;">
    <form method="POST" action="{{ route('jobs.unlock', $job) }}" class="p-6">
        @csrf<x-submission-token/>
        <div class="flex justify-between items-center border-b border-slate-100 pb-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Reopen Job Card</p>
                <h2 class="mt-1 text-xl font-black text-slate-900" style="color: #0f172a !important;">Unlock Job Card</h2>
            </div>
            <button type="button" onclick="document.getElementById('unlock-job-dialog').close()" class="grid size-9 place-items-center rounded-xl bg-slate-100 text-xl text-slate-500 hover:bg-slate-200">×</button>
        </div>
        <div class="mt-4 grid gap-4">
            <label class="block">
                <span class="label" style="color: #475569 !important;">Change Status To *</span>
                <select name="status" class="w-full bg-white text-slate-900 p-2.5 rounded-lg border border-slate-200" style="background-color: #ffffff !important; color: #0f172a !important; border: 1px solid #cbd5e1 !important;" required>
                    <option value="In Progress">In Progress</option>
                    <option value="Diagnosis">Diagnosis</option>
                    <option value="Waiting for Parts">Waiting for Parts</option>
                    <option value="On Hold">On Hold</option>
                    <option value="Repair Ready">Repair Ready</option>
                    <option value="Ready for Delivery">Ready for Delivery</option>
                </select>
            </label>
            <label class="block">
                <span class="label" style="color: #475569 !important;">Reason for Changes *</span>
                <textarea name="reason" rows="3" class="w-full bg-white text-slate-900 p-2.5 rounded-lg border border-slate-200" style="background-color: #ffffff !important; color: #0f172a !important; border: 1px solid #cbd5e1 !important;" placeholder="Enter the reason why you are modifying this billed/completed job card..." required></textarea>
            </label>
        </div>
        <div class="mt-5 flex justify-end gap-2">
            <button type="button" onclick="document.getElementById('unlock-job-dialog').close()" class="btn-secondary" style="background-color: #f1f5f9 !important; color: #334155 !important; border: 1px solid #cbd5e1 !important;">Cancel</button>
            <button class="btn-primary" style="background-color: #d97706 !important;">Unlock & Edit</button>
        </div>
    </form>
</dialog>
{{-- Edit Name Dialog --}}
<dialog id="edit-name-dialog" class="m-auto rounded-2xl p-0 shadow-2xl open:animate-in open:fade-in open:zoom-in-95" style="background-color: #ffffff !important; color: #0f172a !important; border: 1px solid #e2e8f0 !important; width: calc(100% - 2rem) !important; max-width: 28rem !important; max-height: 90vh; overflow-y: auto;">
    <div class="p-6">
        <div class="flex justify-between items-center border-b border-slate-100 pb-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-blue-600">Edit Custom Name</p>
                <h2 class="mt-1 text-xl font-black text-slate-900" id="edit-name-title" style="color: #0f172a !important;">Enter custom name</h2>
            </div>
            <button type="button" onclick="document.getElementById('edit-name-dialog').close()" class="grid size-9 place-items-center rounded-xl bg-slate-100 text-xl text-slate-500 hover:bg-slate-200">×</button>
        </div>
        <div class="mt-4 grid gap-4">
            <label class="block">
                <span class="label" style="color: #475569 !important;">Custom Name *</span>
                <input type="text" id="edit-name-input" maxlength="50" class="w-full bg-white text-slate-900 p-2.5 rounded-lg border border-slate-200" style="background-color: #ffffff !important; color: #0f172a !important; border: 1px solid #cbd5e1 !important;" required>
            </label>
        </div>
        <div class="mt-5 flex justify-end gap-2">
            <button type="button" onclick="document.getElementById('edit-name-dialog').close()" class="btn-secondary" style="background-color: #f1f5f9 !important; color: #334155 !important; border: 1px solid #cbd5e1 !important;">Cancel</button>
            <button type="button" onclick="saveEditedName()" class="btn-primary" style="background-color: #2563eb !important;">Save Name</button>
        </div>
    </div>
</dialog>

@if(session('print_invoice'))
<dialog id="print-invoice-dialog" class="backdrop:bg-slate-900/60 backdrop:backdrop-blur-sm bg-transparent w-full max-w-sm mx-auto p-0 rounded-3xl shadow-2xl overflow-hidden transition-all open:animate-in open:fade-in open:zoom-in-95">
    <div class="bg-white">
        <div class="p-6 text-center">
            <div class="w-16 h-16 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="size-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
            </div>
            <h3 class="text-xl font-black text-slate-800 mb-2">Invoice Generated!</h3>
            <p class="text-sm font-bold text-slate-500 mb-6">Print or view the bill now?</p>
            <div class="grid grid-cols-2 gap-3 mb-3">
                <button onclick="openPrint('80mm')" type="button" class="flex-1 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl shadow-lg shadow-indigo-200 transition text-sm">Print 80mm</button>
                <button onclick="openPrint('a5')" type="button" class="flex-1 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl shadow-lg shadow-indigo-200 transition text-sm">Print A5</button>
            </div>
            <div class="flex gap-3">
                <button onclick="document.getElementById('print-invoice-dialog').close()" type="button" class="flex-1 py-3 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl transition text-sm"><span class="block text-[9px]">Esc</span>Close</button>
                <button onclick="openPrint('a4')" type="button" class="flex-1 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl shadow-lg shadow-indigo-200 transition text-sm"><span class="block text-[9px]">Alt+P</span>Print A4</button>
                <a href="{{ route('invoices.public.pdf', ['token' => session('print_invoice'), 'hide_total_balance_due' => 0]) }}" target="_blank" onclick="document.getElementById('print-invoice-dialog').close()" class="flex-1 py-3 bg-red-600 hover:bg-red-700 text-white font-bold rounded-xl transition text-sm flex flex-col items-center justify-center"><span class="block text-[9px]">Alt+D</span>PDF</a>
            </div>
        </div>
    </div>
</dialog>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        document.getElementById('print-invoice-dialog').showModal();
    });
    function openPrint(format) {
        const token = "{{ session('print_invoice') }}";
        const url = `{{ url('invoice') }}/${token}?print=1&format=${format}&hide_total_balance_due=0`;
        window.open(url, '_blank');
        document.getElementById('print-invoice-dialog').close();
    }
</script>
@endif
</div></x-layouts::app>
