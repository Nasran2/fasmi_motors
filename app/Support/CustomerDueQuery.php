<?php

namespace App\Support;

use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class CustomerDueQuery
{
    public static function rules(array $filters = []): array
    {
        return [
            'q' => 'nullable|string|max:150',
            'date_type' => 'nullable|in:bill_date,due_date',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d'.(! empty($filters['from']) ? '|after_or_equal:from' : ''),
            'minimum' => 'nullable|numeric|min:0|max:999999999999.99',
            'status' => 'nullable|in:overdue',
        ];
    }

    public static function build(array $filters = []): Builder
    {
        $query = Invoice::query()->whereNotIn('status', ['Cancelled', 'Paid'])
            ->where('invoice_type', '!=', 'Quotation')->whereNull('parts_deleted_at')->where('due_amount', '>', 0);

        foreach (preg_split('/\s+/', trim($filters['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $clean = preg_replace('/[^A-Za-z0-9]/', '', $word);
            $query->where(function (Builder $match) use ($word, $clean) {
                $match->where('number', 'like', "%{$word}%");
                foreach (['bike', 'jobCard.intake.bike', 'jobCard.quickBike'] as $relation) {
                    $match->orWhereHas($relation, function (Builder $bike) use ($word, $clean) {
                        $bike->where('number', 'like', "%{$word}%");
                        if ($clean !== '') {
                            $bike->orWhereRaw("replace(replace(number, '-', ''), ' ', '') like ?", ["%{$clean}%"]);
                        }
                    });
                }
                foreach (['customer', 'bike.customer', 'jobCard.intake.bike.customer', 'jobCard.quickCustomer'] as $relation) {
                    $match->orWhereHas($relation, function (Builder $customer) use ($word, $clean) {
                        $customer->where('name', 'like', "%{$word}%")->orWhere('phone', 'like', "%{$word}%");
                        if ($clean !== '') {
                            $customer->orWhereRaw("replace(replace(phone, '-', ''), ' ', '') like ?", ["%{$clean}%"]);
                        }
                    });
                }
                $match->orWhereHas('jobCard', fn (Builder $job) => $job
                    ->where('is_quick_job', true)->where('quick_bike_details->number', 'like', "%{$word}%"));
            });
        }

        $dateColumn = ($filters['date_type'] ?? 'bill_date') === 'due_date'
            ? 'due_date' : DB::raw('COALESCE(invoices.bill_date, invoices.created_at)');

        return $query
            ->when(! empty($filters['from']), fn (Builder $query) => $query->whereDate($dateColumn, '>=', $filters['from']))
            ->when(! empty($filters['to']), fn (Builder $query) => $query->whereDate($dateColumn, '<=', $filters['to']))
            ->when(isset($filters['minimum']), fn (Builder $query) => $query->where('due_amount', '>=', $filters['minimum']))
            ->when(($filters['status'] ?? null) === 'overdue', fn (Builder $query) => $query->whereDate('due_date', '<', today()));
    }
}
