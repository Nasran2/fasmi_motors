<?php

namespace App\Services;

use App\Models\SalarySetting;
use App\Models\Technician;
use App\Support\StaffPayRate;
use App\Support\StaffWorkSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceTimingPenaltyService
{
    public function summarize(Technician $staff, Collection $records, array $closedDates, SalarySetting $settings): array
    {
        $schedule = StaffWorkSchedule::resolve($staff, $settings);
        $amount = round(StaffPayRate::daily($staff) / 2, 2);
        $attendanceCalculator = app(AttendanceCalculationService::class);
        $result = [
            'late' => 0,
            'early' => 0,
            'penalties' => [],
            'late_fee' => 0.0,
            'early_fee' => 0.0,
            'fee_items' => [],
            'occurrences' => ['late' => [], 'early' => []],
        ];
        $pending = ['late' => [], 'early' => []];
        $retained = ['late' => [], 'early' => []];
        $convertible = ['late' => 0, 'early' => 0];
        $lateHalfDayTime = $schedule['late_half_day_cutoff'];
        foreach ($records->sortBy('date') as $row) {
            if ($row->is_leave_day || isset($closedDates[$row->date->toDateString()])
                || ! in_array($row->status, ['Present', 'Late', 'Early Leave', 'Auto Closed'], true)) {
                continue;
            }
            $date = $row->date->toDateString();
            foreach (['late' => ['in_time', 'late_cutoff', 'enable_late_deduction', 'late_deduction_type', 'late_occurrences_per_half_day'],
                'early' => ['out_time', 'early_cutoff', 'enable_early_leave_deduction', 'early_leave_deduction_type', 'early_occurrences_per_half_day']] as $kind => [$punch, $cutoff, $enabled, $type, $frequency]) {
                if (! $row->$punch) {
                    continue;
                }
                $time = Carbon::parse($date.' '.$row->$punch)->startOfMinute();
                $threshold = Carbon::parse($date.' '.$schedule[$cutoff])->startOfMinute();
                if (! ($kind === 'late' ? $time->gte($threshold) : $time->lte($threshold))) {
                    continue;
                }
                $result[$kind]++;
                $halfDayThreshold = $kind === 'late' ? Carbon::parse($date.' '.$lateHalfDayTime)->startOfMinute() : $threshold;
                $fee = $settings->$type === 'Half day per occurrences'
                    ? ($kind === 'late'
                        ? $attendanceCalculator->lateIntervalFee($time, $threshold, $halfDayThreshold, $schedule['late_fee'], $settings)
                        : $attendanceCalculator->earlyLeaveIntervalFee($time, $threshold, $schedule['early_fee'], $settings))
                    : $schedule[$kind.'_fee'];
                $countsTowardHalfDay = $kind === 'early' || $time->gt($halfDayThreshold);

                $occurrenceIndex = count($result['occurrences'][$kind]);
                $result['occurrences'][$kind][$occurrenceIndex] = [
                    'date' => $date,
                    'time' => $row->$punch,
                    'occurrence' => $result[$kind],
                    'amount' => $fee,
                    'counts_toward_half_day' => $countsTowardHalfDay,
                    'converted_to_half_day' => false,
                    'penalty_label' => null,
                    'half_day_amount' => 0.0,
                ];

                if ($staff->salary_type === 'Hourly' || ! $settings->$enabled || $settings->$type !== 'Half day per occurrences') {
                    continue;
                }
                $entry = [
                    'date' => $date,
                    'kind' => $kind,
                    'attendance_id' => $row->id,
                    'amount' => $fee,
                    'occurrence_index' => $occurrenceIndex,
                ];
                if (! $countsTowardHalfDay) {
                    $retained[$kind][] = $entry;
                    continue;
                }
                $convertible[$kind]++;
                $pending[$kind][] = $entry;
                if (count($pending[$kind]) === max(1, (int) $settings->$frequency)) {
                    $label = ($kind === 'late' ? 'Late arrival' : 'Early departure').' #'.$convertible[$kind];
                    $result['penalties'][] = [
                        'date' => $date,
                        'kind' => $kind,
                        'occurrence' => $convertible[$kind],
                        'description' => $label,
                        'days' => 0.5,
                        'amount' => $amount,
                        'waived_fees' => round(array_sum(array_column($pending[$kind], 'amount')), 2),
                        'dates' => array_column($pending[$kind], 'date'),
                    ];
                    foreach ($pending[$kind] as $item) {
                        $result['occurrences'][$kind][$item['occurrence_index']]['converted_to_half_day'] = true;
                        $result['occurrences'][$kind][$item['occurrence_index']]['penalty_label'] = $label;
                        $result['occurrences'][$kind][$item['occurrence_index']]['half_day_amount'] = $amount;
                    }
                    $pending[$kind] = [];
                }
            }
        }

        foreach (['late', 'early'] as $kind) {
            $items = array_merge($retained[$kind], $pending[$kind]);
            $result[$kind.'_fee'] = round(array_sum(array_column($items, 'amount')), 2);
            $result['fee_items'] = array_merge($result['fee_items'], array_map(fn ($item) => [
                'date' => $item['date'],
                'kind' => $item['kind'],
                'attendance_id' => $item['attendance_id'],
                'amount' => $item['amount'],
            ], $items));
        }

        return $result;
    }
}
