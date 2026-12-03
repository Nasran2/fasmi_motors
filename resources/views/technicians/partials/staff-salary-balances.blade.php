<section class="panel border-2 border-red-200 p-5" id="staff-salary-balances">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div><h2 class="text-lg font-black text-red-800">Balance owed to shop</h2><p class="mt-1 text-sm text-slate-500">Separate salary debts, old balances, loans and bike repair dues across all dates. Amounts already recovered are excluded. Drafts are marked as previews.</p></div>
        <strong class="text-2xl font-black text-red-800">Rs. {{ number_format($staffDues['total'], 2) }}</strong>
    </div>
    @if(auth()->user()->canAccess('technician.advances'))<a href="{{ route('technicians.dues.index', ['technician' => $technician->id]) }}" class="btn-secondary mt-3">Add due / Receive payment</a>@endif
    @include('technicians.partials.due-table', ['dueItems' => $staffDues['items']])
</section>
