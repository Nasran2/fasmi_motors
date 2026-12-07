<?php

namespace App\Services;

use App\Models\Technician;
use App\Support\AttendanceSummaryCards;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class AttendanceReportSummaryService
{
    public function __construct(private readonly SalaryCalculationService $salaries) {}

    public function cards(Collection $records, CarbonInterface $from, CarbonInterface $to, ?Technician $selectedStaff = null): array
    {
        $staff = $records->pluck('technician')->filter()->keyBy('id');
        if ($selectedStaff) {
            $staff->put($selectedStaff->id, $selectedStaff);
        }
        $groups = $records->groupBy('technician_id');
        $totals = [];
        foreach ($staff as $person) {
            // Reuse payroll's calendar, weighted half days and late/early conversions,
            // but use only the records selected by the report's filters.
            $summary = $this->salaries->getAttendanceSummary($person->id, $from, $to, $groups->get($person->id, collect()));
            foreach ($summary as $key => $value) {
                if (is_numeric($value)) {
                    $totals[$key] = ($totals[$key] ?? 0) + $value;
                }
            }
        }
        // Round the combined minutes once so multi-staff totals remain accurate.
        $totals['total_worked_hours'] = round(($totals['total_worked_minutes'] ?? 0) / 60, 2);
        $totals['total_ot_hours'] = round(($totals['total_ot_minutes'] ?? 0) / 60, 2);
        $cards = [['label' => 'Total Records', 'value' => $records->count()]];
        foreach (AttendanceSummaryCards::fromSummary($totals) as $label => $value) {
            $cards[] = ['label' => $label, 'value' => in_array($label, ['Worked hours', 'OT hours'], true) ? number_format($value, 2) : $value];
        }
        $cards[] = ['label' => 'Total OT Amount', 'value' => 'Rs. '.number_format((float) $records->sum('ot_amount'), 2)];
        $cards[] = ['label' => 'Total Deductions', 'value' => 'Rs. '.number_format((float) $records->sum('deduction_amount'), 2)];

        return $cards;
    }
}
