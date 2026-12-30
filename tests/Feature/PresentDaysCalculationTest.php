<?php

use App\Exports\TechnicianAttendanceExport;
use App\Models\HolidayDate;
use App\Models\LeaveHolidaySetting;
use App\Models\SalarySetting;
use App\Models\Technician;
use App\Models\TechnicianAttendance;
use App\Models\TechnicianSalarySheet;
use App\Models\User;
use App\Services\AttendanceCalculationService;
use App\Services\SalaryCalculationService;
use App\Support\AttendanceSummaryCards;

beforeEach(function () {
    $this->travelTo('2026-12-30 12:00:00');
    $this->actingAs(User::factory()->create());
    SalarySetting::firstOrCreate([])->update([
        'work_days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Saturday', 'Sunday'],
        'enable_half_day' => false,
        'late_deduction_type' => 'Fixed amount',
        'early_leave_deduction_type' => 'Fixed amount',
    ]);
    LeaveHolidaySetting::updateOrCreate(['key' => 'weekly_leave_days'], ['value' => json_encode(['Friday'])]);
});

test('centralized present days calculation handles half days, worked leave, auto closed, and non-working statuses dynamically', function (array $statuses, float|int $expectedPresent) {
    $staff = Technician::create([
        'name' => 'Matrix Staff', 'phone' => '0772000001', 'salary_type' => 'Daily',
        'basic_salary' => 42000, 'daily_salary' => 1400, 'active' => true,
    ]);

    foreach ($statuses as $index => $status) {
        TechnicianAttendance::create([
            'technician_id' => $staff->id,
            'date' => \Carbon\Carbon::parse('2026-12-01')->addDays($index)->toDateString(),
            'status' => $status,
            'working_minutes' => in_array($status, AttendanceCalculationService::HALF_DAY_STATUSES, true) ? 240 : (in_array($status, AttendanceCalculationService::FULL_PRESENT_STATUSES, true) ? 540 : 0),
            'working_hours' => in_array($status, AttendanceCalculationService::HALF_DAY_STATUSES, true) ? 4 : (in_array($status, AttendanceCalculationService::FULL_PRESENT_STATUSES, true) ? 9 : 0),
            'created_by' => auth()->id(),
        ]);
    }

    $records = TechnicianAttendance::where('technician_id', $staff->id)->get();
    expect(AttendanceCalculationService::countPresentDays($records))->toBe($expectedPresent);

    $summary = app(AttendanceCalculationService::class)->calculateAttendanceMonthSummary($staff, '2026-12');
    expect($summary['present_days'])->toBe($expectedPresent)
        ->and($summary['worked_days'])->toBe($expectedPresent);
})->with([
    'no half days with worked leave and auto closed' => [['Present', 'Auto Closed', 'Worked on Leave Day', 'Absent', 'Paid Leave', 'Holiday'], 3],
    'single morning half day yields 0.5' => [['Present', 'Morning Half Day', 'Absent'], 1.5],
    'single evening half day yields 0.5' => [['Present', 'Auto Closed', 'Evening Half Day', 'No Pay Leave', 'Not Worked'], 2.5],
    'two half days yield whole increment without double count' => [['Present', 'Morning Half Day', 'Evening Half Day', 'Worked on Leave Day', 'Auto Closed'], 4],
    'three half days yield decimal fraction' => [['Present', 'Half Day', 'Morning Half Day', 'Evening Half Day'], 2.5],
    '26.5 fractional total' => [array_merge(array_fill(0, 26, 'Present'), ['Morning Half Day']), 26.5],
]);

test('staff attendance dashboard, exports, reports, salary preview, and slip compute Kavishka scenario dynamically without double deductions', function () {
    HolidayDate::create([
        'holiday_name' => 'Poya day', 'holiday_date' => '2026-12-23',
        'holiday_type' => 'Poya Holiday', 'is_active' => true, 'is_leave_enabled' => true,
    ]);

    $kavishka = Technician::create([
        'name' => 'Kavishka', 'phone' => '0772000011', 'salary_type' => 'Daily',
        'salary_period_mode' => 'month_end_last_day', 'basic_salary' => 42000, 'daily_salary' => 1400,
        'epf_eligible' => false, 'etf_eligible' => false, 'active' => true,
    ]);

    // 30 Nov 2026 to 30 Dec 2026 (31 days):
    // 12 Present, 9 Auto Closed, 4 Worked on Leave Day, 1 Morning Half Day, 1 Evening Half Day, 3 Absent, 1 Holiday (Not Worked)
    $dates = collect(\Carbon\CarbonPeriod::create('2026-11-30', '2026-12-30'))->map->toDateString()->values();
    $plan = array_merge(
        array_fill(0, 12, 'Present'),
        array_fill(0, 9, 'Auto Closed'),
        array_fill(0, 2, 'Worked on Leave Day'),
        ['Not Worked'],
        ['Worked on Leave Day', 'Worked on Leave Day'],
        ['Morning Half Day', 'Evening Half Day'],
        array_fill(0, 3, 'Absent')
    );

    $otAttached = false;
    foreach ($dates as $i => $date) {
        $status = $plan[$i];
        $isHalf = in_array($status, AttendanceCalculationService::HALF_DAY_STATUSES, true);
        $isAbsent = $status === 'Absent';
        $isWorked = in_array($status, AttendanceCalculationService::PRESENT_STATUSES, true);
        $extra = [];
        if ($status === 'Worked on Leave Day') {
            $extra = ['worked_on_leave_day' => true, 'is_leave_day' => true, 'is_auto_checkin' => true, 'is_auto_checkout' => true];
        } elseif ($status === 'Auto Closed') {
            $extra = ['is_auto_checkout' => true];
        } elseif ($status === 'Morning Half Day') {
            $extra = ['late_minutes' => 120, 'deduction_amount' => 700, 'half_day_deduction_amount' => 700];
        } elseif ($status === 'Evening Half Day') {
            $extra = ['early_leave_minutes' => 120, 'deduction_amount' => 700, 'half_day_deduction_amount' => 700];
        } elseif ($isAbsent) {
            $extra = ['deduction_amount' => 1400];
        } elseif ($status === 'Not Worked') {
            $extra = ['is_leave_day' => true, 'leave_type' => 'Poya Holiday'];
        }
        if ($status === 'Present' && ! $otAttached) {
            $extra += ['ot_minutes' => 30, 'ot_hours' => 0.5, 'ot_amount' => 100];
            $otAttached = true;
        }

        TechnicianAttendance::create($extra + [
            'technician_id' => $kavishka->id,
            'date' => $date,
            'status' => $status,
            'working_minutes' => $isHalf ? 240 : ($isWorked ? 570 : 0),
            'working_hours' => $isHalf ? 4.0 : ($isWorked ? 9.5 : 0.0),
            'created_by' => auth()->id(),
        ]);
    }

    $expectedPresent = array_sum(array_map(fn ($s) => AttendanceCalculationService::presentWeight($s), $plan));
    expect($expectedPresent)->toBe(26.0);

    // 1. Staff Attendance Dashboard (custom salary month filter: Nov 30 - Dec 30)
    $dashboard = $this->get(route('technicians.attendance.index', [
        'filter_type' => 'month', 'month' => '2026-12', 'technician' => $kavishka->id,
    ]))->assertOk();
    $stats = $dashboard->viewData('stats');
    expect((float) $stats['present'])->toBe($expectedPresent)
        ->and($stats['absent'])->toBe(3)
        ->and($stats['holidays'])->toBe(1)
        ->and($stats['half_days'])->toBe(2)
        ->and($stats['worked_on_leave'])->toBe(4);

    // Status + date range filters keep decimal 0.5 precision
    $morningFiltered = $this->get(route('technicians.attendance.index', [
        'filter_type' => 'range', 'from' => '2026-11-30', 'to' => '2026-12-30',
        'technician' => $kavishka->id, 'status' => 'Morning Half Day',
    ]))->assertOk();
    expect($morningFiltered->viewData('stats')['present'])->toBe(0.5);

    // Single day filter on Evening Half Day
    $dayFiltered = $this->get(route('technicians.attendance.index', [
        'filter_type' => 'day', 'date' => $dates[27], 'technician' => $kavishka->id,
    ]))->assertOk();
    expect($dayFiltered->viewData('stats')['present'])->toBe(0.5);

    // 2. Attendance Report preserves exact decimal/26 count
    $report = $this->get(route('reports.attendance', [
        'from' => '2026-11-30', 'to' => '2026-12-30', 'technician' => $kavishka->id,
    ]))->assertOk();
    expect((float) $report->viewData('stats')['present'])->toBe($expectedPresent);

    $halfDayReport = $this->get(route('reports.attendance', [
        'from' => '2026-11-30', 'to' => '2026-12-30', 'technician' => $kavishka->id, 'status' => 'Morning Half Day',
    ]))->assertOk()->assertSeeText('0.5');
    expect($halfDayReport->viewData('stats')['present'])->toBe(0.5);

    // 3. Salary preview & payslip: half-days are deducted ONCE via half_day_deduction, never double-deducted as no_pay
    $preview = $this->getJson(route('technicians.salaries.preview', [
        'technician_id' => $kavishka->id, 'month' => '2026-12',
    ]))->assertOk();
    expect((float) $preview->json('attendance.present_days'))->toBe($expectedPresent)
        ->and((float) $preview->json('half_day_deduction'))->toBe(1400.0)
        ->and((float) $preview->json('no_pay_deduction'))->toBe(4200.0);

    $this->post(route('technicians.salaries.store'), [
        'technician_id' => $kavishka->id, 'month' => '2026-12',
    ])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::where('technician_id', $kavishka->id)->sole();
    expect((float) $sheet->total_present_days)->toBe($expectedPresent)
        ->and(AttendanceSummaryCards::fromSalarySheet($sheet)['Present'])->toBe($expectedPresent);

    $this->get(route('technicians.salaries.slip', $sheet))->assertOk()->assertSeeText('26');

    // 4. PDF & Excel / CSV exports
    $capturedPdf = null;
    view()->composer('technicians.exports.attendance-pdf', function ($view) use (&$capturedPdf) {
        $capturedPdf = $view->getData();
    });
    $this->get(route('technicians.attendance.export', [
        'filter_type' => 'month', 'month' => '2026-12', 'technician' => $kavishka->id, 'format' => 'pdf',
    ]))->assertOk()->assertHeader('content-type', 'application/pdf');
    expect((float) collect($capturedPdf['attendanceCards'])->firstWhere('label', 'Present')['value'])->toBe($expectedPresent);

    $this->get(route('technicians.attendance.export', [
        'filter_type' => 'month', 'month' => '2026-12', 'technician' => $kavishka->id, 'format' => 'excel',
    ]))->assertOk();

    $export = new TechnicianAttendanceExport(
        TechnicianAttendance::with('technician')->where('technician_id', $kavishka->id)
    );
    $excelSum = $export->query()->get()->sum(fn ($row) => $export->map($row)[12]);
    expect((float) $excelSum)->toBe($expectedPresent);
});

test('daily salary basic equals daily rate times period working days while monthly basic stays fixed', function () {
    HolidayDate::create([
        'holiday_name' => 'Poya day', 'holiday_date' => '2026-12-23',
        'holiday_type' => 'Poya Holiday', 'is_active' => true, 'is_leave_enabled' => true,
    ]);

    $ihab = Technician::create([
        'name' => 'Ihab Daily', 'phone' => '0773000003', 'salary_type' => 'Daily',
        'salary_period_mode' => 'month_end_last_day', 'basic_salary' => 65000, 'daily_salary' => 2600,
        'epf_eligible' => false, 'etf_eligible' => false, 'active' => true,
    ]);
    $monthly = Technician::create([
        'name' => 'Monthly Peer', 'phone' => '0773000009', 'salary_type' => 'Monthly',
        'salary_period_mode' => 'month_end_last_day', 'basic_salary' => 65000, 'daily_salary' => 2600,
        'epf_eligible' => false, 'etf_eligible' => false, 'active' => true,
    ]);

    $workingDates = collect(\Carbon\CarbonPeriod::create('2026-11-30', '2026-12-30'))
        ->reject(fn ($d) => $d->isFriday() || $d->toDateString() === '2026-12-23')
        ->map->toDateString()
        ->values();
    expect($workingDates)->toHaveCount(26);

    // Scenario 1: All 26 working days present -> Basic = 26 * 2600 = 67,600, Absent = 0, Net = 67,600
    foreach ($workingDates as $date) {
        TechnicianAttendance::create(['technician_id' => $ihab->id, 'date' => $date, 'status' => 'Present', 'working_minutes' => 540, 'working_hours' => 9, 'created_by' => auth()->id()]);
        TechnicianAttendance::create(['technician_id' => $monthly->id, 'date' => $date, 'status' => 'Present', 'working_minutes' => 540, 'working_hours' => 9, 'created_by' => auth()->id()]);
    }

    $daily26 = app(SalaryCalculationService::class)->generateSalaryPreview($ihab->id, '2026-12');
    $monthly26 = app(SalaryCalculationService::class)->generateSalaryPreview($monthly->id, '2026-12');
    expect($daily26['attendance_salary_amount'])->toBe(67600.0)
        ->and($daily26['no_pay_deduction'])->toBe(0.0)
        ->and($daily26['net_payable'])->toBe(67600.0)
        ->and($monthly26['attendance_salary_amount'])->toBe(65000.0)
        ->and($monthly26['net_payable'])->toBe(65000.0);

    // Scenario 2: 22 worked, 4 absent -> Basic = 67,600, Unpaid deduction = 4 * 2600 = 10,400, Net = 57,200 (22 * 2600)
    foreach ($workingDates->take(4) as $date) {
        TechnicianAttendance::where('technician_id', $ihab->id)->where('date', $date)->update(['status' => 'Absent', 'deduction_amount' => 2600]);
        TechnicianAttendance::where('technician_id', $monthly->id)->where('date', $date)->update(['status' => 'Absent', 'deduction_amount' => 2600]);
    }
    $this->post(route('technicians.salaries.store'), ['technician_id' => $ihab->id, 'month' => '2026-12'])->assertSessionHasNoErrors();
    $ihabSheet = TechnicianSalarySheet::where('technician_id', $ihab->id)->sole();
    expect((float) $ihabSheet->base_earnings)->toBe(67600.0)
        ->and((float) $ihabSheet->no_pay_deduction)->toBe(10400.0)
        ->and((float) $ihabSheet->net_payable)->toBe(57200.0);
    $this->get(route('technicians.salaries.slip', $ihabSheet))->assertOk()
        ->assertSeeText('67,600.00')->assertSeeText('10,400.00');

    // Monthly peer keeps fixed 65,000 basic - 10,400 = 54,600
    $monthly22 = app(SalaryCalculationService::class)->generateSalaryPreview($monthly->id, '2026-12');
    expect($monthly22['attendance_salary_amount'])->toBe(65000.0)
        ->and($monthly22['no_pay_deduction'])->toBe(10400.0)
        ->and($monthly22['net_payable'])->toBe(54600.0);

    // Scenario 3: 25 worked (1 absent) -> 65,000; 23 worked (3 absent) -> 59,800
    TechnicianAttendance::where('technician_id', $ihab->id)->whereIn('date', $workingDates->take(3))->update(['status' => 'Present', 'deduction_amount' => 0]);
    $daily25 = app(SalaryCalculationService::class)->generateSalaryPreview($ihab->id, '2026-12');
    expect($daily25['attendance_salary_amount'])->toBe(67600.0)->and($daily25['no_pay_deduction'])->toBe(2600.0)->and($daily25['net_payable'])->toBe(65000.0);

    TechnicianAttendance::where('technician_id', $ihab->id)->whereIn('date', $workingDates->take(3))->update(['status' => 'Absent', 'deduction_amount' => 2600]);
    TechnicianAttendance::where('technician_id', $ihab->id)->where('date', $workingDates[3])->update(['status' => 'Present', 'deduction_amount' => 0]);
    $daily23 = app(SalaryCalculationService::class)->generateSalaryPreview($ihab->id, '2026-12');
    expect($daily23['attendance_salary_amount'])->toBe(67600.0)->and($daily23['no_pay_deduction'])->toBe(7800.0)->and($daily23['net_payable'])->toBe(59800.0);
});
