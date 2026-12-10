<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Payment;
use Carbon\Carbon;

class OwnerAccountSummaryService
{
    /** Workshop account balances through the report date, with net sales receipts separated. */
    public function build(string $date): array
    {
        $start = Carbon::parse($date)->startOfDay();
        $end = $start->copy()->endOfDay();
        $accounts = Account::withoutGlobalScopes()->whereIn('code', [Account::systemCode('main', 'workshop'), Account::systemCode('spare_parts', 'workshop')])->get()->keyBy('code');
        $prior = AccountTransaction::posted()->whereIn('account_id', $accounts->pluck('id'))->where('transaction_date', '<', $start)
            ->selectRaw('account_id, SUM(credit) AS credits, SUM(debit) AS debits')->groupBy('account_id')->toBase()->get()->keyBy('account_id');
        $entries = AccountTransaction::posted()->whereIn('account_id', $accounts->pluck('id'))->whereBetween('transaction_date', [$start, $end])->get();
        $paymentType = (new Payment)->getMorphClass();
        $payments = Payment::with(['invoice' => fn ($query) => $query->withoutGlobalScopes()])
            ->whereIn('id', $entries->where('reference_type', $paymentType)->pluck('reference_id')->filter()->unique())->get()->keyBy('id');
        $result = [];
        foreach (['spare_parts' => 'Spare Parts Account', 'main' => 'Main Account'] as $type => $label) {
            $account = $accounts->get(Account::systemCode($type, 'workshop'));
            $rows = $entries->where('account_id', $account?->id);
            $history = $prior->get($account?->id);
            $opening = (int) round((float) data_get($account, 'opening_balance', 0) * 100)
                + (int) round((float) data_get($history, 'credits', 0) * 100)
                - (int) round((float) data_get($history, 'debits', 0) * 100);
            $totals = ['job_receipts' => 0, 'pos_receipts' => 0, 'other_in' => 0, 'outgoings' => 0];
            foreach ($rows as $entry) {
                $invoice = $entry->reference_type === $paymentType ? $payments->get($entry->reference_id)?->invoice : null;
                $receipt = in_array($entry->transaction_type, ['income', 'payment', 'payment_received'], true)
                    || ($entry->transaction_type === 'reversal' && in_array($entry->category, ['parts', 'service', 'washing', 'customer_receipt', 'opening_due'], true));
                $credit = (int) round((float) $entry->credit * 100);
                $debit = (int) round((float) $entry->debit * 100);
                if ($receipt && $invoice?->shop_type === 'workshop' && ($invoice->job_card_id || $invoice->invoice_type === 'Parts Sale')) {
                    $totals[$invoice->job_card_id ? 'job_receipts' : 'pos_receipts'] += $credit - $debit;
                } else {
                    $totals['other_in'] += $credit;
                    $totals['outgoings'] += $debit;
                }
            }
            $sales = $totals['job_receipts'] + $totals['pos_receipts'];
            $result[$type] = ['label' => $label, 'opening' => round($opening / 100, 2)]
                + array_map(fn ($amount) => round($amount / 100, 2), $totals)
                + ['sales_receipts' => round($sales / 100, 2), 'closing' => round(($opening + $sales + $totals['other_in'] - $totals['outgoings']) / 100, 2)];
        }

        return $result;
    }
}
