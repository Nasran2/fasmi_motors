<?php

namespace App\Support;

use App\Models\TechnicianSalarySheet;

/** Shared attendance labels for report cards and the saved payslip summary. */
final class AttendanceSummaryCards
{
    /** @return array<string, int|float> */
    public static function fromSummary(array $summary): array
    {
        return [
            'Working days' => 0 + (float) ($summary['total_working_days'] ?? 0),
            'Present' => 0 + (float) ($summary['present_days'] ?? 0),
            'Absent / unpaid' => 0 + (float) ($summary['absent_days'] ?? 0),
            'Leave days' => 0 + (float) ($summary['leave_days'] ?? 0),
            'Holidays' => (int) ($summary['public_holiday_days'] ?? 0) + (int) ($summary['poya_leave_days'] ?? 0) + (int) ($summary['custom_holiday_days'] ?? 0),
            'Half days' => 0 + (float) ($summary['half_days'] ?? 0),
            'Late days' => (int) ($summary['late_days'] ?? 0),
            'Early leave' => (int) ($summary['early_leave_days'] ?? 0),
            'Worked on leave' => (int) ($summary['worked_on_leave_days'] ?? 0),
            'Worked hours' => 0 + (float) ($summary['total_worked_hours'] ?? 0),
            'OT hours' => 0 + (float) ($summary['total_ot_hours'] ?? 0),
            'Auto check-in' => (int) ($summary['auto_checkin_days'] ?? 0),
            'Auto checkout' => (int) ($summary['auto_checkout_days'] ?? 0),
            'Paid leave' => 0 + (float) ($summary['approved_leave_days'] ?? 0),
        ];
    }

    /** Payslips retain the saved figures even if attendance is edited later. */
    public static function fromSalarySheet(TechnicianSalarySheet $sheet): array
    {
        return self::fromSummary([
            'total_working_days' => $sheet->total_working_days,
            'present_days' => $sheet->total_present_days,
            'absent_days' => $sheet->total_absent_days,
            'leave_days' => $sheet->leave_days,
            'public_holiday_days' => $sheet->public_holiday_days,
            'poya_leave_days' => $sheet->poya_holiday_days,
            'custom_holiday_days' => $sheet->custom_holiday_days,
            'half_days' => $sheet->half_days,
            'late_days' => $sheet->late_days,
            'early_leave_days' => $sheet->early_leave_days,
            'worked_on_leave_days' => $sheet->worked_on_leave_days,
            'total_worked_hours' => $sheet->total_worked_hours,
            'total_ot_hours' => $sheet->total_ot_hours,
            'auto_checkin_days' => $sheet->auto_checkin_days ?? data_get($sheet->calculation_snapshot, 'attendance_summary.auto_checkin_days', collect(data_get($sheet->calculation_snapshot, 'attendance_records', []))->where('is_auto_checkin', true)->count()),
            'auto_checkout_days' => $sheet->auto_checkout_days,
            'approved_leave_days' => data_get($sheet->calculation_snapshot, 'attendance_summary.approved_leave_days', $sheet->approved_leave_days ?? 0),
        ]);
    }
}
