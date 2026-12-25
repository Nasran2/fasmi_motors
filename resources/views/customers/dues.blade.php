<x-layouts::app title="Customer Due">
<div class="space-y-5">
  @php($canSendSms = auth()->user()->canAccess('sms.send'))
  <div>
    <p class="text-xs font-extrabold uppercase tracking-[.18em] text-red-600">Customers & Bikes / Accounts</p>
    <h1 class="page-title">Customer Due & SMS Reminders</h1>
    <p class="page-subtitle">Find unpaid bills by bike or customer and send payment reminders individually, to selected bills, or to all filtered results.</p>
  </div>
  <x-flash/>
  <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    @foreach([['Filtered Due Amount','Rs. '.number_format($stats['total'],2),'text-red-600'],['Due Customers',$stats['customers'],'text-orange-600'],['Filtered Overdue','Rs. '.number_format($stats['overdue'],2),'text-violet-600'],['Today Collections','Rs. '.number_format($stats['collections'],2),'text-emerald-600']] as [$label,$value,$tone])
      <div class="panel"><p class="text-xs font-bold {{ $tone }}">{{ $label }}</p><p class="mt-2 text-3xl font-black">{{ $value }}</p></div>
    @endforeach
  </div>
  <form method="GET" action="{{ route('customers.dues') }}" data-no-live-filter class="panel grid gap-3 md:grid-cols-2 xl:grid-cols-4">
    <label class="md:col-span-2"><span class="label">Search bike / customer</span><input name="q" value="{{ request('q') }}" class="field" placeholder="Bike number, customer name, phone or invoice"></label>
    <label><span class="label">Filter date by</span><select name="date_type" class="field"><option value="bill_date" @selected(request('date_type', 'bill_date') === 'bill_date')>Bill / opening balance date</option><option value="due_date" @selected(request('date_type') === 'due_date')>Payment due date</option></select></label>
    <label><span class="label">Status</span><select name="status" class="field"><option value="">All unpaid</option><option value="overdue" @selected(request('status') === 'overdue')>Overdue</option></select></label>
    <label><span class="label">From date</span><input type="date" name="from" value="{{ request('from') }}" class="field"></label>
    <label><span class="label">To date</span><input type="date" name="to" value="{{ request('to') }}" class="field"></label>
    <label><span class="label">Minimum due (LKR)</span><input type="number" name="minimum" min="0" step="0.01" value="{{ request('minimum') }}" class="field" placeholder="0.00"></label>
    <div class="flex items-end gap-2"><button class="btn-primary">Apply Filters</button><a href="{{ route('customers.dues') }}" class="btn-secondary">Reset</a></div>
  </form>
  @if($canSendSms)
    @unless($smsReady)
      <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">SMS sending is currently disabled. Enable the gateway and manual sending in SMS settings before sending reminders.</div>
    @endunless
    <div class="panel flex flex-wrap items-center justify-between gap-3">
      <div><p class="font-bold" data-due-sms-selection>0 invoices selected</p><p class="mt-1 text-xs text-slate-500">{{ number_format($invoices->total()) }} matching bills across all pages. One reminder per customer, combining the bills you choose.</p></div>
      <div class="flex flex-wrap gap-2">
        <button type="button" data-due-sms-bulk class="btn-secondary flex items-center gap-2" disabled><flux:icon.chat-bubble-left-right class="size-4"/> SMS Selected</button>
        <button type="button" data-due-sms-filtered class="btn-primary flex items-center gap-2" @disabled($invoices->total() === 0)><flux:icon.chat-bubble-left-right class="size-4"/> SMS All Filtered ({{ number_format($invoices->total()) }})</button>
      </div>
    </div>
  @endif
  <div class="table-wrap">
    <table class="data-table min-w-[1350px]">
      <thead><tr>@if($canSendSms)<th><input type="checkbox" data-due-sms-all aria-label="Select all invoices on this page"></th>@endif<th>Bike Number</th><th>Customer Name</th><th>Phone Number</th><th>Bill / Invoice</th><th>Total Bill</th><th>Paid</th><th>Cheque Hold</th><th>Due</th><th>Due Date</th><th>Last Payment</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
        @forelse($invoices as $invoice)
          @php($bike = $invoice->bike ?? $invoice->jobCard?->bike)
          @php($customer = $invoice->customer ?? $bike?->customer ?? $invoice->jobCard?->customer)
          <tr>
            @if($canSendSms)<td><input type="checkbox" data-due-sms-select value="{{ $invoice->id }}" aria-label="Select invoice {{ $invoice->number }}"></td>@endif
            <td class="whitespace-nowrap">@if($bike?->exists)<a href="{{ route('customers.bikes.show', $bike) }}" class="text-lg font-black text-red-600">{{ $bike->number }}</a>@else<span class="text-lg font-black {{ $bike?->number ? 'text-red-600' : 'text-slate-500' }}">{{ $bike?->number ?: 'Customer account' }}</span>@endif</td>
            <td><a @if($customer) href="{{ route('customers.show', $customer) }}" @endif class="font-bold">{{ $customer?->name ?: 'Walk-in Customer' }}</a></td>
            <td class="whitespace-nowrap">{{ $customer?->phone ?: 'Not provided' }}</td>
            <td><span class="font-semibold">{{ $invoice->number }}</span><span class="block text-xs text-slate-500">{{ $invoice->bill_date?->format('d M Y') }} · {{ $invoice->invoice_type }}</span></td>
            <td>Rs. {{ number_format($invoice->total,2) }}</td><td class="text-emerald-600">Rs. {{ number_format($invoice->paid_amount,2) }}</td><td class="text-amber-600">Rs. {{ number_format($invoice->hold_amount,2) }}</td><td class="font-black text-red-600">Rs. {{ number_format($invoice->due_amount,2) }}</td>
            <td>{{ $invoice->due_date?->format('d M Y') ?? 'Not set' }}</td><td>{{ $invoice->payments->sortByDesc('paid_at')->first()?->paid_at?->format('d M Y') ?? 'No payment' }}</td>
            <td><span class="rounded-lg px-2.5 py-1 text-xs font-bold {{ $invoice->due_date?->isBefore(today()) ? 'bg-red-50 text-red-600' : 'bg-orange-50 text-orange-600' }}">{{ $invoice->due_date?->isBefore(today()) ? 'Overdue' : $invoice->status }}</span></td>
            <td><div class="flex items-center gap-2">
              @if(auth()->user()->canAccess('sales.receive_payments'))<button type="button" data-payment-open data-invoice="{{ $invoice->id }}" data-number="{{ $invoice->number }}" data-due="{{ $invoice->due_amount }}" class="rounded-lg bg-red-50 px-2.5 py-1.5 text-xs font-bold text-red-600">Receive Payment</button>@endif
              <a href="{{ route('invoices.public', $invoice->public_token) }}" class="rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs font-bold">Invoice</a>
              @if($canSendSms)<button type="button" data-due-sms-one="{{ $invoice->id }}" aria-label="SMS due reminder for {{ $invoice->number }}" class="flex shrink-0 items-center gap-1 rounded-lg bg-blue-50 px-2.5 py-1.5 text-xs font-bold text-blue-700"><flux:icon.chat-bubble-left-right class="size-4"/> SMS Reminder</button>@endif
            </div></td>
          </tr>
        @empty
          <tr><td colspan="{{ $canSendSms ? 13 : 12 }}" class="py-16 text-center"><p class="font-bold">No outstanding customer dues match these filters</p><p class="mt-2 text-sm text-slate-500">Try another bike, customer, or date range.</p></td></tr>
        @endforelse
      </tbody>
    </table>
    <div class="border-t p-4">{{ $invoices->links() }}</div>
  </div>
  @if($canSendSms) @include('customers.partials.due-sms') @endif
<dialog id="due-payment-dialog" class="m-auto w-[calc(100%-2rem)] max-w-lg max-h-[90vh] overflow-y-auto rounded-3xl border-0 bg-white p-0 shadow-2xl backdrop:bg-slate-950/55"><form method="POST" class="p-6" data-payment-form>@csrf<x-submission-token/><div class="flex justify-between"><div><p class="text-xs font-bold uppercase tracking-wider text-red-600">Payment Collection</p><h2 class="mt-1 text-2xl font-black" data-payment-title>Receive Payment</h2></div><button type="button" data-payment-close class="grid size-9 place-items-center rounded-xl bg-slate-100 text-xl">×</button></div><div class="mt-5 rounded-2xl bg-red-50 p-4"><p class="text-xs font-bold text-red-500">Outstanding Due</p><p class="mt-1 text-2xl font-black text-red-700">Rs. <span data-payment-due>0.00</span></p></div><div class="mt-4"><x-split-payments :accounts="$accounts" :change-total="0" /></div><div class="mt-5 flex justify-end gap-2"><button type="button" data-payment-close class="btn-secondary">Cancel</button><button class="btn-primary">Save Payment</button></div></form></dialog>
<script>(()=>{const dialog=document.getElementById('due-payment-dialog');const form=dialog?.querySelector('[data-payment-form]');document.querySelectorAll('[data-payment-open]').forEach(button=>button.addEventListener('click',()=>{form.action=`{{ url('customer-dues') }}/${button.dataset.invoice}/payment`;dialog.querySelector('[data-payment-title]').textContent=button.dataset.number;dialog.querySelector('[data-payment-due]').textContent=Number(button.dataset.due).toLocaleString(undefined,{minimumFractionDigits:2});form.dispatchEvent(new CustomEvent('payment-due-selected',{bubbles:true,detail:{due:Number(button.dataset.due)}}));dialog.showModal();}));dialog?.querySelectorAll('[data-payment-close]').forEach(x=>x.addEventListener('click',()=>dialog.close()));})();</script></div></x-layouts::app>
