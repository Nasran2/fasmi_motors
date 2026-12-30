@php
    $advanceDetails = $sheet->advancesUsed->isNotEmpty()
        ? $sheet->advancesUsed->map(fn ($adv) => [
            'number' => $adv->number,
            'date' => optional($adv->payment_date)->format('d M Y'),
            'note' => $adv->note,
            'amount' => (float) $adv->amount,
        ])
        : collect(data_get($sheet->calculation_snapshot, 'advance_summary.items', []))->map(fn ($adv) => [
            'number' => $adv['number'] ?? 'Advance',
            'date' => !empty($adv['date']) ? \Carbon\Carbon::parse($adv['date'])->format('d M Y') : null,
            'note' => $adv['note'] ?? null,
            'amount' => (float) ($adv['amount'] ?? 0),
        ]);
@endphp
@if($advanceDetails->isNotEmpty() || (! empty($showDeductionRefs) && $sheet->sourceDeductions->isNotEmpty()))
<section class="salary-reference-grid mt-6 grid gap-6 {{ ($advanceDetails->isNotEmpty() && ! empty($showDeductionRefs) && $sheet->sourceDeductions->isNotEmpty()) ? 'md:grid-cols-2' : 'md:grid-cols-1' }} text-sm bg-slate-50 p-4 rounded-2xl border border-slate-200">
    @if($advanceDetails->isNotEmpty())
    <div>
        <h3 class="font-black uppercase text-[10px] text-slate-500 tracking-wider">Advance Payments Given</h3>
        @foreach($advanceDetails as $advance)
            <p class="mt-2 flex justify-between gap-2"><span>{{ $advance['number'] }}@if($advance['date']) <span class="text-slate-400">· {{ $advance['date'] }}</span>@endif @if(!empty($advance['note'])) <span class="text-slate-500">· {{ $advance['note'] }}</span>@endif</span><strong class="text-slate-800 whitespace-nowrap">Rs. {{ number_format($advance['amount'], 2) }}</strong></p>
        @endforeach
    </div>
    @endif
    @if(! empty($showDeductionRefs) && $sheet->sourceDeductions->isNotEmpty())
    <div>
        <h3 class="font-black uppercase text-[10px] text-slate-500 tracking-wider">Deduction References</h3>
        @foreach($sheet->sourceDeductions as $deduction)
            <p class="mt-2 flex justify-between"><span>{{ $deduction->deduction_name }} <span class="text-slate-400">· {{ $deduction->reference_no ?: $deduction->source_type }}</span></span><strong class="text-slate-800">Rs. {{ number_format($deduction->amount, 2) }}</strong></p>
        @endforeach
    </div>
    @endif
</section>
@endif
