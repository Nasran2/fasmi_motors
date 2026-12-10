<x-layouts::app title="{{ $invoice->number }}">
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-xs font-extrabold uppercase tracking-[.18em] text-red-600">Sales / Invoice</p>
                <h1 class="page-title">{{ $invoice->number }}</h1>
                <p class="page-subtitle">{{ $invoice->invoice_type }} · {{ $invoice->status }}</p>
            </div>
            <div class="flex gap-2"><a href="{{ route('invoices.public',$invoice->public_token) }}" target="_blank" class="btn-secondary">Print preview</a><a href="{{ route('sales.invoices.pdf',$invoice) }}" class="btn-primary">Download PDF</a>@if($invoice->due_amount>0)<a href="{{ route('sales.payments',['invoice'=>$invoice->id]) }}" class="btn-primary">Receive Payment</a>@endif</div>
        </div><x-flash /><x-bill-details-form :invoice="$invoice" />@if($invoice->status==='Cancelled')<section class="panel border border-red-200 bg-red-50"><b class="text-red-700">{{ $invoice->parts_deleted_at ? 'Deleted sale' : 'Cancelled invoice' }}</b>
            <p class="mt-2 text-sm">{{ $invoice->cancel_reason }}</p><small class="text-slate-500">{{ $invoice->cancelled_at?->format('d M Y, h:i A') }}</small>
        </section>@endif@if($invoice->invoice_type==='Parts Sale')<section class="panel flex flex-wrap items-center gap-3"><a class="btn-secondary" href="{{ route('sales.parts.index') }}">Parts Sales List</a>@if($invoice->status!=='Cancelled')<a class="btn-secondary" target="_blank" href="{{ route('invoices.public',['token'=>$invoice->public_token,'format'=>'80mm']) }}">Print 80 mm</a><a class="btn-secondary" href="{{ route('sales.invoices.pdf',['invoice'=>$invoice,'format'=>'80mm']) }}">80 mm PDF</a>@if(auth()->user()->canAccess('sales.parts_sales') && !$invoice->returns->count())<a class="btn-secondary" href="{{ route('sales.parts.edit',$invoice) }}">Edit Sale</a>@endif @if(auth()->user()->canAccess('sales.cancel_invoice'))<a class="btn-primary" href="{{ route('sales.parts.return',$invoice) }}">Return Parts</a><a class="btn-secondary !text-red-600" href="#delete-sale">Delete Sale</a>@endif @endif</section>@endif<div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
            <div class="space-y-5">
                <section class="panel grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div><small class="text-slate-400">Customer</small>@php($invCustName = trim((string) ($invoice->staffCustomer?->name ?? $invoice->customer?->name ?? '')))@php($invWalkIn = ! $invoice->customer || in_array(strtolower($invCustName), ['', 'walk-in', 'walk-in customer'], true))@if(! $invWalkIn && auth()->user()->canAccess('customer.view'))<a href="{{ route('customers.show',$invoice->customer) }}" class="block font-bold text-slate-900 underline decoration-slate-300 underline-offset-2 hover:text-red-600" title="View customer history">{{ $invCustName }}</a>@else<b class="block">{{ $invCustName ?: 'Walk-in' }}</b>@endif<span class="text-sm">{{ $invoice->customer?->phone }}</span></div>
                    <div><small class="text-slate-400">Bike / Job</small><b class="block">{{ $invoice->bike?->number ?? $invoice->jobCard?->bike?->number ?? 'Counter Sale' }}</b><span class="text-sm">{{ $invoice->jobCard?->number }}</span></div>
                    <div><small class="text-slate-400">Invoice Date</small><b class="block">{{ $invoice->bill_date->format('d M Y, h:i A') }}</b></div>
                    <div><small class="text-slate-400">Public Link</small><b class="block">{{ $invoice->link_enabled?'Active':'Disabled' }}</b><span class="text-sm">{{ $invoice->open_count }} opens</span></div>
                </section>@if($invoice->jobCard)<section class="panel grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div><small class="text-slate-400">Intake Date</small><b class="block">{{ optional($invoice->jobCard->intake)->created_at?->format('d M Y, h:i A') ?? 'N/A' }}</b><span class="text-sm">No: {{ optional($invoice->jobCard->intake)->intake_number ?? 'N/A' }}</span></div>
                    <div><small class="text-slate-400">Assigned Technician</small><b class="block">{{ $invoice->jobCard->technician?->name ?? 'Not Assigned' }}</b><span class="text-sm">{{ $invoice->jobCard->technician?->phone }}</span></div>
                    <div><small class="text-slate-400">Job Status</small><b class="block">{{ $invoice->jobCard->status }}</b></div>
                    <div><small class="text-slate-400">Completed Date</small><b class="block">@if($invoice->jobCard->status === 'Completed'){{ $invoice->jobCard->updated_at?->format('d M Y, h:i A') ?? 'N/A' }}@else N/A @endif</b></div>
                </section>@endif<div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Description</th>
                                <th>Quantity</th>
                                <th>Rate</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>@if(in_array($invoice->invoice_type, ['Parts Sale', 'Quotation']))@foreach($invoice->items as $item)<tr>
                                <td class="font-bold">{{ $item->description ?: $item->product->name }}</td>
                                <td>{{ number_format($item->quantity-$item->returned_quantity,2) }}@if($item->returned_quantity>0)<small class="block text-amber-600">Returned: {{ $item->returned_quantity }}</small>@endif</td>
                                <td>Rs. {{ number_format($item->unit_price,2) }}</td>
                                <td>Rs. {{ number_format($item->total-round($item->total*$item->returned_quantity/$item->quantity,2),2) }}</td>
                            </tr>@endforeach @foreach($invoice->charges as $charge)<tr>
                                <td class="font-bold">{{ $charge->description }}</td>
                                <td>1</td>
                                <td>Rs. {{ number_format($charge->amount,2) }}</td>
                                <td>Rs. {{ number_format($charge->amount,2) }}</td>
                            </tr>@endforeach @else @foreach(($invoice->jobCard?->parts ?? collect())->sortBy('id') as $item)<tr>
                                <td class="font-bold">{{ $item->bill_name }}@if((float) $item->discount > 0)<small class="block font-normal text-slate-500">Line discount: Rs. {{ number_format($item->discount, 2) }}</small>@endif</td>
                                <td>{{ number_format($item->quantity,2) }}</td>
                                <td>Rs. {{ number_format($item->unit_price,2) }}</td>
                                <td>Rs. {{ number_format($item->total,2) }}</td>
                            </tr>@endforeach @foreach(\App\Support\InvoiceDocument::jobChargeLines($invoice) as $line)<tr>
                                <td class="font-bold">{{ $line['name'] }}</td>
                                <td>1</td>
                                <td>Rs. {{ number_format($line['rate'],2) }}</td>
                                <td>Rs. {{ number_format($line['total'],2) }}</td>
                            </tr>@endforeach @endif</tbody>
                    </table>
                </div>@if($invoice->internal_note || $invoice->customer_note)<section class="panel space-y-2">
                    <h2 class="font-extrabold">POS Notes</h2>@if($invoice->internal_note)<p class="text-sm"><strong>Internal:</strong> {{ $invoice->internal_note }}</p>@endif @if($invoice->customer_note)<p class="text-sm"><strong>Customer:</strong> {{ $invoice->customer_note }}</p>@endif
                </section>@endif<section class="panel">
                    <h2 class="font-extrabold">Payment History</h2>
                    <div class="mt-4 space-y-3">@forelse($invoice->payments as $payment)<div class="flex flex-wrap justify-between gap-3 rounded-xl bg-slate-50 p-3">
                            <div><b>{{ $payment->number ?: 'Legacy payment' }}</b><small class="block text-slate-400">{{ $payment->paid_at->format('d M Y') }} · {{ $payment->method }} · {{ $payment->status }} · {{ $payment->account?->name }}</small>@if($payment->change_amount>0)<small class="block text-slate-500">Amount received: Rs. {{ number_format($payment->received_amount,2) }} · Change to return: Rs. {{ number_format($payment->change_amount,2) }}</small>@endif @if((float)$payment->charge_amount>0 && $payment->status==='Completed')<small class="block text-amber-700 font-semibold">Card/Payment charge ({{ rtrim(rtrim(number_format((float) $payment->charge_rate, 2, '.', ''), '0'), '.') }}%): Rs. {{ number_format($payment->charge_amount,2) }}</small>@endif<x-cheque-reference :cheque="$payment->cheque" /></div><b class="text-emerald-600">Rs. {{ number_format($payment->amount,2) }}@if($payment->refunded_amount>0)<small class="block text-amber-600">Refunded / credited: Rs. {{ number_format($payment->refunded_amount,2) }}</small>@endif</b>
                        </div>@empty<p class="text-sm text-slate-400">No payments recorded.</p>@endforelse</div>
                </section>@include('sales._sale-edit-history')@if($invoice->returns->isNotEmpty())<section class="panel space-y-4">
                    <h2 class="font-extrabold">Returns &amp; Refunds</h2>@foreach($invoice->returns as $return)<div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                        <div class="flex flex-wrap justify-between gap-2"><b>Return #{{ $return->id }}</b><small>{{ $return->created_at->format('d M Y, h:i A') }}</small></div>
                        <p class="mt-2 text-sm">{{ $return->reason }}</p>@foreach($return->items as $line)<p class="mt-1 text-sm">{{ $line['name'] }} × {{ $line['quantity'] }}</p>@endforeach<p class="mt-3 text-sm font-bold">Credit: Rs. {{ number_format($return->amount,2) }} · Refund: Rs. {{ number_format($return->refund_amount,2) }}</p>@foreach($return->refunds??[] as $refund)<small class="block">{{ $refund['method'] }} · {{ $refund['number'] }} · Rs. {{ number_format($refund['amount'],2) }}</small>@endforeach
                    </div>@endforeach
                </section>@endif
            </div>
            <aside class="space-y-5">
                <div class="panel space-y-3">
                    <div class="flex justify-between"><span>Subtotal</span><b>Rs. {{ number_format($invoice->subtotal,2) }}</b></div>
                    <div class="flex justify-between"><span>Discount</span><b>Rs. {{ number_format($invoice->discount,2) }}</b></div>
                    <div class="flex justify-between"><span>Tax</span><b>Rs. {{ number_format($invoice->tax,2) }}</b></div>
                    <div class="flex justify-between border-t pt-3 text-lg"><span>Grand Total</span><b>Rs. {{ number_format($invoice->total,2) }}</b></div>
                    <div class="flex justify-between text-emerald-600"><span>Paid</span><b>Rs. {{ number_format($invoice->paid_amount,2) }}</b></div>@if($invoice->change_amount>0)<div class="flex justify-between"><span>Amount received</span><b>Rs. {{ number_format($invoice->received_amount,2) }}</b></div>
                    <div class="flex justify-between text-violet-700"><span>Change to return</span><b>Rs. {{ number_format($invoice->change_amount,2) }}</b></div>@endif<div class="flex justify-between text-amber-600"><span>Cheque Hold</span><b>Rs. {{ number_format($invoice->hold_amount,2) }}</b></div>
                    <div class="flex justify-between text-red-600"><span>Due</span><b>Rs. {{ number_format($invoice->due_amount,2) }}</b></div>
                </div>
                <div class="panel">
                    <h3 class="font-extrabold">Customer Bill Link</h3>
                    <div class="mt-3 flex gap-2"><input value="{{ route('invoices.public',$invoice->public_token) }}" class="field" readonly><button type="button" onclick="navigator.clipboard.writeText(this.previousElementSibling.value)" class="btn-secondary">Copy</button></div>
                    <form method="POST" action="{{ route('sales.public-links.sms',$invoice) }}" class="mt-3">@csrf<x-submission-token /><button class="btn-primary w-full">Queue Bill SMS</button></form>
                </div>@if($invoice->invoice_type==='Parts Sale' && !$invoice->parts_deleted_at && auth()->user()->canAccess('sales.cancel_invoice'))<form id="delete-sale" method="POST" action="{{ route('sales.parts.destroy',$invoice) }}" class="panel" data-confirm="Delete this sale and reverse its remaining stock and payments?">@csrf<x-submission-token />@method('DELETE')<h3 class="font-extrabold text-red-700">Delete Parts Sale</h3>
                    <p class="mt-2 text-sm text-slate-500">The sale is removed from the active list. Reversals and return history are preserved.</p><textarea name="reason" required minlength="5" maxlength="500" class="field mt-3" placeholder="Required deletion reason"></textarea><button class="btn-primary mt-3 w-full">Delete Sale</button>
                </form>@elseif($invoice->status!=='Cancelled')<form method="POST" action="{{ route('sales.invoices.cancel',$invoice) }}" class="panel" data-confirm="Cancel invoice and create all required reversals?">@csrf<x-submission-token /> @method('DELETE')<h3 class="font-extrabold text-red-700">Cancel Invoice</h3><textarea name="reason" class="field mt-3" required placeholder="Required cancellation reason"></textarea><button class="mt-3 w-full rounded-xl bg-red-50 px-4 py-3 font-bold text-red-700">Cancel With Reversal</button></form>@endif
            </aside>
        </div>
    </div>
</x-layouts::app>