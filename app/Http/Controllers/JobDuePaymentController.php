<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\JobCard;
use App\Services\JobPaymentAllocationService;
use App\Services\SettlementService;
use App\Support\CustomerBillSelection;
use App\Support\PreviousCustomerBalance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class JobDuePaymentController extends Controller
{
    public function __invoke(Request $request, JobCard $job): RedirectResponse
    {
        $job->load('intake.bike.customer', 'invoice');
        $allowedIds = PreviousCustomerBalance::forJob($job)->pluck('invoice_id');
        $invoice = $job->invoice;
        if ($invoice && $invoice->status !== 'Cancelled' && $invoice->invoice_type !== 'Quotation' && (float) $invoice->due_amount > 0) {
            $allowedIds->push($invoice->id);
        }
        $data = $request->validate([
            'show_previous_balance_on_bill' => ['sometimes', 'required', 'boolean'],
            'include_previous_balance' => ['sometimes', 'required', 'boolean'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'invoice_ids' => ['sometimes', 'array'],
            'bill_allocations' => ['sometimes', 'array', 'max:1000'],
            'bill_allocations.*' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'invoice_ids.*' => ['required', 'integer', 'distinct', Rule::in($allowedIds->all())],
        ]);
        $rows = app(SettlementService::class)->rows($request->all());
        if (! $rows) {
            throw ValidationException::withMessages(['amount' => 'Enter a positive payment amount.']);
        }
        $invoiceIds = empty($data['invoice_ids']) ? null : $data['invoice_ids'];
        if (! ($data['include_previous_balance'] ?? true) && collect($invoiceIds ?? [])->contains(fn ($id) => (int) $id !== $invoice?->id)) {
            throw ValidationException::withMessages(['invoice_ids' => 'Enable old balances to pay an earlier bill.']);
        }
        if (! ($data['include_previous_balance'] ?? true) && (! $invoice || (float) $invoice->due_amount <= 0)) {
            throw ValidationException::withMessages(['amount' => 'This bill is already paid. Include other customer bills to collect their dues.']);
        }
        if ($allowedIds->isEmpty()) {
            throw ValidationException::withMessages(['amount' => 'This customer has no payable bills.']);
        }
        $primary = $invoice ?? Invoice::findOrFail(($invoiceIds ?? $allowedIds->all())[0] ?? 0);
        $selection = CustomerBillSelection::attributes($request, $job);
        if ($request->has('balance_selection_present') && array_key_exists('show_previous_balance_on_bill', $data)) {
            $selection['show_previous_balance_on_bill'] = (bool) $data['show_previous_balance_on_bill'];
        }
        DB::transaction(function () use ($job, $primary, $rows, $data, $invoiceIds, $selection) {
            $job->fill($selection);
            app(JobPaymentAllocationService::class)->receive($job, $primary, $rows, $data['paid_at'], includePrevious: (bool) ($data['include_previous_balance'] ?? true), invoiceIds: $invoiceIds, oldestFirst: true, allocations: $data['bill_allocations'] ?? null);
            if ($selection) {
                $job->save();
            }
        });

        return back()->with('success', 'Payment saved against the selected bills. Cheques remain on hold until cleared.');
    }
}
