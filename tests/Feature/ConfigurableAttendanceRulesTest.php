<?php

use App\Models\HolidayDate;
use App\Models\SalarySetting;
use App\Models\Technician;
use App\Models\TechnicianAttendance;
use App\Models\TechnicianSalarySheet;
use App\Models\User;
use App\Services\AttendanceCalculationService;
use App\Services\AttendanceImportService;
use App\Services\SalaryCalculationService;
use App\Support\StaffWorkSchedule;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->travelTo('2026-11-28 12:00:00');
    $this->actingAs(User::factory()->create());
    $this->settings = SalarySetting::firstOrCreate([])->refresh();
    $this->staff = Technician::create(['name' => 'Policy Staff', 'phone' => '0771009900', 'attendance_person_id' => 'POLICY-1',
        'salary_type' => 'Monthly', 'basic_salary' => 30000, 'daily_salary' => 1000, 'active' => true,
        'salary_period_mode' => 'normal_calendar', 'epf_eligible' => false, 'etf_eligible' => false]);
});

test('default thresholds follow individual shifts and their exact boundaries', function () {
    $calculator = app(AttendanceCalculationService::class);
    expect(StaffWorkSchedule::resolve($this->staff)['late_cutoff'])->toBe('08:15:00')
        ->and(StaffWorkSchedule::resolve($this->staff)['early_cutoff'])->toBe('16:00:00');
    foreach ([['08:14', '16:01', false, false], ['08:14', '16:41', false, false], ['08:15', '16:01', true, false], ['08:14', '16:00', false, true], ['08:14', '15:59', false, true]] as [$in, $out, $late, $early]) {
        $result = $calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, $in, $out);
        expect($result['late_minutes'] > 0)->toBe($late)->and($result['early_leave_minutes'] > 0)->toBe($early)
            ->and((float) $result['late_deduction_amount'])->toBe($late ? 50.0 : 0.0)->and((float) $result['early_leave_deduction_amount'])->toBe($early ? 50.0 : 0.0);
    }
    $this->staff->update(['work_schedule_mode' => 'custom', 'work_start_time' => '09:00', 'work_end_time' => '18:00']);
    $schedule = StaffWorkSchedule::resolve($this->staff);
    expect($schedule['late_cutoff'])->toBe('09:15:00')->and($schedule['early_cutoff'])->toBe('17:00:00');
    $result = $calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, '09:14', '17:01');
    expect($result['late_minutes'])->toBe(0)->and($result['early_leave_minutes'])->toBe(0);
    $result = $calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, '09:15', '17:00');
    expect($result['late_minutes'])->toBeGreaterThan(0)->and($result['early_leave_minutes'])->toBeGreaterThan(0);
});

test('each started quarter hour pays fifty rupees only for on-time staff', function ($out, $minutes, $amount) {
    $calculator = app(AttendanceCalculationService::class);
    $result = $calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, '08:00', $out);
    expect($result['ot_minutes'])->toBe($minutes)->and($result['ot_amount'])->toBe($amount);
    $late = $calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, '08:01', $out);
    expect($late['is_ot_eligible'])->toBeFalse()->and((float) $late['ot_amount'])->toBe(0.0);
})->with([['17:00', 15, 50.0], ['17:14', 15, 50.0], ['17:15', 30, 100.0], ['17:29', 30, 100.0], ['17:30', 45, 150.0], ['18:00', 75, 250.0]]);

test('OT respects custom staff shifts missing checkouts and configurable intervals', function () {
    $this->staff->update(['work_schedule_mode' => 'custom', 'work_start_time' => '09:00', 'work_end_time' => '18:00', 'ot_rate' => 999]);
    $calculator = app(AttendanceCalculationService::class);
    $this->settings->update(['ot_slab_minutes' => 10, 'ot_amount_per_slab' => 75]);
    $result = $calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, '09:00', '18:10');
    expect($result['ot_amount'])->toBe(150.0)->and($result['ot_minutes'])->toBe(20);
    $result = $calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, '09:00', null);
    expect($result['is_auto_checkout'])->toBeTrue()->and((float) $result['ot_amount'])->toBe(0.0);
    $this->settings->update(['ot_round_method' => 'Floor slab']);
    expect($calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, '09:00', '18:09')['ot_amount'])->toBe(0.0);
});

test('imported late arrivals and early departures replace completed groups of occurrence fees with separate half-day entries', function () {
    $csv = "Person ID,Name,Date,Check-In,Check-out\n";
    foreach (['05', '06', '07', '08', '10', '11'] as $day) {
        $csv .= "POLICY-1,Policy Staff,2026-10-{$day},09:01,17:00\n";
    }
    foreach (['12', '13', '15'] as $day) {
        $csv .= "POLICY-1,Policy Staff,2026-10-{$day},08:00,15:59\n";
    }
    $batch = app(AttendanceImportService::class)->preview(UploadedFile::fake()->createWithContent('policy.csv', $csv), auth()->id());
    $this->post(route('technicians.attendance.import.confirm', $batch))->assertSessionHasNoErrors();
    expect(TechnicianAttendance::count())->toBe(9)->and((float) TechnicianAttendance::sum('deduction_amount'))->toBe(1350.0);
    $preview = app(SalaryCalculationService::class)->generateSalaryPreview($this->staff->id, '2026-10');
    expect($preview['late_deduction'])->toBe(0.0)->and($preview['early_leave_deduction'])->toBe(0.0)
        ->and($preview['half_day_deduction'])->toBe(1500.0)->and($preview['half_days'])->toBe(3)
        ->and($preview['attendance']['timing_half_day_penalties'])->toHaveCount(3)
        ->and(array_column($preview['attendance']['timing_half_day_penalties'], 'days'))->toBe([0.5, 0.5, 0.5])
        ->and($preview['net_payable'])->toBe(28500.0);
    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-10'])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::firstOrFail();
    foreach (['technicians.salaries.show', 'technicians.salaries.slip'] as $route) {
        $this->get(route($route, $sheet))->assertOk()->assertSeeText('Late arrival #3')->assertSeeText('Late arrival #6')->assertSeeText('Early departure #3');
    }
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
});

test('counters reset by salary period and ignore holidays and existing half days', function () {
    $calculator = app(AttendanceCalculationService::class);
    foreach (['2026-09-30', '2026-10-01', '2026-10-05', '2026-10-06', '2026-10-09'] as $date) {
        $metrics = $calculator->calculateDailyAttendance($this->staff, $date, null, '09:01', '17:00');
        TechnicianAttendance::create($metrics + ['technician_id' => $this->staff->id, 'date' => $date, 'created_by' => auth()->id()]);
    }
    TechnicianAttendance::create(['technician_id' => $this->staff->id, 'date' => '2026-10-07', 'status' => 'Half Day', 'in_time' => '13:00', 'out_time' => '17:00', 'created_by' => auth()->id()]);
    $summary = app(SalaryCalculationService::class)->getAttendanceSummary($this->staff->id, '2026-10-01', '2026-10-31');
    expect($summary['late_days'])->toBe(3)->and($summary['timing_half_day_penalties'])->toHaveCount(1)
        ->and($summary['half_day_deduction'])->toBe(1000.0);
    $this->settings->update(['late_occurrences_per_half_day' => 2, 'enable_early_leave_deduction' => false]);
    $summary = app(SalaryCalculationService::class)->getAttendanceSummary($this->staff->id, '2026-10-01', '2026-10-31');
    expect($summary['timing_half_day_penalties'][0]['date'])->toBe('2026-10-05');
});

test('Friday and company holiday work each pay basic salary divided by twenty five', function () {
    HolidayDate::create(['holiday_date' => '2026-10-14', 'holiday_name' => 'Company holiday', 'holiday_type' => 'Company', 'is_active' => true, 'is_leave_enabled' => true]);
    foreach (['2026-10-09', '2026-10-14'] as $date) {
        $metrics = app(AttendanceCalculationService::class)->calculateDailyAttendance($this->staff, $date, null, '08:00', '16:00');
        TechnicianAttendance::create($metrics + ['technician_id' => $this->staff->id, 'date' => $date, 'created_by' => auth()->id()]);
    }
    $preview = app(SalaryCalculationService::class)->generateSalaryPreview($this->staff->id, '2026-10');
    expect($preview['worked_on_leave_pay'])->toBe(2400.0)->and($preview['calculation_snapshot']['earnings']['worked_on_leave_rate'])->toBe(1200.0);
    $this->settings->update(['leave_work_salary_divisor' => 30]);
    expect(app(SalaryCalculationService::class)->generateSalaryPreview($this->staff->id, '2026-10')['worked_on_leave_pay'])->toBe(2000.0);
});

test('salary settings save customizable thresholds counts OT and holiday divisor and reject invalid values', function () {
    $data = $this->settings->toArray();
    unset($data['id'], $data['created_at'], $data['updated_at']);
    $data = array_replace($data, ['group' => 'salary', 'salary_cycle_mode' => 'normal_calendar', 'slip_paper_size' => 'A4',
        'work_days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Saturday', 'Sunday'],
        'late_grace_minutes' => 45, 'early_leave_grace_minutes' => 30, 'late_occurrences_per_half_day' => 4,
        'early_occurrences_per_half_day' => 5, 'ot_slab_minutes' => 20, 'ot_amount_per_slab' => 80, 'leave_work_salary_divisor' => 28]);
    $this->post(route('system-settings.save'), $data)->assertSessionHasNoErrors()->assertSessionHas('success');
    expect($this->settings->fresh()->late_occurrences_per_half_day)->toBe(4)
        ->and(StaffWorkSchedule::resolve($this->staff)['late_cutoff'])->toBe('08:45:00');
    $this->get(route('system-settings.salary-settings'))->assertOk()->assertSeeText('Friday / Company Holiday Work')->assertSeeText('Late arrivals per half-day deduction');
    $this->post(route('system-settings.save'), array_replace($data, ['late_occurrences_per_half_day' => 0, 'ot_slab_minutes' => 0, 'leave_work_salary_divisor' => 0]))
        ->assertSessionHasErrors(['late_occurrences_per_half_day', 'ot_slab_minutes', 'leave_work_salary_divisor']);
    expect($this->settings->fresh()->late_occurrences_per_half_day)->toBe(4);
});

test('hourly regular pay uses actual OT minutes while interval OT is paid separately', function () {
    $this->staff->update(['salary_type' => 'Hourly', 'hourly_salary' => 100]);
    $this->post(route('technicians.attendance.store'), ['technician_id' => $this->staff->id, 'date' => '2026-10-05',
        'status' => 'Present', 'in_time' => '08:00', 'out_time' => '17:14'])->assertSessionHasNoErrors();
    $preview = app(SalaryCalculationService::class)->generateSalaryPreview($this->staff->id, '2026-10');
    expect($preview['attendance_salary_amount'])->toBe(900.0)->and($preview['ot_amount'])->toBe(50.0)
        ->and($preview['net_payable'])->toBe(950.0)->and($preview['half_day_deduction'])->toBe(0);
});

test('rule changes require refreshing a draft and do not rewrite finalized snapshots', function () {
    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-10'])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::firstOrFail();
    $snapshot = $sheet->calculation_snapshot;
    $this->settings->update(['late_occurrences_per_half_day' => 4]);
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasErrors('month');
    expect($sheet->fresh()->calculation_snapshot)->toBe($snapshot)->and($sheet->fresh()->status)->toBe('Draft');
    $this->post(route('technicians.salaries.refresh-attendance', $sheet), ['reason' => 'Apply new late count'])->assertSessionHasNoErrors();
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
    $snapshot = $sheet->fresh()->calculation_snapshot;
    $this->settings->update(['ot_amount_per_slab' => 75]);
    expect($sheet->fresh()->calculation_snapshot)->toBe($snapshot)->and($sheet->fresh()->status)->toBe('Finalized');
});

test('alternative hourly OT modes honor their selected pay basis', function (string $mode, float $expected) {
    $this->staff->update(['salary_type' => 'Hourly', 'hourly_salary' => 100, 'ot_rate' => 600]);
    $this->settings->update(['ot_calculation_type' => $mode, 'ot_round_method' => 'Floor slab']);
    $this->post(route('technicians.attendance.store'), ['technician_id' => $this->staff->id, 'date' => '2026-10-05',
        'status' => 'Present', 'in_time' => '08:00', 'out_time' => '17:30'])->assertSessionHasNoErrors();
    $preview = app(SalaryCalculationService::class)->generateSalaryPreview($this->staff->id, '2026-10');
    expect($preview['ot_amount'])->toBe($expected)->and($preview['net_payable'])->toBe(900.0 + $expected);
    $this->get(route('technicians.create'))->assertOk()->assertDontSee('name="late_deduction_rate"', false);
    $this->get(route('technicians.edit', $this->staff))->assertOk()->assertDontSee('name="late_deduction_rate"', false);
})->with([['Fixed amount per hour', 300.0], ['Salary-based hourly rate', 50.0]]);

test('only incomplete groups retain fees and each completed group becomes a separate half day', function (string $kind, int $count) {
    $dates = ['01', '03', '04', '05', '06', '07', '08', '10'];
    foreach (array_slice($dates, 0, $count) as $day) {
        $date = '2026-10-'.$day;
        $metrics = app(AttendanceCalculationService::class)->calculateDailyAttendance($this->staff, $date, null,
            $kind === 'late' ? '09:01' : '08:00', $kind === 'early' ? '16:00' : '17:00');
        TechnicianAttendance::create($metrics + ['technician_id' => $this->staff->id, 'date' => $date, 'created_by' => auth()->id()]);
    }
    $preview = app(SalaryCalculationService::class)->generateSalaryPreview($this->staff->id, '2026-10');
    $halfDays = intdiv($count, 3);
    $perUnitFee = $kind === 'late' ? 200.0 : 50.0;
    $fee = ($count % 3) * $perUnitFee;
    expect($preview[$kind === 'late' ? 'late_deduction' : 'early_leave_deduction'])->toBe($fee)
        ->and($preview['half_day_deduction'])->toBe($halfDays * 500.0)
        ->and($preview['half_days'])->toBe($halfDays)
        ->and($preview['attendance']['timing_fee_items'])->toHaveCount($count % 3);
    foreach ($preview['attendance']['timing_half_day_penalties'] as $penalty) {
        expect($penalty['days'])->toBe(0.5)->and($penalty['waived_fees'])->toBe($perUnitFee * 3)->and($penalty['dates'])->toHaveCount(3);
    }
})->with(['late', 'early'])->with([1, 2, 3, 4, 5, 6, 7, 8]);

test('staff overrides save independently from shifts and inherit company rules when cleared', function () {
    $data = ['name' => $this->staff->name, 'phone' => $this->staff->phone, 'active' => 1, 'basic_salary' => 30000,
        'salary_type' => 'Monthly', 'daily_salary' => 1000, 'commission_percentage' => 0, 'commission_type' => 'Manual only',
        'epf_employee_percentage' => 8, 'epf_company_percentage' => 12, 'etf_company_percentage' => 3,
        'work_schedule_mode' => 'custom', 'work_start_time' => '09:00', 'work_end_time' => '18:00',
        'late_cutoff_time' => '09:30', 'early_leave_cutoff_time' => '17:30', 'late_fee' => 75, 'early_leave_fee' => 25];
    $this->put(route('technicians.update', $this->staff), $data)->assertSessionHasNoErrors();
    $this->staff->refresh();
    $schedule = StaffWorkSchedule::resolve($this->staff);
    expect($schedule['late_cutoff'])->toBe('09:30:00')->and($schedule['early_cutoff'])->toBe('17:30:00')
        ->and($schedule['late_fee'])->toBe(75.0)->and($schedule['early_fee'])->toBe(25.0);
    $metrics = app(AttendanceCalculationService::class)->calculateDailyAttendance($this->staff, '2026-10-05', null, '09:30', '17:30');
    expect($metrics['late_deduction_amount'])->toBe(75.0)->and($metrics['early_leave_deduction_amount'])->toBe(25.0);
    $this->get(route('technicians.edit', $this->staff))->assertOk()->assertSeeText('Individual Late / Early Rules');
    $this->put(route('technicians.update', $this->staff), array_replace($data, ['late_cutoff_time' => null, 'early_leave_cutoff_time' => null, 'late_fee' => 0, 'early_leave_fee' => null]))->assertSessionHasNoErrors();
    $schedule = StaffWorkSchedule::resolve($this->staff->fresh());
    expect($schedule['late_cutoff'])->toBe('09:15:00')->and($schedule['early_cutoff'])->toBe('17:00:00')
        ->and($schedule['late_fee'])->toBe(0.0)->and($schedule['early_fee'])->toBe(50.0);
    $this->putJson(route('technicians.update', $this->staff), array_replace($data, ['late_cutoff_time' => '08:30']))
        ->assertUnprocessable()->assertJsonValidationErrors('late_cutoff_time');
    $this->putJson(route('technicians.update', $this->staff), array_replace($data, ['late_fee' => -1]))
        ->assertUnprocessable()->assertJsonValidationErrors('late_fee');
});

test('late and early counters stay separate and use the staff fees for remainders', function () {
    $this->staff->update(['late_fee' => 75, 'early_leave_fee' => 25]);
    foreach (['05', '06'] as $day) {
        $metrics = app(AttendanceCalculationService::class)->calculateDailyAttendance($this->staff, '2026-10-'.$day, null, '09:01', '16:00');
        TechnicianAttendance::create($metrics + ['technician_id' => $this->staff->id, 'date' => '2026-10-'.$day, 'created_by' => auth()->id()]);
    }
    $preview = app(SalaryCalculationService::class)->generateSalaryPreview($this->staff->id, '2026-10');
    expect($preview['late_deduction'])->toBe(600.0)->and($preview['early_leave_deduction'])->toBe(50.0)
        ->and($preview['half_day_deduction'])->toBe(0.0);
    $metrics = app(AttendanceCalculationService::class)->calculateDailyAttendance($this->staff, '2026-10-07', null, '09:01', '17:00');
    TechnicianAttendance::create($metrics + ['technician_id' => $this->staff->id, 'date' => '2026-10-07', 'created_by' => auth()->id()]);
    $preview = app(SalaryCalculationService::class)->generateSalaryPreview($this->staff->id, '2026-10');
    expect($preview['late_deduction'])->toBe(0.0)->and($preview['early_leave_deduction'])->toBe(50.0)
        ->and($preview['half_day_deduction'])->toBe(500.0)
        ->and($preview['attendance']['timing_half_day_penalties'][0]['waived_fees'])->toBe(900.0);
});

test('arrival within opening minute including seconds qualifies for 15-minute interval OT while 08:01 gets zero', function () {
    $calculator = app(AttendanceCalculationService::class);
    $onTimeSeconds = $calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, '08:00:45', '17:23:00');
    expect($onTimeSeconds['is_ot_eligible'])->toBeTrue()
        ->and($onTimeSeconds['actual_ot_minutes'])->toBe(23)
        ->and($onTimeSeconds['ot_minutes'])->toBe(30)
        ->and((float) $onTimeSeconds['ot_amount'])->toBe(100.0);

    $early = $calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, '07:55:00', '17:09:00');
    expect($early['is_ot_eligible'])->toBeTrue()
        ->and($early['ot_minutes'])->toBe(15)
        ->and((float) $early['ot_amount'])->toBe(50.0);

    $lateOneMinute = $calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, '08:01:00', '17:23:00');
    expect($lateOneMinute['is_ot_eligible'])->toBeFalse()
        ->and((float) $lateOneMinute['ot_amount'])->toBe(0.0);
});

test('saving salary settings recalculates unlocked attendance records for OT eligibility', function () {
    $this->settings->update(['opening_time' => '07:59 AM']);
    $this->post(route('technicians.attendance.store'), [
        'technician_id' => $this->staff->id,
        'date' => '2026-11-17',
        'status' => 'Present',
        'in_time' => '08:00',
        'out_time' => '17:23',
    ])->assertSessionHasNoErrors();

    $record = TechnicianAttendance::firstOrFail();
    expect($record->is_ot_eligible)->toBeFalse()->and((float) $record->ot_amount)->toBe(0.0);

    $data = $this->settings->fresh()->toArray();
    unset($data['id'], $data['created_at'], $data['updated_at']);
    $data = array_replace($data, [
        'group' => 'salary',
        'salary_cycle_mode' => 'normal_calendar',
        'slip_paper_size' => 'A4',
        'opening_time' => '08:00 AM',
        'work_days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Saturday', 'Sunday'],
    ]);

    $this->post(route('system-settings.save'), $data)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $record->refresh();
    expect($record->is_ot_eligible)->toBeTrue()
        ->and($record->actual_ot_minutes)->toBe(23)
        ->and($record->ot_minutes)->toBe(30)
        ->and((float) $record->ot_amount)->toBe(100.0);
});

test('missing both punches marks working days absent, keeps Friday and paid leave free, and auto-fills missing check-in from staff opening time', function () {
    $calculator = app(AttendanceCalculationService::class);

    // 1. Working day with no in/out times => Absent
    $workingAbsent = $calculator->calculateDailyAttendance($this->staff, '2026-11-21', 'Present', null, null);
    expect($workingAbsent['status'])->toBe('Absent')
        ->and((float) $workingAbsent['deduction_amount'])->toBe(1000.0);

    // 2. Friday (weekly leave) with no in/out times => Weekly Leave (0 deduction)
    $friday = $calculator->calculateDailyAttendance($this->staff, '2026-11-20', null, null, null);
    expect($friday['status'])->toBe('Weekly Leave')
        ->and((float) $friday['deduction_amount'])->toBe(0.0);

    // 3. Explicit Paid Leave with no in/out times => Paid Leave (0 deduction)
    $paidLeave = $calculator->calculateDailyAttendance($this->staff, '2026-11-24', 'Paid Leave', null, null);
    expect($paidLeave['status'])->toBe('Paid Leave')
        ->and((float) $paidLeave['deduction_amount'])->toBe(0.0);

    // 4. Forgot check-in on default schedule => auto-selects default opening time (08:00:00)
    $defaultCheckIn = $calculator->calculateDailyAttendance($this->staff, '2026-11-18', 'Present', null, '17:00');
    expect($defaultCheckIn['in_time'])->toBe('08:00:00')
        ->and($defaultCheckIn['is_auto_checkin'])->toBeTrue()
        ->and($defaultCheckIn['status'])->toBe('Present')
        ->and($defaultCheckIn['working_hours'])->toBe(9.0);

    // 5. Forgot check-in on staff-specific schedule => auto-selects staff custom start time (09:00:00)
    $this->staff->update(['work_schedule_mode' => 'custom', 'work_start_time' => '09:00', 'work_end_time' => '18:00']);
    $customCheckIn = $calculator->calculateDailyAttendance($this->staff, '2026-11-19', null, null, '18:00');
    expect($customCheckIn['in_time'])->toBe('09:00:00')
        ->and($customCheckIn['is_auto_checkin'])->toBeTrue()
        ->and($customCheckIn['status'])->toBe('Present')
        ->and($customCheckIn['working_hours'])->toBe(9.0);

    // 6. Attendance import preview auto-fills missing check-in from staff schedule and defaults empty working rows to Absent unless Paid Leave in file
    HolidayDate::create(['holiday_date' => '2026-11-24', 'holiday_name' => 'Poya Holiday', 'holiday_type' => 'Poya', 'is_active' => true, 'is_leave_enabled' => true]);
    $csv = implode("\n", [
        'Person ID,Name,Date,Attendance Status,Check-In,Check-out',
        'POLICY-1,Policy Staff,2026-11-16,Normal,,18:00',
        'POLICY-1,Policy Staff,2026-11-17,Normal,,',
        'POLICY-1,Policy Staff,2026-11-20,Normal,,',
        'POLICY-1,Policy Staff,2026-11-23,Paid Leave,,',
    ]);
    $batch = app(AttendanceImportService::class)->preview(UploadedFile::fake()->createWithContent('auto-open.csv', $csv), auth()->id());
    expect($batch->preview_data[0]['check_in'])->toBe('09:00:00')
        ->and($batch->preview_data[0]['schedule_filled_in'])->toBeTrue()
        ->and($batch->preview_data[1]['mark_leave'])->toBeFalse()
        ->and($batch->preview_data[1]['row_colour'])->toBe('bg-rose-50')
        ->and($batch->preview_data[2]['shop_day']['kind'])->toBe('weekly')
        ->and($batch->preview_data[3]['mark_leave'])->toBeTrue()
        ->and($batch->preview_data[3]['row_colour'])->toBe('bg-amber-50');

    $this->get(route('technicians.attendance.index', ['month' => '2026-11', 'batch' => $batch->id]))
        ->assertOk()
        ->assertSee('data-import-summary', false)
        ->assertSee('id="attendance-salary-rules"', false)
        ->assertSeeText('Live Uploaded Import Preview');

    $this->post(route('technicians.attendance.import.confirm', $batch))->assertRedirect()->assertSessionHasNoErrors();
    $this->get(route('technicians.attendance.index', ['month' => '2026-11', 'technician' => $this->staff->id]))
        ->assertOk()
        ->assertDontSee('data-import-summary', false)
        ->assertSeeText('Auto (scheduled open)')
        ->assertSeeText('Holidays (filtered)')
        ->assertSeeText('Half days (filtered)')
        ->assertSeeText('Early leave (filtered)')
        ->assertSeeText('Auto check-in (filtered)')
        ->assertSeeText('Auto checkout (filtered)');

    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-11'])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::latest('id')->firstOrFail();
    expect((int) $sheet->auto_checkin_days)->toBe(1);

    $this->get(route('technicians.salaries.show', $sheet))
        ->assertOk()
        ->assertSeeText('Auto check-in');

    $this->get(route('technicians.salaries.slip', $sheet))
        ->assertOk()
        ->assertSeeText('Holidays')
        ->assertDontSeeText('Auto check-in')
        ->assertDontSeeText('Auto checkout')
        ->assertSeeText('Employee signature')
        ->assertSeeText('Confirmed: Payment received');
});

test('early leave charges 50 per 15-min interval before cutoff, converts 3 days to half day, and shows office-only details on slip', function () {
    $calculator = app(AttendanceCalculationService::class);
    foreach ([['16:01', 0.0], ['16:00', 50.0], ['15:46', 50.0], ['15:45', 100.0], ['15:31', 100.0], ['15:30', 150.0]] as [$out, $expected]) {
        $metrics = $calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, '08:00', $out);
        expect((float) $metrics['early_leave_deduction_amount'])->toBe($expected);
    }

    // Create 4 early-leave days (50 + 100 + 50 waived into 1 half day, 4th at 15:40 = 100 remaining) and 1 late day
    foreach ([['2026-10-05', '08:00', '15:50'], ['2026-10-06', '08:00', '15:40'], ['2026-10-07', '08:00', '15:59'], ['2026-10-08', '08:00', '15:40'], ['2026-10-10', '08:20', '17:00']] as [$date, $in, $out]) {
        $metrics = $calculator->calculateDailyAttendance($this->staff, $date, null, $in, $out);
        TechnicianAttendance::create($metrics + ['technician_id' => $this->staff->id, 'date' => $date, 'created_by' => auth()->id()]);
    }

    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-10'])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::latest('id')->firstOrFail();

    expect((float) $sheet->early_leave_deduction)->toBe(100.0)
        ->and((float) $sheet->late_deduction)->toBe(50.0)
        ->and((float) $sheet->half_day_deduction)->toBe(500.0)
        ->and(data_get($sheet->calculation_snapshot, 'attendance_summary.timing_half_day_penalties.0.waived_fees'))->toEqual(200.0);

    $this->get(route('technicians.salaries.slip', $sheet))
        ->assertOk()
        ->assertSee('no-print', false)
        ->assertSeeText('Office Reference Only')
        ->assertSeeText('Total: 4')
        ->assertSeeText('Total: 1')
        ->assertSeeText('Converted to Half Day: 1')
        ->assertSeeText('View Details')
        ->assertSeeText('05 Oct 2026')
        ->assertSeeText('06 Oct 2026')
        ->assertSeeText('10 Oct 2026')
        ->assertSeeText('Early departure #3');
});

test('late coming charges 50 per 15-min interval starting from 08:15 without pre-09:01 half-day conversion and converts 3 post-09:00 arrivals per staff shift', function () {
    $calculator = app(AttendanceCalculationService::class);

    foreach ([
        ['08:14', 0.0],
        ['08:15', 50.0],
        ['08:30', 50.0],
        ['08:31', 100.0],
        ['08:45', 100.0],
        ['08:46', 150.0],
        ['09:00', 150.0],
        ['09:01', 200.0],
        ['09:15', 200.0],
        ['09:16', 250.0],
    ] as [$in, $expected]) {
        $metrics = $calculator->calculateDailyAttendance($this->staff, '2026-10-05', null, $in, '17:00');
        expect((float) $metrics['late_deduction_amount'])->toBe($expected);
    }

    // Default 08:00 AM schedule: 3 arrivals in 08:15-09:00 stay Rs. 50 + 100 + 150 = 300 with 0 half days;
    // 3 arrivals after 09:00 (09:01=200, 09:16=250, 09:05=200) convert into 1 half day while keeping the 300 fees.
    foreach ([
        ['2026-10-05', '08:15'],
        ['2026-10-06', '08:31'],
        ['2026-10-07', '09:00'],
        ['2026-10-08', '09:01'],
        ['2026-10-10', '09:16'],
        ['2026-10-11', '09:05'],
    ] as [$date, $in]) {
        $metrics = $calculator->calculateDailyAttendance($this->staff, $date, null, $in, '17:00');
        TechnicianAttendance::create($metrics + ['technician_id' => $this->staff->id, 'date' => $date, 'created_by' => auth()->id()]);
    }

    $preview = app(SalaryCalculationService::class)->generateSalaryPreview($this->staff->id, '2026-10');
    expect($preview['late_deduction'])->toBe(300.0)
        ->and($preview['half_day_deduction'])->toBe(500.0)
        ->and($preview['half_days'])->toBe(1)
        ->and($preview['attendance']['late_half_day_count'])->toBe(1)
        ->and($preview['attendance']['timing_half_day_penalties'][0]['waived_fees'])->toBe(650.0);

    // Custom 09:00 AM opening staff shifts half-day threshold to 10:01 AM (09:15-10:00 escalates 50/100/150 with no conversion; 3x at 10:01+ converts to 1 half day).
    TechnicianAttendance::query()->delete();
    $this->staff->update(['work_schedule_mode' => 'custom', 'work_start_time' => '09:00', 'work_end_time' => '18:00']);
    foreach ([
        ['2026-10-05', '09:15', 50.0],
        ['2026-10-06', '09:31', 100.0],
        ['2026-10-07', '10:00', 150.0],
        ['2026-10-08', '10:01', 200.0],
        ['2026-10-10', '10:16', 250.0],
        ['2026-10-11', '10:05', 200.0],
    ] as [$date, $in, $expectedDailyFee]) {
        $metrics = $calculator->calculateDailyAttendance($this->staff, $date, null, $in, '18:00');
        expect((float) $metrics['late_deduction_amount'])->toBe($expectedDailyFee);
        TechnicianAttendance::create($metrics + ['technician_id' => $this->staff->id, 'date' => $date, 'created_by' => auth()->id()]);
    }

    $customPreview = app(SalaryCalculationService::class)->generateSalaryPreview($this->staff->id, '2026-10');
    expect($customPreview['late_deduction'])->toBe(300.0)
        ->and($customPreview['half_day_deduction'])->toBe(500.0)
        ->and($customPreview['attendance']['late_half_day_count'])->toBe(1)
        ->and($customPreview['attendance']['timing_half_day_penalties'][0]['waived_fees'])->toBe(650.0);
});
