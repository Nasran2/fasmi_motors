<?php

use App\Models\SalaryCycleSetting;
use App\Models\SalarySetting;
use App\Models\Technician;
use App\Models\TechnicianAttendance;
use App\Models\TechnicianDeduction;
use App\Models\TechnicianSalarySheet;
use App\Models\User;
use App\Services\AttendanceImportService;
use App\Services\SalaryBalanceService;
use App\Services\SalaryCalculationService;
use App\Services\SalaryCycleService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    Carbon::setTestNow('2026-11-30 12:00:00');
    $this->actingAs(User::factory()->create());
    $this->staff = Technician::create(['name' => 'Month End Staff', 'phone' => '0700555100', 'active' => true,
        'salary_type' => 'Monthly', 'basic_salary' => 30000, 'daily_salary' => 1000,
        'commission_type' => 'Manual only', 'epf_eligible' => false, 'etf_eligible' => false]);
});

afterEach(fn () => Carbon::setTestNow());

it('defaults to exactly one carried day for every month including leap years', function ($month, $start, $end, $days) {
    $period = app(SalaryCycleService::class)->getSalaryPeriod($month, $this->staff);
    expect(SalaryCycleSetting::current()->salary_cycle_mode)->toBe('month_end')
        ->and($period['salary_cycle_mode'])->toBe('month_end')
        ->and($period['salary_period_start'])->toBe($start)->and($period['salary_period_end'])->toBe($end)
        ->and($period['salary_period_days'])->toBe($days)
        ->and($period['carried_from_previous_month_days'])->toBe(1)
        ->and($period['carried_to_next_month_days'])->toBe(1)
        ->and($period['excluded_dates'])->toBe([Carbon::parse($month)->endOfMonth()->toDateString()]);
})->with([
    ['2026-01', '2025-12-31', '2026-01-30', 31],
    ['2026-02', '2026-01-31', '2026-02-27', 28],
    ['2026-03', '2026-02-28', '2026-03-30', 31],
    ['2026-04', '2026-03-31', '2026-04-29', 30],
    ['2026-05', '2026-04-30', '2026-05-30', 31],
    ['2026-06', '2026-05-31', '2026-06-29', 30],
    ['2026-07', '2026-06-30', '2026-07-30', 31],
    ['2026-08', '2026-07-31', '2026-08-30', 31],
    ['2026-09', '2026-08-31', '2026-09-29', 30],
    ['2026-10', '2026-09-30', '2026-10-30', 31],
    ['2026-11', '2026-10-31', '2026-11-29', 30],
    ['2026-12', '2026-11-30', '2026-12-30', 31],
    ['2024-02', '2024-01-31', '2024-02-28', 29],
    ['2024-03', '2024-02-29', '2024-03-30', 31],
]);

it('counts every date once across consecutive month end periods', function () {
    $previous = null;
    foreach (range(0, 48) as $offset) {
        $month = Carbon::parse('2023-01-01')->addMonthsNoOverflow($offset);
        $period = app(SalaryCycleService::class)->getSalaryPeriod($month, $this->staff);
        if ($previous) {
            expect(Carbon::parse($previous['salary_period_end'])->addDay()->toDateString())->toBe($period['salary_period_start']);
        }
        $previous = $period;
    }
});

it('opens imports beginning on the previous month last day in the correct salary month', function () {
    $csv = "Person ID,Name,Date,Check-In,Check-out\n1001,Month End Staff,2026-10-31,08:00,17:00\n1001,Month End Staff,2026-11-29,08:00,17:00\n";
    $batch = app(AttendanceImportService::class)->preview(UploadedFile::fake()->createWithContent('month-end.csv', $csv), auth()->id(), $this->staff->id);
    expect($batch->month->toDateString())->toBe('2026-11-01');
    $cycles = app(SalaryCycleService::class);
    expect($cycles->salaryMonthForDate('2026-11-30')->toDateString())->toBe('2026-12-01')
        ->and($cycles->salaryMonthForDate('2024-02-29')->toDateString())->toBe('2024-03-01');
});

it('carries deductions dated on the last day into the next salary month', function () {
    $rows = [];
    foreach (['2026-11-29', '2026-11-30'] as $date) {
        foreach (['manual', 'salary_old_balance'] as $source) {
            $rows[$date][$source] = TechnicianDeduction::create(['technician_id' => $this->staff->id, 'deduction_date' => $date,
                'deduction_name' => 'Boundary deduction', 'source_type' => $source, 'amount' => 1000, 'status' => 'pending', 'created_by' => auth()->id()])->id;
        }
    }
    $pending = app(SalaryCalculationService::class)->getTechnicianPendingDeductions($this->staff->id, '2026-11');
    expect(array_column($pending['items'], 'id'))->toBe([$rows['2026-11-29']['manual']]);
    $balances = app(SalaryBalanceService::class);
    expect(array_column($balances->items($this->staff->id, '2026-11'), 'id'))->toBe([$rows['2026-11-29']['salary_old_balance']])
        ->and(array_column($balances->items($this->staff->id, '2026-12'), 'id'))->toContain($rows['2026-11-30']['salary_old_balance']);
});

it('uses the same boundary dates in preview attendance exports history details slips and monthly reports', function () {
    foreach (['2026-10-30', '2026-10-31', '2026-11-29', '2026-11-30'] as $date) {
        TechnicianAttendance::create(['technician_id' => $this->staff->id, 'date' => $date, 'status' => 'Present',
            'working_minutes' => 480, 'working_hours' => 8, 'ot_amount' => 100, 'created_by' => auth()->id()]);
    }
    $this->getJson(route('technicians.salaries.preview', ['technician_id' => $this->staff->id, 'month' => '2026-11']))->assertOk()
        ->assertJsonPath('salary_period_start', '2026-10-31')->assertJsonPath('salary_period_end', '2026-11-29')
        ->assertJsonPath('attendance.present_days', 2)->assertJsonPath('ot_amount', 200);
    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-11'])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::firstOrFail();
    expect($sheet->period_start->toDateString())->toBe('2026-10-31')->and($sheet->period_end->toDateString())->toBe('2026-11-29');
    $this->get(route('technicians.salaries', ['month' => '2026-11']))->assertOk()
        ->assertViewHas('salaryFilters', fn ($f) => $f['from'] === '2026-10-31' && $f['to'] === '2026-11-29');
    $this->get(route('technicians.history', ['technician' => $this->staff->id, 'month' => '2026-11']))->assertOk()
        ->assertViewHas('technician', fn ($staff) => $staff->attendance->count() === 2);
    foreach (['technicians.salaries.show', 'technicians.salaries.slip'] as $route) {
        $this->get(route($route, $sheet))->assertOk()->assertSeeText('31 Oct 2026')->assertSeeText('29 Nov 2026');
    }
    $this->get(route('technicians.salaries.slip', $sheet))
        ->assertOk()
        ->assertSee('margin: 8mm', false)
        ->assertSee('fitPayslipToSinglePage', false);
    $this->get(route('technicians.salaries.show', $sheet))
        ->assertOk()
        ->assertSee('badge-sent', false)
        ->assertSee('text-green-600', false);
    $this->get(route('technicians.attendance.index', ['month' => '2026-11']))->assertOk()
        ->assertViewHas('records', fn ($rows) => $rows->total() === 2)
        ->assertViewHas('from', fn ($date) => $date->toDateString() === '2026-10-31')
        ->assertViewHas('to', fn ($date) => $date->toDateString() === '2026-11-29');
    $export = $this->get(route('technicians.attendance.export', ['month' => '2026-11', 'format' => 'csv']))->assertOk();
    $csv = file_get_contents($export->baseResponse->getFile()->getPathname());
    expect($csv)->toContain('2026-10-31', '2026-11-29')->not->toContain('2026-10-30', '2026-11-30');
    $this->get(route('reports.attendance', ['date_range' => 'this_month']))->assertOk()
        ->assertViewHas('rows', fn ($rows) => $rows->total() === 2 && $rows->pluck('date')->map->toDateString()->sort()->values()->all() === ['2026-10-31', '2026-11-29']);
    // The next salary sheet starts on November 30 and must not enter November's report.
    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-12'])->assertSessionHasNoErrors();
    $this->get(route('reports.salary', ['date_range' => 'this_month', 'status' => 'Draft']))->assertOk()
        ->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $sheet->id);
});

it('recalculates an existing calendar draft into the new period and retains described adjustments', function () {
    $this->staff->update(['salary_period_mode' => 'normal_calendar']);
    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-11',
        'manual_additions' => 500, 'addition_name' => 'Performance bonus'])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::firstOrFail();
    foreach (['2026-10-31', '2026-11-30'] as $date) {
        TechnicianAttendance::create(['technician_id' => $this->staff->id, 'date' => $date, 'status' => 'Present',
            'in_time' => '08:00:00', 'out_time' => '17:00:00', 'created_by' => auth()->id()]);
    }
    $this->staff->update(['salary_period_mode' => 'system_default']);
    $this->get(route('technicians.salaries.show', $sheet))->assertOk()->assertSeeText('The salary period has changed to 31 Oct 2026 to 29 Nov 2026');
    $this->post(route('technicians.salaries.refresh-attendance', $sheet), ['reason' => 'Apply corrected month end salary period'])->assertSessionHasNoErrors();
    $sheet->refresh();
    expect($sheet->period_start->toDateString())->toBe('2026-10-31')->and($sheet->period_end->toDateString())->toBe('2026-11-29')
        ->and($sheet->status)->toBe('Draft')->and((float) $sheet->manual_additions)->toBe(500.0)
        ->and($sheet->additions->first()->addition_name)->toBe('Performance bonus')
        ->and(array_column($sheet->calculation_snapshot['attendance_records'], 'date'))->toBe(['2026-10-31'])
        ->and(data_get($sheet->calculation_snapshot, 'recalculations.0.previous_period_start'))->toBe('2026-11-01');
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
});

it('rejects draft period changes that would reuse finalized attendance and rolls back all changes', function () {
    $this->staff->update(['salary_period_mode' => 'normal_calendar']);
    foreach (['2026-10', '2026-11'] as $month) {
        $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => $month])->assertSessionHasNoErrors();
    }
    [$october, $november] = TechnicianSalarySheet::orderBy('id')->get()->all();
    $this->post(route('technicians.salaries.finalize', $october))->assertSessionHasNoErrors();
    $snapshot = $november->calculation_snapshot;
    $this->staff->update(['salary_period_mode' => 'system_default']);
    $this->post(route('technicians.salaries.refresh-attendance', $november), ['reason' => 'Apply month end boundary'])->assertSessionHasErrors('reason');
    expect($november->fresh()->calculation_snapshot)->toBe($snapshot)
        ->and($november->fresh()->period_start->toDateString())->toBe('2026-11-01')
        ->and($october->fresh()->period_end->toDateString())->toBe('2026-10-31');
});

it('shows month_end option in salary settings and preserves month-end period after saving settings and recalculating', function () {
    $page = $this->get(route('system-settings.salary-settings'))->assertOk();
    $page->assertSee('value="month_end"', false)
        ->assertSee('Month-End Cycle');

    $settings = SalarySetting::firstOrCreate([])->fresh()->toArray();
    unset($settings['id'], $settings['created_at'], $settings['updated_at']);
    $settings = array_replace($settings, [
        'group' => 'salary',
        'salary_cycle_mode' => 'month_end',
        'slip_paper_size' => 'A4',
        'work_days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
    ]);

    $this->post(route('system-settings.save'), $settings)->assertSessionHasNoErrors();
    expect(SalaryCycleSetting::current()->salary_cycle_mode)->toBe('month_end');

    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-11'])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::firstOrFail();

    $this->post(route('technicians.salaries.refresh-attendance', $sheet), ['reason' => 'Recalculate after updating salary settings'])->assertSessionHasNoErrors();
    $sheet->refresh();

    expect($sheet->period_start->toDateString())->toBe('2026-10-31')
        ->and($sheet->period_end->toDateString())->toBe('2026-11-29')
        ->and($sheet->salary_cycle_mode)->toBe('month_end');
});
