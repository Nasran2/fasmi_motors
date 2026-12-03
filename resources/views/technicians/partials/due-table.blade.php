<div class="mt-4 overflow-x-auto"><table class="data-table"><thead><tr><th>Debt / paysheet</th><th>Date</th><th>Original amount</th><th>Recovered</th><th>Still owed</th></tr></thead><tbody>
    @forelse($dueItems as $item)
    <tr><td><b>{{ $item['label'] }}</b><span class="block text-xs text-slate-500">{{ $item['type'] }} · {{ $item['reference'] }}</span>@if($item['url'])<a href="{{ $item['url'] }}" class="block text-xs font-bold text-blue-700 underline">{{ $item['kind'] === 'invoice' ? 'View repair bill' : 'View source paysheet' }}</a>@endif @if($item['note'])<span class="block text-xs text-slate-500">{{ $item['note'] }}</span>@endif
    @if($item['kind'] === 'debt' && in_array($item['type'], \App\Services\StaffDueService::TYPES, true) && $item['recovered'] == 0 && auth()->user()->canAccess('technician.advances'))
    <form method="POST" action="{{ route('technicians.dues.cancel', $item['id']) }}" onsubmit="return confirm('Cancel this unrecovered due?');">@csrf@method('DELETE')<x-submission-token/><button class="text-xs font-bold text-red-700">Cancel due</button></form>
    @endif</td><td>{{ $item['date'] ? \Carbon\Carbon::parse($item['date'])->format('d M Y') : '—' }}</td><td>{{ number_format($item['original'],2) }}</td><td>{{ number_format($item['recovered'],2) }}</td><td class="font-bold text-red-700">{{ number_format($item['remaining'],2) }}</td></tr>
    @empty<tr><td colspan="5" class="text-center text-slate-500">No outstanding staff dues.</td></tr>@endforelse
</tbody></table></div>
