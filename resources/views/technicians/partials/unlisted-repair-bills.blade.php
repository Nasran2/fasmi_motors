@if(!empty($unlistedRepairBills))
<section class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm">
    <h3 class="font-black text-amber-950">Additional unpaid bills · not included in this draft</h3>
    <p class="mt-2 text-amber-900">These bills still have a balance due. <a class="font-bold underline" href="{{ route('technicians.salaries.show', $sheet) }}#refresh-salary-calculation">Recalculate Paysheet</a> to include them in this draft and choose their salary deductions. The saved salary amounts below are unchanged.</p>
    <table class="mt-3 w-full text-left text-xs"><thead><tr><th class="py-2">Bill number</th><th>Job / bike</th><th class="text-right">Bill due · LKR</th></tr></thead><tbody>
        @foreach($unlistedRepairBills as $bill)
        <tr class="border-t border-amber-200"><td class="py-2 font-bold">{{ $bill['invoice_number'] ?? $bill['reference_no'] }}</td><td>{{ $bill['job_number'] ?? '' }} · {{ $bill['bike_number'] ?? 'Staff bike' }}</td><td class="text-right font-bold">{{ number_format($bill['remaining_balance'], 2) }}</td></tr>
        @endforeach
    </tbody></table>
</section>
@endif
