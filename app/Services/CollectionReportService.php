<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\JobAdvance;
use App\Models\Payment;
use Carbon\Carbon;

class CollectionReportService
{
    public function rows(string $from, string $to)
    {
        $ids = collect(['main', 'washing', 'spare_parts', 'bank'])->map(fn ($type) => Account::systemAccount($type)->id);
        $bankId = Account::systemAccount('bank')->id;
        // The logical non-cash mirror never becomes a second receipt.
        $entries = AccountTransaction::posted()->whereIn('account_id', $ids)
            ->where(fn ($q) => $q->where('account_id', $bankId)->orWhere(fn ($cash) => $cash->where('payment_method', 'Cash')->whereNull('converted_from_method')))
            ->with('reference')->orderBy('transaction_date')->orderBy('id')->get();
        $invoiceRelations = ['customer', 'bike', 'jobCard.intake.bike.customer', 'jobCard.quickBike', 'jobCard.quickCustomer'];
        $entries->loadMorph('reference', [
            Payment::class => array_map(fn ($relation) => 'invoice.'.$relation, $invoiceRelations),
            JobAdvance::class => ['jobCard.intake.bike.customer', 'jobCard.quickBike', 'jobCard.quickCustomer'],
        ]);
        $entries = $entries->filter(fn ($row) => ! ($row->reference instanceof Payment || $row->reference instanceof JobAdvance) || $row->reference->status === 'Completed');
        $groups = $entries->groupBy(function ($row) use ($bankId) {
            $reference = $row->reference;
            $key = $reference instanceof Payment && $reference->receipt_group_id
                ? 'receipt-group|'.$reference->receipt_group_id
                : ($row->reference_id ? $row->reference_type.'|'.$row->reference_id : 'entry-'.$row->id);

            $outsideDrawer = in_array($row->funding_source, ['main', 'spare_parts'], true);

            return ($row->account_id === $bankId ? 'bank|' : ($outsideDrawer ? 'outside|' : 'cash|')).$key;
        });
        $receiptGroupIds = $entries->map(fn ($row) => $row->reference instanceof Payment ? $row->reference->receipt_group_id : null)->filter()->unique();
        $receiptMembers = Payment::whereIn('receipt_group_id', $receiptGroupIds)->where('status', 'Completed')->whereHas('invoice')
            ->with(array_map(fn ($relation) => 'invoice.'.$relation, $invoiceRelations))->get()->groupBy('receipt_group_id');
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->endOfDay();
        $rows = collect();
        foreach ($groups as $group) {
            $income = $group->first(fn ($row) => in_array($row->transaction_type, ['income', 'payment_received', 'payment'], true))
                ?? $group->first(fn ($row) => $row->reference instanceof Payment && $row->category === 'invoice_revision' && $row->credit > 0);
            if (! $income || $income->transaction_date->lt($start) || $income->transaction_date->gt($end)) {
                continue;
            }
            $reference = $income->reference;
            if (($reference instanceof Payment || $reference instanceof JobAdvance) && $reference->status !== 'Completed') {
                continue;
            }
            $amount = round($group->sum('credit') - $group->sum('debit'), 2);
            if ($amount <= 0) {
                continue;
            }
            $invoice = $reference instanceof Payment ? $reference->invoice : null;
            $members = $reference instanceof Payment && $reference->receipt_group_id
                ? ($receiptMembers[$reference->receipt_group_id] ?? collect([$reference])) : collect($reference instanceof Payment ? [$reference] : []);
            $components = ['service' => 0, 'labor' => 0, 'washing' => 0, 'other' => 0, 'spare_parts' => 0];
            foreach ($members as $member) {
                if (! $member->invoice) {
                    continue;
                }
                $accounts = app(AccountService::class);
                $memberComponents = $accounts->paymentComponentAllocation($member->invoice, $member);
                if ($member->method === 'Cash' && ! $member->receiving_account) {
                    $funding = $accounts->paymentFundingAllocation($member->invoice, $member);
                    if ($income->account_id === $bankId || $income->funding_source === 'spare_parts') {
                        $memberComponents = array_fill_keys(array_keys($memberComponents), 0);
                        $memberComponents['service'] = $funding[$income->account_id === $bankId ? 'bank' : 'spare_parts'];
                    } else {
                        $memberComponents['service'] -= $funding['bank'] + $funding['spare_parts'];
                    }
                }
                foreach ($memberComponents as $type => $cents) {
                    $components[$type] += $cents;
                }
            }
            if ($members->isEmpty()) {
                $components['other'] = (int) round($amount * 100);
            }
            // A grouped receipt can cover several bikes. Resolve each actual job /
            // invoice bike rather than treating a missing invoice customer as walk-in.
            $bikes = $members->map(fn ($member) => ($member->invoice?->jobCard?->bike ?? $member->invoice?->bike)?->number);
            $customers = $members->map(fn ($member) => ($member->invoice?->customer ?? $member->invoice?->jobCard?->customer)?->name);
            if ($reference instanceof JobAdvance) {
                $bikes->push($reference->jobCard?->bike?->number);
                $customers->push($reference->jobCard?->customer?->name);
            }
            $txDate = $income->transaction_date;
            if ($txDate && $txDate->format('H:i:s') === '00:00:00' && $income->created_at) {
                $txDate = $txDate->copy()->setTimeFrom($income->created_at);
            }
            $rows->push([
                'date' => $txDate, 'number' => $reference?->number ?: $income->transaction_no,
                'invoice' => $members->pluck('invoice.number')->filter()->unique()->implode(', ') ?: $invoice?->number, 'payment_ids' => $members->pluck('id')->all(),
                'customer' => $customers->filter()->unique()->implode(', '), 'bikes' => $bikes->filter()->unique()->values()->all(),
                'description' => $income->description, 'method' => $income->payment_method ?: 'Cash',
                'source_transaction_ids' => $group->pluck('id')->all(),
                'channel' => $income->account_id === $bankId ? 'bank' : 'cash', 'amount' => $amount,
                'in_drawer' => $income->account_id !== $bankId && ! in_array($income->funding_source, ['main', 'spare_parts'], true),
                'components' => array_map(fn ($cents) => $cents / 100, $components),
            ]);
        }

        return $rows->sortByDesc('date')->values();
    }
}
