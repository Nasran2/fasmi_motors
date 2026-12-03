<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\JobCard;
use App\Scopes\ShopScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PreviousCustomerBalance
{
    /** @return Collection<int, array{reference: string, date: non-falsy-string, amount: float, invoice_id: int, invoice_number: string, paid: float, hold: float, status: string}> */
    public static function forJob(JobCard $job, ?Invoice $current = null, bool $includeSettled = false): Collection
    {
        $job->loadMissing('intake.bike');
        $current ??= $job->invoice;
        $customerId = $current->customer_id ?? $job->customer_id;
        if (! $customerId) {
            return collect();
        }

        return self::forCustomer((int) $customerId, $current->shop_type ?? session('shop_mode', 'workshop'), $current, $includeSettled);
    }

    public static function selectedForJob(JobCard $job, ?Invoice $current = null, bool $includeSettled = false): Collection
    {
        $excluded = array_map('intval', $job->excluded_balance_invoice_ids ?? []);

        return self::forJob($job, $current, $includeSettled)->reject(fn ($bill) => in_array($bill['invoice_id'], $excluded, true))->values();
    }

    public static function forInvoice(Invoice $invoice, bool $includeSettled = false): Collection
    {
        return $invoice->jobCard
            ? self::selectedForJob($invoice->jobCard, $invoice, $includeSettled)
            : ($invoice->customer_id ? self::forCustomer($invoice->customer_id, $invoice->shop_type, $invoice, $includeSettled) : collect());
    }

    private static function forCustomer(int $customerId, string $shop, ?Invoice $current, bool $includeSettled): Collection
    {
        $invoices = Invoice::withoutGlobalScope(ShopScope::class)
            ->with(['bike', 'jobCard.intake.bike'])
            ->where('shop_type', $shop)->customerAccount($customerId)
            ->where('status', '!=', 'Cancelled')->where('invoice_type', '!=', 'Quotation')
            ->when(! $includeSettled, fn ($query) => $query->where('due_amount', '>', 0))
            ->when($current, fn ($query) => $query->where('id', '!=', $current->id))
            ->orderByRaw('COALESCE(invoices.bill_date, invoices.created_at)')->orderBy('id')->get();

        $completedDates = DB::table('job_card_status_logs')
            ->whereIn('job_card_id', $invoices->pluck('job_card_id')->filter())
            ->whereIn('new_status', ['Repair Ready', 'Ready for Delivery', 'Completed'])
            ->orderByDesc('created_at')->get()->unique('job_card_id')->pluck('created_at', 'job_card_id');

        return $invoices->map(fn (Invoice $invoice) => [
            'reference' => $invoice->jobCard->number ?? $invoice->number,
            'date' => Carbon::parse($invoice->getRawOriginal('bill_date') ?? $completedDates->get($invoice->job_card_id) ?? $invoice->created_at)->format('d M Y'),
            'amount' => (float) $invoice->due_amount,
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->number,
            'sort_date' => $invoice->bill_date->format('Y-m-d H:i:s'),
            'bike_number' => $invoice->bike?->number ?? $invoice->jobCard?->bike?->number ?? '—',
            'paid' => (float) $invoice->paid_amount,
            'hold' => (float) $invoice->hold_amount,
            'status' => $invoice->status,
        ]);
    }

    /** @param Collection<int, array{reference: string, date: non-falsy-string, amount: float, invoice_id: int, invoice_number: string, paid: float, hold: float, status: string}> $balances */
    public static function total(Collection $balances): float
    {
        return $balances->sum(fn ($balance) => (int) round($balance['amount'] * 100)) / 100;
    }
}
