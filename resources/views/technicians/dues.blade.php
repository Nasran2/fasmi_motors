<x-layouts::app title="Staff Dues & Loans">
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-wider text-red-600">Staff / Payroll</p><h1 class="page-title">Staff Dues & Loans</h1><p class="page-subtitle">Keep each dated due separate and recover the amount you choose.</p></div><a href="{{ route('technicians.advances', ['technician' => $technician?->id]) }}" class="btn-primary">Give advance</a></div>
    <x-flash/>
    <form class="panel flex flex-wrap items-end gap-3"><label class="min-w-0 flex-1"><span class="label">Staff member</span><select name="technician" class="field" required><option value="">Select staff</option>@foreach($technicians as $staff)<option value="{{ $staff->id }}" @selected($technician?->id === $staff->id)>{{ $staff->name }} · {{ $staff->phone }}</option>@endforeach</select></label><button class="btn-secondary">View dues</button></form>
    @if($technician)
    <section class="panel"><div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-xl font-black">{{ $technician->name }}</h2><a href="{{ route('technicians.history', ['technician' => $technician->id]) }}" class="text-sm font-bold text-blue-700 underline">View staff history</a></div><div class="text-right"><span class="block text-sm text-slate-500">Total due to shop</span><strong class="text-2xl text-red-700">Rs. {{ number_format($dues['total'], 2) }}</strong></div></div>
        @include('technicians.partials.due-table', ['dueItems' => $dues['items']])
    </section>
    <div class="grid items-start gap-5 xl:grid-cols-2">
        <form method="POST" action="{{ route('technicians.dues.store') }}" class="panel space-y-4">@csrf<x-submission-token/>
            <input type="hidden" name="technician_id" value="{{ $technician->id }}">
            <div><h2 class="text-lg font-bold">Add a separate due</h2><p class="mt-1 text-xs text-slate-500">Bike repair bills appear automatically. Record other amounts already owed here. Use “Give advance” when paying staff now.</p></div>
            <div class="grid gap-3 sm:grid-cols-2"><label><span class="label">Type</span><select name="source_type" class="field">@foreach(\App\Services\StaffDueService::TYPES as $value => $label)<option value="{{ $value }}" @selected(old('source_type') === $value)>{{ $label }}</option>@endforeach</select></label><label><span class="label">Due date</span><input type="date" name="deduction_date" value="{{ old('deduction_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="field" required></label></div>
            <label class="block"><span class="label">Description</span><input name="deduction_name" maxlength="150" value="{{ old('deduction_name') }}" class="field" placeholder="e.g. November loan or spare parts taken" required></label>
            <label class="block"><span class="label">Amount owed (LKR)</span><input name="amount" type="number" min=".01" step=".01" value="{{ old('amount') }}" class="field" required></label>
            <label class="block"><span class="label">Bill / Reference (optional)</span><input name="reference_no" maxlength="100" value="{{ old('reference_no') }}" class="field"></label>
            <label class="block"><span class="label">Note (optional)</span><textarea name="reason" maxlength="1000" class="field">{{ old('reason') }}</textarea></label>
            <button class="btn-primary">Add due</button>
        </form>
        <form method="POST" action="{{ route('technicians.dues.collect') }}" class="panel space-y-4">@csrf<x-submission-token/>
            <h2 class="text-lg font-bold">Receive a due payment</h2><input type="hidden" name="technician_id" value="{{ $technician->id }}">
            <label class="block"><span class="label">Payment received on</span><input type="date" name="payment_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="field" required></label>
            @include('technicians.partials.due-allocation', ['dueMode' => 'collection', 'dueChoices' => old('due_allocations', [])])
            <div class="grid gap-3 sm:grid-cols-2"><label><span class="label">Method</span><select name="payment_method" class="field"><option>Cash</option><option>Bank Transfer</option></select></label><label><span class="label">Received into</span><select name="account_id" class="field" required>@foreach($accounts as $account)<option value="{{ $account->id }}">{{ $account->name }}</option>@endforeach</select></label></div>
            <label class="block"><span class="label">Note (optional)</span><input name="note" maxlength="1000" class="field"></label><button class="btn-primary">Record payment received</button>
        </form>
    </div>
    <section class="panel"><h2 class="mb-3 text-lg font-bold">Dated payments & advance deductions</h2><div class="space-y-3">
        @forelse($settlements as $entry)
        <article class="rounded-xl border border-slate-200 p-4"><div class="flex flex-wrap justify-between gap-2"><div><b>{{ $entry->payment_date->format('d M Y') }} · {{ $entry->mode }}</b><span class="block text-xs text-slate-500">{{ $entry->number }} · {{ $entry->status }}</span></div><b>Rs. {{ number_format($entry->amount,2) }}</b></div>
            @foreach($entry->allocations as $allocation)<p class="mt-2 text-sm">{{ $allocation['label'] }} · {{ $allocation['date'] }} · {{ $allocation['reference'] }}<span class="block text-xs text-slate-500">Recovered Rs. {{ number_format($allocation['amount'],2) }} · Due after this payment Rs. {{ number_format($allocation['after'],2) }}</span></p>@endforeach
            @if($entry->status === 'Active' && !$entry->technician_advance_id)<form method="POST" action="{{ route('technicians.dues.reverse', $entry) }}" onsubmit="return confirm('Reverse this repayment and restore these dues?');" class="mt-3">@csrf@method('DELETE')<x-submission-token/><button class="text-xs font-bold text-red-700">Reverse repayment</button></form>@elseif($entry->technician_advance_id)<a class="mt-3 inline-block text-xs font-bold text-blue-700 underline" href="{{ route('technicians.advances.edit', $entry->technician_advance_id) }}">View originating advance</a>@endif
        </article>
        @empty<p class="text-sm text-slate-500">No due repayments or advance deductions recorded.</p>@endforelse
    </div><div class="mt-4">{{ $settlements->links() }}</div></section>
    @endif
</div>
</x-layouts::app>
