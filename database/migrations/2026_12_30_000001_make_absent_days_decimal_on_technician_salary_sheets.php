<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('technician_salary_sheets', function (Blueprint $table) {
            $table->decimal('absent_days', 8, 2)->default(0)->change();
        });

        DB::table('technician_salary_sheets')
            ->where('status', 'Draft')
            ->orderBy('id')
            ->each(function (object $sheet): void {
                $expectedOldLeave = round(
                    (float) $sheet->weekly_leave_days
                    + (float) $sheet->public_holiday_days
                    + (float) $sheet->poya_holiday_days
                    + (float) $sheet->custom_holiday_days
                    + (float) $sheet->approved_leave_days
                    + ((float) $sheet->half_days * 0.5),
                    2
                );
                if (round((float) $sheet->leave_days, 2) !== $expectedOldLeave) {
                    return;
                }

                $newLeaveDays = round((float) $sheet->weekly_leave_days, 2);
                $halfDayAbsent = round((float) $sheet->half_days * 0.5, 2);
                $baseAbsent = round((float) $sheet->total_absent_days, 2);
                $newAbsentDays = round($baseAbsent + $halfDayAbsent, 2);

                $updates = [
                    'leave_days' => $newLeaveDays,
                    'absent_days' => $newAbsentDays,
                    'total_absent_days' => $newAbsentDays,
                ];

                $snapshot = json_decode((string) $sheet->calculation_snapshot, true);
                if (is_array($snapshot)) {
                    if (isset($snapshot['attendance_summary']) && is_array($snapshot['attendance_summary'])) {
                        $snapshot['attendance_summary']['leave_days'] = $newLeaveDays;
                        $snapshot['attendance_summary']['absent_days'] = $newAbsentDays;
                        $snapshot['attendance_summary']['unpaid_absent_days'] ??= (int) $baseAbsent;
                    }
                    $updates['calculation_snapshot'] = json_encode($snapshot);
                }

                DB::table('technician_salary_sheets')->where('id', $sheet->id)->update($updates);
            });
    }

    public function down(): void
    {
        Schema::table('technician_salary_sheets', function (Blueprint $table) {
            $table->unsignedSmallInteger('absent_days')->default(0)->change();
        });
    }
};
