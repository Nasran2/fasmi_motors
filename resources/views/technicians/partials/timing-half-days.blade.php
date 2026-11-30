@php
    $timingPenalties = collect(data_get($sheet->calculation_snapshot, 'attendance_summary.timing_half_day_penalties', []));
    $timingOccurrences = data_get($sheet->calculation_snapshot, 'attendance_summary.timing_occurrences', []);
    $lateOccurrences = collect($timingOccurrences['late'] ?? []);
    $earlyOccurrences = collect($timingOccurrences['early'] ?? []);
    $latePenalties = $timingPenalties->where('kind', 'late')->values();
    $earlyPenalties = $timingPenalties->where('kind', 'early')->values();
    $lateTotal = (int) ($lateOccurrences->count() ?: ($sheet->late_days ?? 0));
    $earlyTotal = (int) ($earlyOccurrences->count() ?: ($sheet->early_leave_days ?? 0));
    $lateHalfCount = (int) data_get($sheet->calculation_snapshot, 'attendance_summary.late_half_day_count', $latePenalties->count());
    $earlyHalfCount = (int) data_get($sheet->calculation_snapshot, 'attendance_summary.early_half_day_count', $earlyPenalties->count());
    $lateHalfAmount = (float) data_get($sheet->calculation_snapshot, 'attendance_summary.late_half_day_amount', $latePenalties->sum('amount'));
    $earlyHalfAmount = (float) data_get($sheet->calculation_snapshot, 'attendance_summary.early_half_day_amount', $earlyPenalties->sum('amount'));
    $lateFeeAmount = (float) $sheet->late_deduction;
    $earlyFeeAmount = (float) $sheet->early_leave_deduction;
@endphp

@if($lateTotal > 0 || $earlyTotal > 0 || $timingPenalties->isNotEmpty() || $lateFeeAmount > 0 || $earlyFeeAmount > 0)
<section class="mt-4 rounded-xl border border-amber-200 bg-amber-50/70 p-4 no-print print:hidden">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <p class="text-[10px] font-black uppercase tracking-wider text-amber-800">Office Reference Only · Not Printed on Slip</p>
            <h2 class="text-sm font-black text-slate-900">Late Coming &amp; Early Leave Breakdown</h2>
        </div>
    </div>

    <div class="mt-3 grid gap-3 sm:grid-cols-2">
        {{-- Late Coming Card --}}
        <div class="rounded-xl border border-slate-200 bg-white p-3 space-y-2">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <p class="text-xs font-black uppercase tracking-wider text-slate-500">Late Coming</p>
                    <p class="mt-1 text-sm font-bold text-slate-900">
                        Total: {{ $lateTotal }}
                        <span class="mx-1 text-slate-300">·</span>
                        Converted to Half Day: <span class="text-red-700">{{ $lateHalfCount }}</span>
                        @if($lateHalfCount > 0)
                            <span class="text-xs font-semibold text-slate-500">({{ number_format($lateHalfCount * 0.5, 1) }} day · Rs. {{ number_format($lateHalfAmount, 2) }})</span>
                        @endif
                    </p>
                    <p class="text-xs text-slate-600">Remaining late fee: <strong>Rs. {{ number_format($lateFeeAmount, 2) }}</strong></p>
                </div>
                @if($lateOccurrences->isNotEmpty() || $latePenalties->isNotEmpty())
                <button type="button"
                        onclick="const d = document.getElementById('late-timing-details-{{ $sheet->id }}'); d.hidden = !d.hidden; this.textContent = d.hidden ? 'View Details' : 'Hide Details';"
                        class="shrink-0 rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100">
                    View Details
                </button>
                @endif
            </div>

            <div id="late-timing-details-{{ $sheet->id }}" hidden class="border-t border-slate-100 pt-2 space-y-1.5 text-xs">
                @forelse($lateOccurrences as $item)
                    <div class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-2.5 py-1.5">
                        <div>
                            <span class="font-bold text-slate-800">{{ \Carbon\Carbon::parse($item['date'])->format('d M Y') }}</span>
                            @if(!empty($item['time']))
                                <span class="text-slate-500">· In {{ \Carbon\Carbon::parse($item['time'])->format('h:i A') }}</span>
                            @endif
                            @if(!empty($item['converted_to_half_day']))
                                <span class="ml-1 inline-block rounded bg-red-100 px-1.5 py-0.5 text-[10px] font-bold text-red-700">{{ $item['penalty_label'] ?? 'Converted to half day' }}</span>
                            @elseif(isset($item['counts_toward_half_day']) && ! $item['counts_toward_half_day'])
                                <span class="ml-1 inline-block rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">Flat fee only (within 1h threshold)</span>
                            @else
                                <span class="ml-1 inline-block rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-800">Fee charged</span>
                            @endif
                        </div>
                        <span class="font-bold {{ !empty($item['converted_to_half_day']) ? 'line-through text-slate-400' : 'text-slate-800' }}">Rs. {{ number_format((float) $item['amount'], 2) }}</span>
                    </div>
                @empty
                    @foreach($latePenalties as $penalty)
                        <div class="flex items-center justify-between gap-2 rounded-lg bg-red-50 px-2.5 py-1.5">
                            <span>{{ \Carbon\Carbon::parse($penalty['date'])->format('d M Y') }} · {{ $penalty['description'] }} · Half day (0.5)</span>
                            <strong>Rs. {{ number_format($penalty['amount'], 2) }}</strong>
                        </div>
                    @endforeach
                @endforelse
            </div>
        </div>

        {{-- Early Leave Card --}}
        <div class="rounded-xl border border-slate-200 bg-white p-3 space-y-2">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <p class="text-xs font-black uppercase tracking-wider text-slate-500">Early Leave</p>
                    <p class="mt-1 text-sm font-bold text-slate-900">
                        Total: {{ $earlyTotal }}
                        <span class="mx-1 text-slate-300">·</span>
                        Converted to Half Day: <span class="text-red-700">{{ $earlyHalfCount }}</span>
                        @if($earlyHalfCount > 0)
                            <span class="text-xs font-semibold text-slate-500">({{ number_format($earlyHalfCount * 0.5, 1) }} day · Rs. {{ number_format($earlyHalfAmount, 2) }})</span>
                        @endif
                    </p>
                    <p class="text-xs text-slate-600">Remaining early leave fee: <strong>Rs. {{ number_format($earlyFeeAmount, 2) }}</strong></p>
                </div>
                @if($earlyOccurrences->isNotEmpty() || $earlyPenalties->isNotEmpty())
                <button type="button"
                        onclick="const d = document.getElementById('early-timing-details-{{ $sheet->id }}'); d.hidden = !d.hidden; this.textContent = d.hidden ? 'View Details' : 'Hide Details';"
                        class="shrink-0 rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100">
                    View Details
                </button>
                @endif
            </div>

            <div id="early-timing-details-{{ $sheet->id }}" hidden class="border-t border-slate-100 pt-2 space-y-1.5 text-xs">
                @forelse($earlyOccurrences as $item)
                    <div class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-2.5 py-1.5">
                        <div>
                            <span class="font-bold text-slate-800">{{ \Carbon\Carbon::parse($item['date'])->format('d M Y') }}</span>
                            @if(!empty($item['time']))
                                <span class="text-slate-500">· Out {{ \Carbon\Carbon::parse($item['time'])->format('h:i A') }}</span>
                            @endif
                            @if(!empty($item['converted_to_half_day']))
                                <span class="ml-1 inline-block rounded bg-red-100 px-1.5 py-0.5 text-[10px] font-bold text-red-700">{{ $item['penalty_label'] ?? 'Converted to half day' }}</span>
                            @elseif(isset($item['counts_toward_half_day']) && ! $item['counts_toward_half_day'])
                                <span class="ml-1 inline-block rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">Flat fee only (within 1h threshold)</span>
                            @else
                                <span class="ml-1 inline-block rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-800">Fee charged</span>
                            @endif
                        </div>
                        <span class="font-bold {{ !empty($item['converted_to_half_day']) ? 'line-through text-slate-400' : 'text-slate-800' }}">Rs. {{ number_format((float) $item['amount'], 2) }}</span>
                    </div>
                @empty
                    @foreach($earlyPenalties as $penalty)
                        <div class="flex items-center justify-between gap-2 rounded-lg bg-red-50 px-2.5 py-1.5">
                            <span>{{ \Carbon\Carbon::parse($penalty['date'])->format('d M Y') }} · {{ $penalty['description'] }} · Half day (0.5)</span>
                            <strong>Rs. {{ number_format($penalty['amount'], 2) }}</strong>
                        </div>
                    @endforeach
                @endforelse
            </div>
        </div>
    </div>

    @if($timingPenalties->isNotEmpty())
        <div class="mt-3 rounded-lg border border-amber-200 bg-white/80 p-2.5 text-xs text-slate-600">
            <span class="font-bold text-slate-800">Converted Half-Day Sets:</span>
            @foreach($timingPenalties as $penalty)
                <span class="ml-2 inline-block">{{ \Carbon\Carbon::parse($penalty['date'])->format('d M Y') }} · {{ $penalty['description'] }} (Rs. {{ number_format($penalty['amount'], 2) }}@if(isset($penalty['waived_fees'])), removed Rs. {{ number_format($penalty['waived_fees'], 2) }}@endif)</span>
            @endforeach
        </div>
    @endif
</section>
@endif
