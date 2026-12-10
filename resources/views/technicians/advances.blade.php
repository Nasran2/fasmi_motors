<x-layouts::app title="Advance Payments">
<div class="space-y-5">
    <div class="flex flex-wrap justify-between gap-3">
        <div>
            <p class="text-xs font-extrabold uppercase tracking-[.18em] text-red-600">Staff / Payroll</p>
            <h1 class="page-title">Advance Payments</h1>
            <p class="page-subtitle">Record daily, weekly, or monthly advances given to staff</p>
        </div>
        <a href="{{ route('technicians.dues.index') }}" class="btn-secondary">Staff dues / Loans</a>
        <a href="#advance-form" class="btn-primary">＋ Add Advance</a>
    </div>
    <x-flash/>
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([['Today Advances','Rs. '.number_format($stats['today'],2)],['This Month','Rs. '.number_format($stats['month'],2)],['Pending Deductions','Rs. '.number_format($stats['pending'],2)],['Advance Balance','Rs. '.number_format($stats['balance'],2)]] as [$label,$value])
            <article data-print-summary class="panel !p-4"><p class="text-xs font-bold text-slate-500">{{ $label }}</p><p class="mt-2 text-xl font-black">{{ $value }}</p></article>
        @endforeach
    </div>
    <form id="advance-form" method="POST" action="{{ route('technicians.advances.store') }}" class="panel">
        @csrf
        <x-submission-token/>
        <h2 class="text-lg font-extrabold">Add Advance Payment</h2>
        @include('technicians._advance-fields', ['formAdvance' => null, 'retainInput' => !old('_editing_advance_id'), 'gridColumns' => 'xl:grid-cols-4'])
        <div class="mt-4 flex justify-end"><button class="btn-primary">Record Advance</button></div>
    </form>
    <div class="table-wrap">
        <table class="data-table min-w-[1100px]">
            <thead><tr><th>Advance No</th><th>Staff</th><th>Date</th><th>Advance / Dues / Paid</th><th>Account</th><th>Method</th><th>Deduct Month</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
                @forelse($advances as $advance)
                    @php
                        $dueRecovery = app(\App\Services\StaffDueService::class)->advanceSettlement($advance);
                    @endphp
                    <tr>
                        <td class="font-black text-red-600">{{ $advance->number }}</td>
                        <td>{{ $advance->technician?->name ?? 'Former staff' }}</td>
                        <td>{{ $advance->payment_date->format('d M Y') }}</td>
                        <td>Advance: Rs. {{ number_format($advance->amount,2) }}<span class="block text-xs text-red-700">Dues deducted: Rs. {{ number_format($advance->due_recovered_amount,2) }}</span><b class="block text-emerald-700">Given: Rs. {{ number_format($advance->net_amount,2) }}</b>@if($dueRecovery)<details class="mt-2 text-xs"><summary class="cursor-pointer font-bold text-blue-700">Due breakdown</summary>@foreach($dueRecovery->allocations as $item)<p class="mt-2">{{ $item['label'] }} · {{ $item['date'] }}<span class="block">Deducted Rs. {{ number_format($item['amount'],2) }} · Due after advance Rs. {{ number_format($item['after'],2) }}</span></p>@endforeach</details>@endif</td>
                        <td>{{ $advance->account?->name ?? 'Unavailable account' }}@if($advance->payment_date->toDateString() >= \App\Models\TechnicianAdvance::ACCOUNT_DEBIT_RULE_START)<b class="block text-red-700">Account deduction: Rs. {{ number_format($advance->account_debit_amount, 2) }}</b><span class="block text-xs text-slate-500">{{ $advance->account_debit_mode === 'full' ? 'Full advance' : 'Payment given only' }}</span>@endif</td>
                        <td>{{ $advance->payment_method }}</td>
                        <td>{{ $advance->deduct_month->format('M Y') }}</td>
                        <td>{{ $advance->status }}</td>
                        <td>
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button" data-print-title="Staff Advance Receipt" onclick="window.workshopPrint(event)" class="btn-secondary !px-3 !py-2">Receipt</button>
                                @if(auth()->user()->canAccess('technician.advances'))
                                    @if($advance->status === 'Pending Deduction' && $advance->salary_sheet_id === null)
                                        @php
                                            $editDetails = [
                                                'id' => $advance->id, 'number' => $advance->number,
                                                'update_url' => route('technicians.advances.update', $advance),
                                                'technician_id' => $advance->technician_id, 'staff_name' => $advance->technician?->name ?? 'Former staff',
                                                'account_id' => $advance->account_id, 'account_name' => $advance->account?->name ?? 'Unavailable account',
                                                'payment_date' => $advance->payment_date->toDateString(),
                                                'account_debit_mode' => $advance->account_debit_mode ?? ($advance->payment_date->toDateString() >= \App\Models\TechnicianAdvance::ACCOUNT_DEBIT_RULE_START ? 'full' : 'net'),
                                                'due_allocations' => app(\App\Services\StaffDueService::class)->choices($advance), 'funding' => $advance->funding_allocations, 'amount' => $advance->amount, 'payment_method' => $advance->payment_method,
                                                'deduct_month' => $advance->deduct_month->format('Y-m'), 'note' => $advance->note,
                                            ];
                                        @endphp
                                        <button type="button" data-edit-advance="{{ json_encode($editDetails) }}" class="btn-secondary !px-3 !py-2" aria-label="Edit advance {{ $advance->number }}" aria-haspopup="dialog" aria-controls="edit-advance-dialog">Edit</button>
                                        <form method="POST" action="{{ route('technicians.advances.destroy', $advance) }}" onsubmit="return confirm('Delete this advance payment? Its account entries will be reversed and the salary deduction removed.');">
                                            @csrf
                                            @method('DELETE')
                                            <x-submission-token/>
                                            <button type="submit" class="btn-secondary !px-3 !py-2 !text-red-600" aria-label="Delete advance {{ $advance->number }}">Delete</button>
                                        </form>
                                    @else
                                        <span class="text-xs text-slate-500">Reopen salary sheet to edit or delete</span>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="py-12 text-center text-slate-400">No advances have been recorded. New advances automatically update the selected account ledger.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="border-t p-4">{{ $advances->links() }}</div>
    </div>
</div>
@if(auth()->user()->canAccess('technician.advances'))
    <dialog id="edit-advance-dialog" aria-labelledby="edit-advance-title" class="m-auto w-[calc(100%-2rem)] max-w-3xl rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl backdrop:bg-slate-900/60" style="max-height:90vh;overflow-y:auto" @if($editingAdvance) data-open-on-load @endif>
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 id="edit-advance-title" class="text-lg font-extrabold">Edit Advance Payment</h2>
                <p id="edit-advance-number" class="mt-1 text-sm font-bold text-slate-500">{{ $editingAdvance?->number }}</p>
            </div>
            <button type="button" data-close-advance class="btn-secondary !px-3" aria-label="Close edit advance">✕</button>
        </div>
        @if($editingAdvance && $errors->any())
            <div role="alert" class="mt-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                <strong>Please correct the following:</strong>
                <ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <form id="edit-advance-form" method="POST" action="{{ $editingAdvance ? route('technicians.advances.update', $editingAdvance) : '' }}">
            @csrf
            @method('PUT')
            <x-submission-token/>
            <input type="hidden" name="_editing_advance_id" value="{{ $editingAdvance?->id }}">
            @include('technicians._advance-fields', ['formAdvance' => $editingAdvance, 'retainInput' => $editingAdvance && old('_editing_advance_id') == $editingAdvance->id, 'gridColumns' => '', 'isAdvanceEdit' => true])
            <div class="mt-6 flex justify-end gap-3">
                <button type="button" data-close-advance class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary">Save Changes</button>
            </div>
        </form>
    </dialog>
    <script>
    (() => {
        const dialog = document.getElementById('edit-advance-dialog');
        const form = document.getElementById('edit-advance-form');
        const ensureOption = (name, value, label) => {
            const select = form.elements.namedItem(name);
            if (!Array.from(select.options).some(option => option.value === String(value))) {
                select.add(new Option(label, value));
            }
        };
        document.querySelectorAll('[data-edit-advance]').forEach(button => {
            button.addEventListener('click', () => {
                const data = JSON.parse(button.dataset.editAdvance);
                form.reset();
                dialog.querySelector('[role="alert"]')?.remove();
                form.action = data.update_url;
                form.elements.namedItem('_editing_advance_id').value = data.id;
                document.getElementById('edit-advance-number').textContent = data.number;
                ensureOption('technician_id', data.technician_id, data.staff_name);

                ensureOption('payment_method', data.payment_method, data.payment_method);
                for (const name of ['technician_id', 'payment_date', 'amount', 'account_id', 'payment_method', 'deduct_month', 'note']) {
                    form.elements.namedItem(name).value = data[name] ?? '';
                }
                form.elements.namedItem('account_debit_mode').value = data.account_debit_mode;
                form.querySelector('[data-advance-account-mode]').dataset.originalDate = data.payment_date;
                form.dispatchEvent(new CustomEvent('staff-due-reset', {detail: {choices:data.due_allocations, advanceId:data.id}}));
                form.querySelector('[data-outgoing-funding]').dispatchEvent(new CustomEvent('funding-reset', {detail: data.funding}));
                dialog.showModal();
                form.elements.namedItem('technician_id').focus();
            });
        });
        dialog.querySelectorAll('[data-close-advance]').forEach(button => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const bounds = dialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
        });
        if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
    })();
    </script>
@endif
</x-layouts::app>
