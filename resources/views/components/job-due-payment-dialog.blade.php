@props(['accounts', 'customerMode' => false, 'selectBills' => false, 'defaultCashReceivingAccount' => ''])
<dialog id="due-payment-dialog" class="m-auto w-[calc(100%-2rem)] max-w-2xl max-h-[90vh] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl" aria-labelledby="due-payment-title">
    <form method="POST" id="due-payment-form" class="p-6" @if($selectBills) x-data="dueBillSelection()" @payment-bills-selected="loadBills($event.detail.bills, $event.detail.hasJob, $event.detail.selection)" @endif>
        @csrf<x-submission-token/>
        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-red-600">Payment Collection</p>
                <h2 class="mt-1 text-xl font-black" id="due-payment-title">Receive Payment</h2>
            </div>
            <button type="button" onclick="document.getElementById('due-payment-dialog').close()" class="btn-secondary" aria-label="Close payment popup">×</button>
        </div>
        @if($selectBills)
        <template x-if="hasJob && hasBalanceSelection"><div>
            <input type="hidden" name="balance_selection_present" value="1">
            <input type="hidden" name="show_previous_balance_on_bill" :value="includePrevious ? 1 : 0">
            <template x-for="id in excludedIds" :key="id"><input type="hidden" name="excluded_balance_invoice_ids[]" :value="id"></template>
        </div></template>
        <div class="mt-4" x-show="hasJob" x-cloak>
            <input type="hidden" name="include_previous_balance" value="0" :disabled="!hasJob">
            <label class="flex items-center gap-2 text-sm font-bold"><input type="checkbox" name="include_previous_balance" value="1" x-model="includePrevious" :disabled="!hasJob" @change="togglePrevious()">Include selected outstanding balances in this payment</label>
        </div>
        <div class="mt-4 rounded-xl border border-slate-200" id="due-payment-bills">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-3">
                <label class="flex items-center gap-2 text-sm font-bold"><input type="checkbox" :checked="bills.length > 0 && selectedBills().length === bills.length" @change="selectAll($event.target.checked)">Select all bills</label>
                <span class="text-sm font-bold"><span x-text="exactAllocation ? 'Allocated payment:' : 'Selected due:'">Selected due:</span> <span id="due-payment-selected-total" x-text="money(selectedTotal())"></span></span>
            </div>
            <div class="max-h-52 overflow-y-auto divide-y divide-slate-100">
                <template x-for="bill in bills" :key="bill.invoice_id">
                    <div class="p-3"><label class="flex cursor-pointer items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <input type="checkbox" name="invoice_ids[]" :value="bill.invoice_id" x-model="selectedIds" :disabled="hasJob && !includePrevious && !bill.is_current" @change="$nextTick(() => updateDue())">
                            <div><span class="block text-sm font-bold" x-text="bill.reference"></span><span class="block text-xs text-slate-500" x-text="(bill.invoice_number !== bill.reference ? bill.invoice_number + ' · ' : '') + bill.date"></span><span class="block text-xs font-semibold" x-text="'Bike: ' + (bill.bike_number || '—')"></span><span class="block text-xs text-slate-500" x-text="bill.status"></span></div>
                        </div>
                        <span class="shrink-0 text-sm font-bold text-red-600" x-text="money(bill.amount)"></span>
                    </label>
                    <label x-show="exactAllocation && isSelected(bill)" x-cloak class="mt-2 block"><span class="label">Pay this bill (LKR)</span><input type="number" min="0" step=".01" :max="bill.amount" :name="'bill_allocations[' + bill.invoice_id + ']'" x-model="billAmounts[bill.invoice_id]" :disabled="!exactAllocation || !isSelected(bill)" @input="$nextTick(() => updateDue())" class="field" placeholder="0.00" :aria-label="'Payment amount for ' + bill.invoice_number"></label>
                    </div>
                </template>
            </div>
        </div>
        <label x-show="hasJob" x-cloak class="mt-3 flex items-start gap-2 text-sm font-bold"><input type="checkbox" x-model="exactAllocation" @change="updateDue()" class="mt-1 size-4 accent-red-600"><span>Choose payment amounts for each bill</span></label>
        <p class="mt-2 text-xs text-slate-500">Without exact amounts, payments cover the oldest selected bill first. If no payment bills are selected, the outstanding balances included on this bill are covered oldest first.</p>
        <p x-show="exactAllocation" x-cloak class="mt-2 text-xs text-slate-500">Enter 0 to skip a bill. Allocations must be covered by the received payment. Only excess cash can be returned as change.</p>
        @endif
        <div class="mt-4 grid items-center gap-4 sm:grid-cols-2">
            <div class="rounded-xl border border-red-100 bg-red-50 p-4">
                <p class="text-xs font-bold text-red-500">Outstanding Due</p>
                <p class="mt-1 text-2xl font-black text-red-700" id="due-payment-outstanding-label" @if($selectBills) x-text="money(selectedBalanceTotal())" @endif>Rs. 0.00</p>
            </div>
            <label class="block"><span class="label">Payment date</span><input type="date" name="paid_at" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="field" required></label>
        </div>
        <p class="mt-3 text-xs text-slate-500">Enter the amount received. You can pay part of the outstanding balance.</p>
        @if($customerMode)<p class="mt-2 text-xs text-slate-500">Payments cover the oldest outstanding balances first, including the opening balance.</p>@endif
        <div class="mt-4"><x-split-payments :accounts="$accounts" :change-total="0" :allow-cash-change="!$customerMode" :default-cash-receiving-account="$defaultCashReceivingAccount" due-preview /></div>
        <details class="mt-4"><summary class="cursor-pointer text-xs font-semibold text-slate-500">Add a note (optional)</summary><label class="mt-2 block"><span class="label">Note</span><textarea name="note" rows="2" maxlength="500" class="field"></textarea></label></details>
        <div class="mt-5 flex justify-end gap-2">
            <button type="button" onclick="document.getElementById('due-payment-dialog').close()" class="btn-secondary">Cancel</button>
            <button class="btn-primary" @if($selectBills) :disabled="!effectiveBills().length" @endif>Save Payment</button>
        </div>
    </form>
</dialog>
<script>
@if($selectBills)
function dueBillSelection() {
    return {
        bills: [], selectedIds: [], excludedIds: [], hasBalanceSelection: false, billAmounts: {}, exactAllocation: false, includePrevious: true, hasJob: false,
        money(value) { return 'Rs. ' + Number(value).toLocaleString('en-LK', {minimumFractionDigits: 2, maximumFractionDigits: 2}); },
        selectedBills() { return this.bills.filter(bill => this.selectedIds.map(Number).includes(Number(bill.invoice_id))); },
        isSelected(bill) { return this.selectedIds.map(Number).includes(Number(bill.invoice_id)); },
        effectiveBills() { return this.selectedBills().length ? this.selectedBills() : this.bills.filter(bill => bill.is_current || ((!this.hasJob || this.includePrevious) && !this.excludedIds.includes(String(bill.invoice_id)))); },
        selectedBalanceTotal() { return Math.round(this.effectiveBills().reduce((total, bill) => total + Number(bill.amount), 0) * 100) / 100; },
        selectedTotal() { return Math.round(this.effectiveBills().reduce((total, bill) => total + Number(this.exactAllocation && this.selectedBills().length ? (this.billAmounts[bill.invoice_id] || 0) : bill.amount), 0) * 100) / 100; },
        loadBills(bills, hasJob = false, selection = null) { this.bills = bills.filter(bill => Number(bill.amount) > 0); this.billAmounts = {}; this.exactAllocation = false; this.hasJob = hasJob; this.hasBalanceSelection = selection !== null; this.includePrevious = selection?.includePrevious ?? true; this.excludedIds = (selection?.excludedIds ?? []).map(String); this.selectedIds = []; this.selectedIds = this.effectiveBills().map(bill => String(bill.invoice_id)); this.updateDue(); },
        selectAll(checked) { this.selectedIds = checked ? this.bills.filter(bill => !this.hasJob || this.includePrevious || bill.is_current).map(bill => String(bill.invoice_id)) : []; this.updateDue(); },
        togglePrevious() { this.selectedIds = this.selectedIds.filter(id => this.bills.find(bill => String(bill.invoice_id) === String(id))?.is_current); if (this.includePrevious) this.selectedIds.push(...this.bills.filter(bill => !bill.is_current && !this.excludedIds.includes(String(bill.invoice_id))).map(bill => String(bill.invoice_id))); this.updateDue(); },
        updateDue() {
            this.$el.closest('form').dispatchEvent(new CustomEvent('payment-due-selected', {bubbles: true, detail: {
                due: this.selectedTotal(), balanceDue: this.selectedBalanceTotal(),
                paid: this.effectiveBills().reduce((total, bill) => total + Number(bill.paid), 0),
                hold: this.effectiveBills().reduce((total, bill) => total + Number(bill.hold), 0)
            }}));
        }
    };
}
@endif
function openDuePaymentModal(button, selection = null) {
    const form = document.getElementById('due-payment-form');
    selection ??= JSON.parse(button.dataset.balanceSelection || 'null');
    const {invoiceId, due, invoiceNumber, paid, hold, customerId, customerName, jobId, jobNumber, bills} = button.dataset;
    form.action = jobId ? @js(url('job-cards')) + '/' + jobId + '/due-payment' : (customerId ? @js(url('customers')) + '/' + customerId + '/payment' : @js(url('customer-dues')) + '/' + invoiceId + '/payment');
    document.getElementById('due-payment-title').textContent = jobId ? 'Pay Due - ' + jobNumber : (customerId ? 'Pay Due - ' + customerName : 'Pay Bill ' + invoiceNumber);
    document.getElementById('due-payment-outstanding-label').textContent = 'Rs. ' + Number(due).toLocaleString('en-LK', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    form.elements.namedItem('paid_at').value = @js(today()->toDateString());
    form.elements.namedItem('note').value = '';
    form.dispatchEvent(new CustomEvent('payment-due-selected', {bubbles: true, detail: {due: Number(due), paid: Number(paid), hold: Number(hold), reset: true}}));
    @if($selectBills)
    form.dispatchEvent(new CustomEvent('payment-bills-selected', {detail: {bills: jobId ? JSON.parse(bills) : [{invoice_id:Number(invoiceId), invoice_number:invoiceNumber, reference:invoiceNumber, date:'', amount:Number(due), paid:Number(paid), hold:Number(hold), status:'', is_current:true}], hasJob:Boolean(jobId), selection}}));
    @endif
    document.getElementById('due-payment-dialog').showModal();
}
</script>
