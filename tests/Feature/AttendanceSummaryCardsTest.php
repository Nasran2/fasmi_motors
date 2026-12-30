<?php

use App\Models\HolidayDate;
use App\Models\SalarySetting;
use App\Models\Technician;
use App\Models\TechnicianAttendance;
use App\Models\TechnicianSalarySheet;
use App\Models\User;
use App\Services\AttendanceReportSummaryService;
use App\Support\AttendanceSummaryCards;
use Carbon\Carbon;

beforeEach(function () {
    $this->travelTo('2026-12-01 12:00:00');
    $this->actingAs(User::factory()->create());
    $this->settings = SalarySetting::firstOrCreate([]);
    $this->settings->update(['work_days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Saturday', 'Sunday'],
        'late_deduction_type' => 'Fixed amount', 'early_leave_deduction_type' => 'Fixed amount', 'enable_half_day' => false]);
    $this->staff = Technician::create(['name' => 'Summary Staff', 'phone' => '0771009090', 'salary_type' => 'Monthly',
        'salary_period_mode' => 'normal_calendar', 'basic_salary' => 30000, 'daily_salary' => 1000,
        'commission_type' => 'Manual only', 'epf_eligible' => false, 'etf_eligible' => false, 'active' => true]);
    HolidayDate::create(['holiday_name' => 'Test public holiday', 'holiday_date' => '2026-11-12', 'holiday_type' => 'Public Holiday', 'is_active' => true, 'is_leave_enabled' => true]);
    foreach ([
        ['2026-11-01', 'Present', 540, ['in_time' => '08:00', 'out_time' => '17:00', 'ot_minutes' => 15, 'ot_hours' => .25, 'ot_amount' => 50, 'is_auto_checkin' => true]],
        ['2026-11-02', 'Half Day', 240, []],
        ['2026-11-03', 'Late', 480, ['in_time' => '09:01', 'out_time' => '17:00', 'late_minutes' => 61]],
        ['2026-11-04', 'Early Leave', 450, ['in_time' => '08:00', 'out_time' => '15:30', 'early_leave_minutes' => 90, 'is_auto_checkout' => true]],
        ['2026-11-05', 'Paid Leave', 0, []],
        ['2026-11-06', 'Weekly Leave', 0, ['is_leave_day' => true, 'leave_type' => 'Weekly Leave']],
        ['2026-11-07', 'Absent', 0, []],
        ['2026-11-12', 'Holiday', 0, ['is_leave_day' => true, 'leave_type' => 'Public Holiday']],
        ['2026-11-13', 'Worked on Leave Day', 540, ['worked_on_leave_day' => true, 'is_leave_day' => true, 'ot_minutes' => 180, 'ot_hours' => 3, 'ot_amount' => 600]],
    ] as [$date, $status, $minutes, $extra]) {
        TechnicianAttendance::create($extra + ['technician_id' => $this->staff->id, 'date' => $date, 'status' => $status,
            'working_minutes' => $minutes, 'working_hours' => $minutes / 60, 'created_by' => auth()->id()]);
    }
});

function attendanceCardValues(array $cards): array
{
    return collect($cards)->pluck('value', 'label')->all();
}

test('attendance print cards include the payslip summary with weighted half days and calendar totals', function () {
    $records = TechnicianAttendance::with('technician')->get();
    $cards = app(AttendanceReportSummaryService::class)->cards($records, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'), $this->staff);
    $values = attendanceCardValues($cards);
    expect($values)->toMatchArray([
        'Working days' => 25.0, 'Present' => 4.5, 'Absent / unpaid' => 1.5,
        'Leave days' => 4.0, 'Holidays' => 1, 'Half days' => 1.0, 'Late days' => 1, 'Early leave' => 1,
        'Worked on leave' => 1, 'Worked hours' => '37.50', 'OT hours' => '3.25',
        'Paid leave' => 1.0, 'Total OT Amount' => 'Rs. 650.00',
    ])->not->toHaveKeys(['Total Records', 'Total Deductions', 'Auto check-in', 'Auto checkout']);
    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-11'])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::where('technician_id', $this->staff->id)->sole();
    foreach (AttendanceSummaryCards::fromSalarySheet($sheet) as $label => $value) {
        if ((float) $value !== 0.0) {
            expect((float) str_replace(',', '', (string) $values[$label]))->toBe((float) $value);
        } else {
            expect($values)->not->toHaveKey($label);
        }
    }
    TechnicianAttendance::where('status', 'Half Day')->update(['status' => 'Absent']);
    expect(AttendanceSummaryCards::fromSalarySheet($sheet)['Half days'])->toBe(1.0);
    $this->get(route('technicians.salaries.slip', $sheet))->assertOk()
        ->assertSeeText('Half days')->assertSeeText('Working days')
        ->assertDontSeeText('Auto check-in')->assertDontSeeText('Auto checkout');
});

test('filtered export cards use only the requested staff dates and status', function () {
    $other = Technician::create(['name' => 'Other staff', 'phone' => '0771009091', 'salary_type' => 'Monthly', 'basic_salary' => 30000]);
    TechnicianAttendance::create(['technician_id' => $other->id, 'date' => '2026-11-02', 'status' => 'Present', 'working_minutes' => 600, 'working_hours' => 10, 'created_by' => auth()->id()]);
    $captured = null;
    view()->composer('technicians.exports.attendance-pdf', function ($view) use (&$captured) {
        $captured = $view->getData();
    });
    $this->get(route('technicians.attendance.export', ['filter_type' => 'range', 'from' => '2026-11-01', 'to' => '2026-11-03',
        'technician' => $this->staff->id, 'status' => 'Half Day', 'format' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
    $values = attendanceCardValues($captured['attendanceCards']);
    expect($values)->toBe(['Working days' => 3.0, 'Present' => .5, 'Absent / unpaid' => .5, 'Half days' => 1.0,
        'Worked hours' => '4.00']);
    expect($captured['records'])->toHaveCount(1)->and($captured['records']->first()->technician_id)->toBe($this->staff->id);
});

test('all staff totals add each staff member once and empty selected staff still has calendar working days', function () {
    $other = Technician::create(['name' => 'Second staff', 'phone' => '0771009092', 'salary_type' => 'Monthly', 'basic_salary' => 30000]);
    TechnicianAttendance::create(['technician_id' => $other->id, 'date' => '2026-11-02', 'status' => 'Present', 'working_minutes' => 600, 'working_hours' => 10, 'created_by' => auth()->id()]);
    $service = app(AttendanceReportSummaryService::class);
    $from = Carbon::parse('2026-11-01');
    $to = Carbon::parse('2026-11-30');
    $all = attendanceCardValues($service->cards(TechnicianAttendance::with('technician')->get(), $from, $to));
    expect($all)->toMatchArray(['Working days' => 50.0, 'Present' => 5.5, 'Worked hours' => '47.50'])->not->toHaveKey('Total Records');
    $empty = attendanceCardValues($service->cards(collect(), $from, $to, $other));
    expect($empty)->toBe(['Working days' => 25.0, 'Leave days' => 4.0, 'Holidays' => 1]);
    expect($service->cards(collect(), $from, $to))->toBe([]);

    $minuteRows = TechnicianAttendance::with('technician')->where('date', '2026-11-02')->get();
    foreach ($minuteRows as $row) {
        $row->working_minutes = 1;
        $row->ot_minutes = 1;
    }
    $minutes = attendanceCardValues($service->cards($minuteRows, $from, $to));
    expect($minutes)->toMatchArray(['Worked hours' => '0.03', 'OT hours' => '0.03']);
});

test('attendance cards include half days converted from late occurrences without changing payroll records', function () {
    $this->settings->update(['late_deduction_type' => 'Half day per occurrences', 'enable_late_deduction' => true, 'late_occurrences_per_half_day' => 3]);
    foreach (['2026-11-08', '2026-11-09'] as $date) {
        TechnicianAttendance::create(['technician_id' => $this->staff->id, 'date' => $date, 'status' => 'Late', 'in_time' => '09:01',
            'out_time' => '17:00', 'late_minutes' => 61, 'working_minutes' => 480, 'working_hours' => 8, 'created_by' => auth()->id()]);
    }
    $before = TechnicianAttendance::orderBy('id')->get()->toArray();
    $cards = attendanceCardValues(app(AttendanceReportSummaryService::class)->cards(TechnicianAttendance::with('technician')->get(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'), $this->staff));
    expect($cards)->toMatchArray(['Half days' => 2.0, 'Present' => 6.0, 'Late days' => 3, 'Absent / unpaid' => 2.0, 'Leave days' => 4.0]);
    expect(TechnicianAttendance::orderBy('id')->get()->toArray())->toBe($before)->and(TechnicianSalarySheet::count())->toBe(0);
});

test('leave days count weekly shop closing days only while holidays stay separate and half days add 0.5 to absent days without double deduction', function () {
    HolidayDate::create(['holiday_name' => 'December Poya', 'holiday_date' => '2026-12-23', 'holiday_type' => 'Poya Holiday', 'is_active' => true, 'is_leave_enabled' => true]);
    $dailyStaff = Technician::create([
        'name' => 'Chamara Daily', 'phone' => '0771009999', 'salary_type' => 'Daily',
        'salary_period_mode' => 'normal_calendar', 'basic_salary' => 75000, 'daily_salary' => 3000,
        'commission_type' => 'Manual only', 'epf_eligible' => false, 'etf_eligible' => false, 'active' => true,
    ]);

    foreach (\Carbon\CarbonPeriod::create('2026-12-01', '2026-12-31') as $day) {
        if ($day->isFriday()) {
            TechnicianAttendance::create(['technician_id' => $dailyStaff->id, 'date' => $day->toDateString(), 'status' => 'Weekly Leave', 'is_leave_day' => true, 'leave_type' => 'Weekly Leave', 'created_by' => auth()->id()]);
        } elseif ($day->toDateString() === '2026-12-23') {
            TechnicianAttendance::create(['technician_id' => $dailyStaff->id, 'date' => $day->toDateString(), 'status' => 'Holiday', 'is_leave_day' => true, 'leave_type' => 'Poya Holiday', 'created_by' => auth()->id()]);
        } elseif ($day->toDateString() === '2026-12-10') {
            TechnicianAttendance::create(['technician_id' => $dailyStaff->id, 'date' => $day->toDateString(), 'status' => 'Half Day', 'working_minutes' => 240, 'working_hours' => 4, 'created_by' => auth()->id()]);
        } else {
            TechnicianAttendance::create(['technician_id' => $dailyStaff->id, 'date' => $day->toDateString(), 'status' => 'Present', 'working_minutes' => 540, 'working_hours' => 9, 'created_by' => auth()->id()]);
        }
    }

    $this->post(route('technicians.salaries.store'), ['technician_id' => $dailyStaff->id, 'month' => '2026-12'])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::where('technician_id', $dailyStaff->id)->sole();
    $cards = AttendanceSummaryCards::fromSalarySheet($sheet);

    // 31 days in Dec 2026 = 4 Fridays + 1 Poya + 26 working days. 1 Half Day -> 25.5 Present, 0.5 Absent/unpaid.
    expect($cards['Working days'])->toBe(26.0)
        ->and($cards['Leave days'])->toBe(4.0)
        ->and($cards['Holidays'])->toBe(1)
        ->and($cards['Present'])->toBe(25.5)
        ->and($cards['Absent / unpaid'])->toBe(0.5)
        ->and($cards['Half days'])->toBe(1.0)
        ->and((float) $sheet->half_day_deduction)->toBe(1500.0)
        ->and((float) $sheet->no_pay_deduction)->toBe(0.0);
});
