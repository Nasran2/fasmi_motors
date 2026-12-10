@php
  // Put the day's receipts first while respecting the enabled sections in saved reports.
  $displaySections = array_replace(array_intersect_key($snapshot['sections'], ['job_payments' => true]), $snapshot['sections']);
@endphp
<div class="overview-heading"><h2>Daily overview</h2><p>Tap a card to explore</p></div>
<div class="cards">
@foreach($displaySections as $key => $section)
  @php
    $rowCount = count($section['rows']);
    $initialCount = min(10, $rowCount);
  @endphp
  <details class="card {{ in_array($key, ['job_payments', 'low_stock']) ? 'wide' : '' }}" id="section-{{ $key }}" data-section="{{ $key }}" @if($key === 'low_stock') open @endif>
    <summary>
      <span class="metric-top">
        <span class="metric-icon">@include('owner-summary.icon', ['name' => $key])</span>
        <span class="label">{{ $section['label'] }}</span>
      </span>
      <span class="value">@if($section['money'])<span class="currency">LKR</span>@endif<span class="number">{{ number_format($section['total'], $section['money'] ? 2 : 0) }}</span></span>
      @if($key === 'job_payments')
        @php
          $accountShares = ['main' => 'Main Account', 'spare_parts' => 'Spare Parts'];
          foreach (['bank' => 'Direct to Bank', 'washing' => 'Washing'] as $account => $label) {
              if (($snapshot['job_allocation'][$account] ?? 0) > 0) $accountShares[$account] = $label;
          }
        @endphp
        <span class="allocation" style="--account-count:{{ count($accountShares) }}" aria-label="Job receipt allocation">
          @foreach($accountShares as $account => $label)
          <span class="account-share {{ $account }}"><span class="account-label">{{ $label }}</span><strong><small>Rs.</small> {{ number_format($snapshot['job_allocation'][$account] ?? 0, 2) }}</strong></span>
          @endforeach
        </span>
      @endif
      <span class="metric-footer">
        <span class="record-count">{{ number_format($rowCount) }} {{ $key === 'low_stock' ? ($rowCount === 1 ? 'part' : 'parts') : ($rowCount === 1 ? 'record' : 'records') }}</span>
        <span class="hint">View details</span>
      </span>
      <span class="chevron">@include('owner-summary.icon', ['name' => 'chevron'])</span>
    </summary>
    <div class="detail-list" id="rows-{{ $key }}">
      @if($rowCount)
      <div class="list-heading"><strong>{{ $key === 'low_stock' ? 'Parts that need attention' : 'Detailed breakdown' }}</strong><span data-list-count role="status" aria-live="polite">Showing {{ $initialCount }} of {{ $rowCount }}</span></div>
      @endif
      @forelse($section['rows'] as $row)
      <div class="row" @if($loop->index >= 10) hidden @endif>
        <div class="row-title"><span>{{ $row['title'] }}</span>
          @if(isset($row['amount']))<span class="amount">Rs. {{ number_format($row['amount'], 2) }}</span>@endif
          @if(isset($row['quantity']))<span class="stock-level {{ $row['quantity'] <= 0 ? 'zero' : '' }}">{{ $row['quantity'] <= 0 ? 'Out of stock' : number_format($row['quantity'], fmod((float) $row['quantity'], 1) == 0 ? 0 : 2).' left' }}</span>@endif
        </div>
        <small>{{ $row['subtitle'] }}@if(isset($row['minimum'])) · Minimum {{ number_format($row['minimum'], fmod((float) $row['minimum'], 1) == 0 ? 0 : 2) }}@endif</small>
        @if(isset($row['main']))<small>Main: Rs. {{ number_format($row['main'], 2) }} · Spare Parts: Rs. {{ number_format($row['spare_parts'], 2) }}@if(($row['bank'] ?? 0) > 0) · Bank: Rs. {{ number_format($row['bank'], 2) }}@endif@if($row['washing']) · Washing: Rs. {{ number_format($row['washing'], 2) }}@endif</small>@endif
      </div>
      @empty
      <p class="empty">No {{ strtolower($section['label']) }} to show.</p>
      @endforelse
      @if($rowCount > 10)
      <div class="list-actions"><button type="button" class="more" data-more aria-controls="rows-{{ $key }}">See more ({{ $rowCount - 10 }} remaining)</button><button type="button" class="less" data-less aria-controls="rows-{{ $key }}" hidden>Show less</button></div>
      @endif
    </div>
  </details>
  @if($key === 'job_payments' || ($key === 'parts_sales' && !isset($snapshot['sections']['job_payments'])))
    @include('owner-summary.account-balances')
  @endif
@endforeach
</div>
<details class="report-help">
  <summary><span>How to read this report</span><span>Details ↓</span></summary>
  <div class="help-content">
    <p>Parts-only sales use the bill date and include unpaid sales. Job payments show money received on the selected date, excluding salary deductions and previously received advances. Customer advances appear separately and are counted once.</p>
    <p>The account split shows the receipt's Main, Spare Parts and Washing shares, or its chosen receiving account. Bank routing can differ from these shares.</p>
    <p>Waiting bikes, unfinished jobs and low stock reflect the time the report was generated. This is a saved report; later changes appear in a newly generated report.</p>
  </div>
</details>
<script>
(() => {
  document.querySelectorAll('.os .detail-list').forEach(list => {
    const more = list.querySelector('[data-more]');
    const less = list.querySelector('[data-less]');
    if (!more || !less) return;
    const rows = [...list.querySelectorAll('.row')];
    const counter = list.querySelector('[data-list-count]');
    const update = () => {
      const visible = rows.filter(row => !row.hidden).length;
      const remaining = rows.length - visible;
      counter.textContent = `Showing ${visible} of ${rows.length}`;
      more.textContent = `See more (${remaining} remaining)`;
      more.hidden = remaining === 0;
      less.hidden = visible <= 10;
    };
    more.addEventListener('click', () => {
      rows.filter(row => row.hidden).slice(0,10).forEach(row => row.hidden = false);
      update();
      if (more.hidden) less.focus({preventScroll:true});
    });
    less.addEventListener('click', () => {
      rows.forEach((row,index) => row.hidden = index >= 10);
      update();
      more.focus();
    });
  });
})();
</script>
