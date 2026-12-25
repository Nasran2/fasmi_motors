<?php

namespace App\Http\Controllers;

use App\Services\Sms\CustomerDueSmsService;
use App\Support\CustomerDueQuery;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CustomerDueSmsController extends Controller
{
    public function preview(Request $request, CustomerDueSmsService $sms)
    {
        $data = $request->validate([
            'mode' => 'nullable|in:selected,filtered',
            'invoice_ids' => 'required_unless:mode,filtered|array|min:1|max:1000', 'invoice_ids.*' => 'required|integer|distinct',
            'template' => 'required|string|max:1000',
            'filters' => 'nullable|array',
        ]);

        $ids = $data['invoice_ids'] ?? [];
        if (($data['mode'] ?? 'selected') === 'filtered') {
            $input = $data['filters'] ?? [];
            $filters = validator($input, CustomerDueQuery::rules($input))->validate();
            $ids = CustomerDueQuery::build($filters)->orderBy('id')->limit(1001)->pluck('id')->all();
            if (! $ids || count($ids) > 1000) {
                throw ValidationException::withMessages(['filters' => ! $ids
                    ? 'No outstanding bills match these filters.'
                    : 'More than 1,000 bills match. Narrow the date range or search before sending.']);
            }
        }

        return response()->json($sms->prepare($ids, $data['template']));
    }

    public function send(Request $request, CustomerDueSmsService $sms)
    {
        $data = $request->validate(['token' => 'required|uuid', 'recipient_key' => 'required|string|max:80']);

        return response()->json($sms->send($data['token'], $data['recipient_key']));
    }
}
