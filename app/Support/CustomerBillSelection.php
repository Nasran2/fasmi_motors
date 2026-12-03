<?php

namespace App\Support;

use App\Models\JobCard;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CustomerBillSelection
{
    public static function attributes(Request $request, JobCard $job): array
    {
        if (! $request->has('balance_selection_present')) {
            return [];
        }

        $data = $request->validate([
            'excluded_balance_invoice_ids' => ['sometimes', 'array', 'max:1000'],
            'excluded_balance_invoice_ids.*' => ['required', 'integer', 'distinct', Rule::in(PreviousCustomerBalance::forJob($job, includeSettled: true)->pluck('invoice_id')->all())],
        ]);

        return ['excluded_balance_invoice_ids' => array_map('intval', $data['excluded_balance_invoice_ids'] ?? [])];
    }
}
