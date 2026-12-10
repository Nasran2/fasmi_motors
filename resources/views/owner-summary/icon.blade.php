<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
@switch($name)
  @case('account_balances')<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M3 9h18M9 9v12M13 13h4M13 17h4M7 6h.01M11 6h.01"/>@break
  @case('intakes')<circle cx="5" cy="17" r="3"/><circle cx="19" cy="17" r="3"/><path d="m5 17 5-9 5 9H5m5-9h5l4 9M8 5h4M15 8l2-3h3"/>@break
  @case('parts_sales')<path d="m12 3 9 5-9 5-9-5 9-5Zm-9 5v9l9 5 9-5V8M12 13v9M7.5 5.5l9 5"/>@break
  @case('job_payments')<rect x="3" y="5" width="18" height="15" rx="3"/><path d="M3 10h18M7 15h3M7 3v4M17 3v4"/>@break
  @case('waiting')<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>@break
  @case('unfinished')<rect x="5" y="5" width="14" height="16" rx="2"/><path d="M9 3h6v4H9zM9 12h6M9 16h4"/>@break
  @case('expenses')<path d="M7 3h10v18l-3-2-2 2-2-2-3 2V3ZM10 8h4M10 12h4"/>@break
  @case('advances')<rect x="3" y="5" width="18" height="15" rx="3"/><path d="M3 9h18m-9 3v5m-3-3 3 3 3-3"/>@break
  @case('staff_advances')<circle cx="9" cy="7" r="3"/><path d="M3 20v-3a6 6 0 0 1 10-4m3 6 5-5m-5 0h5v5"/>@break
  @case('extra_income')<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>@break
  @case('low_stock')<path d="m10.3 4-8 14a2 2 0 0 0 1.7 3h16a2 2 0 0 0 1.7-3l-8-14a2 2 0 0 0-3.4 0ZM12 9v5M12 17h.01"/>@break
  @case('lock')<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/>@break
  @case('clock')<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>@break
  @default<path d="m6 9 6 6 6-6"/>
@endswitch
</svg>
