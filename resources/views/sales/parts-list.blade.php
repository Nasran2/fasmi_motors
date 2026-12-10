<x-layouts::app title="Parts Sales List">
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-red-600">Sales / Billing</p>
                <h1 class="page-title">Parts Sales List</h1>
                <p class="page-subtitle">View receipts, edit sales, receive returns, and manage deleted sales.</p>
            </div><a href="{{ route('sales.parts') }}" class="btn-primary">＋ New Parts Sale</a>
        </div>
        <x-flash />
        <form class="panel grid gap-3 md:grid-cols-5"><input name="q" value="{{ request('q') }}" class="field" placeholder="Sale number, customer or phone" aria-label="Search sales"><select name="status" class="field" aria-label="Sale status">
                <option value="">All active sales</option>@foreach(['Paid','Partially Paid','Unpaid','Hold','Partially Paid / Hold','Cancelled','Deleted'] as $status)<option @selected(request('status')===$status)>{{ $status }}</option>@endforeach
            </select><input type="date" name="from" value="{{ request('from') }}" class="field" aria-label="From date"><input type="date" name="to" value="{{ request('to') }}" class="field" aria-label="To date"><button class="btn-secondary">Filter</button></form>
        <div class="table-wrap">
            <table class="data-table min-w-[1050px]">
                <thead>
                    <tr>
                        <th>Sale / Date</th>
                        <th>Customer / Store</th>
                        <th>Total</th>
                        <th>Paid</th>
                        <th>Hold</th>
                        <th>Due</th>
                        <th>Returned</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sales as $sale)@php($customerName = trim((string) ($sale->staffCustomer?->name ?? $sale->customer?->name ?? '')))@php($isWalkInCustomer = ! $sale->customer || in_array(strtolower($customerName), ['', 'walk-in', 'walk-in customer'], true))<tr>
                        <td><a class="font-extrabold text-red-600" href="{{ route('sales.invoices.show',$sale) }}">{{ $sale->number }}</a><small class="block text-slate-500">{{ $sale->created_at->format('d M Y, h:i A') }}</small></td>
                        <td>@if(! $isWalkInCustomer && auth()->user()->canAccess('customer.view'))<a href="{{ route('customers.show',$sale->customer) }}" class="font-bold text-slate-900 underline decoration-slate-300 underline-offset-2 transition hover:text-red-600 hover:decoration-red-500" title="View customer history">{{ $customerName }}</a>@else{{ $customerName ?: 'Walk-in' }}@endif<small class="block text-slate-500">{{ $sale->store?->name }}</small></td>@foreach(['total','paid_amount','hold_amount','due_amount','return_amount'] as $field)<td>Rs. {{ number_format($sale->$field,2) }}</td>@endforeach<td>{{ $sale->parts_deleted_at ? 'Deleted' : $sale->status }}</td>
                        <td>
                            <div class="flex flex-wrap gap-2"><a class="btn-secondary !px-3 !py-2" href="{{ route('sales.invoices.show',$sale) }}">View</a>@if(!$sale->parts_deleted_at && $sale->status !== 'Cancelled')@if((float) $sale->due_amount > 0)<x-due-payment-button :invoice-id="$sale->id" :due="$sale->due_amount" :number="$sale->number" :paid="$sale->paid_amount" :hold="$sale->hold_amount" class="!px-3 !py-2 !bg-emerald-50 !border-emerald-200 !text-emerald-700 hover:!bg-emerald-100" />@endif @if(auth()->user()->canAccess('sales.parts_sales') && !$sale->returns_count)<a class="btn-secondary !px-3 !py-2" href="{{ route('sales.parts.edit',$sale) }}">Edit</a>@endif @if(auth()->user()->canAccess('sales.cancel_invoice'))<a class="btn-secondary !px-3 !py-2" href="{{ route('sales.parts.return',$sale) }}">Return</a><a class="btn-secondary !px-3 !py-2 !text-red-600" href="{{ route('sales.invoices.show',$sale) }}#delete-sale">Delete</a>@endif @endif</div>
                        </td>
                    </tr>
                    @empty<tr>
                        <td colspan="9" class="py-12 text-center text-slate-500">No parts sales match these filters.</td>
                    </tr>@endforelse
                </tbody>
            </table>
            <div class="border-t p-4">{{ $sales->links() }}</div>
        </div>
        @if(auth()->user()->canAccess('sales.receive_payments'))
        <x-job-due-payment-dialog :accounts="$accounts" default-cash-receiving-account="spare_parts_cashier" />
        @endif
    </div>
</x-layouts::app>