<?php

use App\Models\JobCard;
use App\Models\TechnicianBikeDeduction;
use App\Services\SalaryCycleService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;

return new class extends Migration
{
    public function up(): void
    {
        JobCard::whereNotNull('bill_date')->chunkById(200, function ($jobs) {
            foreach ($jobs as $job) {
                $billDate = $job->bill_date?->toDateString();
                if ($billDate && $job->created_at?->toDateString() !== $billDate) {
                    $job->created_at = Carbon::parse($billDate)->setTimeFrom($job->created_at ?? now());
                    $job->saveQuietly();
                }
            }
        });

        $salaryCycle = app(SalaryCycleService::class);
        TechnicianBikeDeduction::with(['technician', 'jobCard', 'invoice'])
            ->where('status', 'Active')
            ->where('deducted_amount', '<=', 0)
            ->chunkById(200, function ($plans) use ($salaryCycle) {
                foreach ($plans as $plan) {
                    $billDate = $plan->jobCard?->bill_date ?? $plan->invoice?->bill_date;
                    if (! $billDate || ! $plan->technician) {
                        continue;
                    }
                    $targetMonth = $salaryCycle->salaryMonthForDate($billDate, $plan->technician)->startOfMonth()->toDateString();
                    $start = $plan->start_month?->toDateString();
                    $next = $plan->next_deduction_month?->toDateString();
                    if ($start === $next && $next !== null && $next > $targetMonth) {
                        $plan->update([
                            'start_month' => $targetMonth,
                            'next_deduction_month' => $targetMonth,
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Intentional no-op: keep synced created dates and repair deduction months.
    }
};
