<section class="panel border-2 border-red-200 p-5" id="staff-salary-balances">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div><h2 class="text-lg font-black text-red-800">Balance owed to shop</h2><p class="mt-1 text-sm text-slate-500">Outstanding salary debts and old balances across all months, including saved drafts. Amounts already recovered are excluded.</p></div>
        <strong class="text-2xl font-black text-red-800">Rs. {{ number_format($staffBalances['total'], 2) }}</strong>
    </div>
    @if($staffBalances['confirmed']->isNotEmpty() || $staffBalances['drafts']->isNotEmpty())
    <div class="mt-4 overflow-x-auto"><table class="data-table"><thead><tr><th>Debt / paysheet</th><th>Available from</th><th>Original amount</th><th>Recovered</th><th>Still owed</th></tr></thead><tbody>
        @foreach($staffBalances['confirmed'] as $debt)
        <tr><td>{{ $debt->deduction_name }}@if($debt->source_type === 'salary_shortfall')<a class="block font-bold text-blue-700 underline" href="{{ route('technicians.salaries.show', $debt->source_id) }}">View source paysheet</a>@endif</td><td>{{ $debt->deduction_date->format('d M Y') }}</td><td>{{ number_format($debt->amount, 2) }}</td><td>{{ number_format($debt->recovered_amount, 2) }}</td><td class="font-bold text-red-700">{{ number_format($debt->amount - $debt->recovered_amount, 2) }}</td></tr>
        @endforeach
        @foreach($staffBalances['drafts'] as $draft)
        <tr><td><a class="font-bold text-blue-700 underline" href="{{ route('technicians.salaries.show', $draft) }}">{{ $draft->number }} · Draft</a></td><td>{{ $draft->period_end->copy()->addDay()->format('d M Y') }}</td><td>{{ number_format($draft->salary_shortfall, 2) }}</td><td>0.00</td><td class="font-bold text-red-700">{{ number_format($draft->salary_shortfall, 2) }}</td></tr>
        @endforeach
    </tbody></table></div>
    @else
    <p class="mt-3 text-sm text-slate-500">No outstanding salary or old-balance debt.</p>
    @endif
</section>
