@if(isset($snapshot['account_summary']))
<details class="card wide" id="section-account-balances" data-section="account_balances">
  <summary>
    <span class="metric-top"><span class="metric-icon">@include('owner-summary.icon', ['name' => 'account_balances'])</span><span class="label">Spare Parts &amp; Main account balances</span></span>
    <span class="account-collection-heading">Collections on {{ \Carbon\Carbon::parse($snapshot['date'])->format('d M Y') }}</span>
    <span class="allocation account-collections" aria-label="Selected day's collections">
      @foreach($snapshot['account_summary'] as $type => $account)
      <span class="account-share {{ $type }}">
        <span class="account-label">{{ $account['label'] }} · Collected this day</span>
        <strong><small>Rs.</small> {{ number_format($account['sales_receipts'], 2) }}</strong>
        <span class="account-collection-source"><span>{{ $type === 'spare_parts' ? 'Job-card parts' : 'Job cards' }}</span><b>Rs. {{ number_format($account['job_receipts'], 2) }}</b></span>
        <span class="account-collection-source"><span>+ {{ $type === 'spare_parts' ? 'POS parts' : 'POS' }}</span><b>Rs. {{ number_format($account['pos_receipts'], 2) }}</b></span>
      </span>
      @endforeach
    </span>
    <span class="account-collection-note">Daily collection includes job-card + POS receipts for this date only. Opening balances are excluded.</span>
    <span class="account-collection-heading">Final balances including opening</span>
    <span class="allocation account-finals" aria-label="Final account balances">
      @foreach($snapshot['account_summary'] as $type => $account)
      <span class="account-share {{ $type }}"><span class="account-label">{{ $account['label'] }} · Final balance</span><strong><small>Rs.</small> {{ number_format($account['closing'], 2) }}</strong></span>
      @endforeach
    </span>
    <span class="metric-footer"><span class="record-count">{{ \Carbon\Carbon::parse($snapshot['date'])->format('d M Y') }}</span><span class="hint">View job cards + POS and balance calculation</span></span>
    <span class="chevron">@include('owner-summary.icon', ['name' => 'chevron'])</span>
  </summary>
  <div class="detail-list account-ledgers">
    @foreach($snapshot['account_summary'] as $type => $account)
    <section class="account-ledger {{ $type }}" aria-label="{{ $account['label'] }} breakdown">
      <h3>{{ $account['label'] }}</h3>
      <dl>
        @foreach([
          'opening' => 'Opening balance',
          'job_receipts' => $type === 'spare_parts' ? 'Job-card parts receipts' : 'Job-card receipts into Main',
          'pos_receipts' => $type === 'spare_parts' ? 'POS parts receipts' : 'POS receipts into Main',
          'sales_receipts' => 'Job cards + POS total',
          'other_in' => 'Other credits / transfers in',
          'outgoings' => 'Payments / transfers out',
          'closing' => 'Final account balance',
        ] as $field => $label)
        <div class="account-line {{ in_array($field, ['sales_receipts', 'closing']) ? 'account-total' : '' }}"><dt>{{ $label }}</dt><dd>{{ $field === 'outgoings' ? '− ' : '' }}Rs. {{ number_format($account[$field], 2) }}</dd></div>
        @endforeach
      </dl>
    </section>
    @endforeach
    <p class="account-balance-note">Opening balance + job-card and POS receipts + other credits − payments out = final balance. Figures use posted account entries through this date; unpaid bills are excluded. Bank receipts appear here only when they also post to these accounts.</p>
  </div>
</details>
@else
<p class="account-balance-note">This saved report predates the account breakdown. Generate a new report for this date to include Spare Parts and Main balances.</p>
@endif
