<div class="cards">
@foreach($snapshot['sections'] as $key => $section)
  <details class="card {{ $key === 'job_payments' || $key === 'low_stock' ? 'wide' : '' }}" id="section-{{ $key }}" @if($key === 'low_stock') open @endif>
    <summary>
      <span class="label">{{ $section['label'] }}</span>
      <span class="value">@if($section['money'])<span class="currency">Rs.</span> @endif{{ number_format($section['total'], $section['money'] ? 2 : 0) }}</span>
      <p class="hint">{{ $key === 'low_stock' ? 'Stock at report generation · first 10 shown' : 'Tap to view details' }}</p>
    </summary>
    @if($key === 'job_payments')
    <div class="allocation" aria-label="Job receipt allocation">
      <div><span>Main share</span><strong>Rs. {{ number_format($snapshot['job_allocation']['main'], 2) }}</strong></div>
      <div><span>Spare Parts share</span><strong>Rs. {{ number_format($snapshot['job_allocation']['spare_parts'], 2) }}</strong></div>
      @if(($snapshot['job_allocation']['bank'] ?? 0) > 0)<div><span>Direct to Bank</span><strong>Rs. {{ number_format($snapshot['job_allocation']['bank'], 2) }}</strong></div>@endif
      <div><span>Washing share</span><strong>Rs. {{ number_format($snapshot['job_allocation']['washing'], 2) }}</strong></div>
    </div>
    @endif
    <div class="detail-list">
      @forelse($section['rows'] as $row)
      <div class="row" @if($loop->index >= 10) hidden @endif>
        <div class="row-title"><span>{{ $row['title'] }}</span>
          @if(isset($row['amount']))<span class="amount">Rs. {{ number_format($row['amount'], 2) }}</span>@endif
          @if(isset($row['quantity']))<span class="amount">{{ number_format($row['quantity'], 0) }} left</span>@endif
        </div>
        <small>{{ $row['subtitle'] }}@if(isset($row['minimum'])) · Minimum {{ number_format($row['minimum'], 0) }}@endif</small>
        @if(isset($row['main']))<small>Main: Rs. {{ number_format($row['main'], 2) }} · Spare Parts: Rs. {{ number_format($row['spare_parts'], 2) }}@if(($row['bank'] ?? 0) > 0) · Bank: Rs. {{ number_format($row['bank'], 2) }}@endif@if($row['washing']) · Washing: Rs. {{ number_format($row['washing'], 2) }}@endif</small>@endif
      </div>
      @empty
      <p class="empty">No {{ strtolower($section['label']) }} to show.</p>
      @endforelse
      @if(count($section['rows']) > 10)<button type="button" class="more" data-more>See more ({{ count($section['rows']) - 10 }} remaining)</button>@endif
    </div>
  </details>
@endforeach
</div>
<p class="note">Parts-only sales use the bill date and include unpaid sales. Job payments show money received on the selected date, excluding salary deductions and previously received advances. The split shows the receipt's Main, Spare Parts and Washing shares; bank routing can differ. Customer advances appear separately and are counted once. Waiting bikes, unfinished jobs and stock reflect the time this report was generated.</p>
<script>
document.querySelectorAll('[data-more]').forEach(button => button.addEventListener('click', () => {
  const rows = [...button.parentElement.querySelectorAll('.row[hidden]')];
  rows.slice(0, 10).forEach(row => row.hidden = false);
  const remaining = rows.length - Math.min(rows.length, 10);
  button.textContent = `See more (${remaining} remaining)`;
  button.hidden = remaining === 0;
}));
</script>
