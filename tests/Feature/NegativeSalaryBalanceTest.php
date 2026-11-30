<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\SalaryBalanceRecovery;
use App\Models\Technician;
use App\Models\TechnicianAdvance;
use App\Models\TechnicianAttendance;
use App\Models\TechnicianDeduction;
use App\Models\TechnicianSalarySheet;
use App\Models\User;
use App\Services\SalaryBalanceService;

beforeEach(function () {
    $this->travelTo('2026-11-30 12:00:00');
    $this->actingAs(User::factory()->create());
    $this->staff = Technician::create(['name' => 'Negative Salary Staff', 'phone' => '0700605000', 'active' => true,
        'salary_type' => 'Monthly', 'basic_salary' => 50300, 'daily_salary' => 2000,
        'commission_type' => 'Manual only', 'epf_eligible' => false, 'etf_eligible' => false]);
    $this->input = ['technician_id' => $this->staff->id, 'month' => '2026-11', 'other_deductions' => 56350];
    $this->save = function (array $input) {
        $this->post(route('technicians.salaries.store'), $input)->assertSessionHasNoErrors();

        return TechnicianSalarySheet::latest('id')->firstOrFail();
    };
});

it('saves the negative net and immediately carries the draft debt into the next month and profile', function () {
    $this->getJson(route('technicians.salaries.preview', $this->input))->assertOk()
        ->assertJsonPath('net_payable', -6050)->assertJsonPath('balance_amount', -6050)->assertJsonPath('overpaid_amount', 0);
    expect(TechnicianDeduction::count())->toBe(0);
    $sheet = ($this->save)($this->input);
    $debt = TechnicianDeduction::where('source_type', 'salary_shortfall')->sole();
    expect((float) $sheet->net_payable)->toBe(-6050.0)->and((float) $sheet->balance_amount)->toBe(-6050.0)
        ->and((float) $sheet->paid_amount)->toBe(0.0)->and((float) $sheet->overpaid_amount)->toBe(0.0)
        ->and($sheet->status)->toBe('Draft')->and($debt->source_id)->toBe($sheet->id)
        ->and((float) $debt->amount)->toBe(6050.0)->and($debt->deduction_date->toDateString())->toBe('2026-11-30')
        ->and($sheet->calculation_snapshot['debt_summary']['balance_carried_forward'])->toEqual(6050)
        ->and(AccountTransaction::count())->toBe(0);
    $this->getJson(route('technicians.salaries.preview', ['technician_id' => $this->staff->id, 'month' => '2026-12']))->assertOk()
        ->assertJsonPath('old_balances.0.id', $debt->id)
        ->assertJsonPath('old_balances.0.amount', 6050)->assertJsonPath('net_payable', 44250);
    foreach (['technicians.salaries.show', 'technicians.salaries.slip'] as $route) {
        $this->get(route($route, $sheet))->assertOk()->assertSeeText('Staff owes shop')->assertSeeText('-6,050.00')->assertSeeText('Salary debt carried forward');
    }
    $this->get(route('technicians.salaries', ['month' => '2026-11']))->assertOk()->assertSeeText('Staff owes shop')
        ->assertViewHas('stats', fn ($s) => (float) $s['payable'] === 0.0 && (float) $s['staff_owed'] === 6050.0);
    $this->get(route('technicians.history', ['technician' => $this->staff->id, 'month' => '2026-12']))->assertOk()
        ->assertSeeText('Balance owed to shop')->assertSeeText('6,050.00')
        ->assertViewHas('staffBalances', fn ($b) => $b['total'] === 6050.0 && $b['drafts']->isEmpty());
});

it('keeps a single carried debt when a draft is replaced refreshed adjusted or deleted', function () {
    ($this->save)($this->input);
    $sheet = ($this->save)($this->input);
    $this->post(route('technicians.salaries.refresh-attendance', $sheet), ['reason' => 'Refresh negative draft balance'])->assertSessionHasNoErrors();
    expect(TechnicianDeduction::where('source_type', 'salary_shortfall')->count())->toBe(1);
    $this->post(route('technicians.salaries.adjustments', $sheet), ['type' => 'addition', 'amount' => 1000, 'description' => 'Extra pay'])->assertSessionHasNoErrors();
    expect((float) TechnicianDeduction::where('source_type', 'salary_shortfall')->sole()->amount)->toBe(5050.0);
    $this->post(route('technicians.salaries.adjustments', $sheet), ['type' => 'deduction', 'amount' => 500, 'description' => 'Additional deduction'])->assertSessionHasNoErrors();
    expect((float) $sheet->fresh()->net_payable)->toBe(-5550.0)
        ->and((float) TechnicianDeduction::where('source_type', 'salary_shortfall')->sole()->amount)->toBe(5550.0);
    $this->delete(route('technicians.salaries.destroy', $sheet))->assertSessionHasNoErrors();
    expect(TechnicianDeduction::where('source_type', 'salary_shortfall')->count())->toBe(0)
        ->and(app(SalaryBalanceService::class)->profileBalances($this->staff->id)['total'])->toBe(0.0);
});

it('reduces the saved draft debt only by actual next month recovery and protects the source', function () {
    $source = ($this->save)($this->input);
    $debt = TechnicianDeduction::where('source_type', 'salary_shortfall')->sole();
    $next = ($this->save)(['technician_id' => $this->staff->id, 'month' => '2026-12', 'old_balance_installments' => [$debt->id => 1000]]);
    expect((float) $debt->fresh()->recovered_amount)->toBe(0.0);
    $this->post(route('technicians.salaries.finalize', $next))->assertSessionHasNoErrors();
    expect((float) $debt->fresh()->recovered_amount)->toBe(1000.0)
        ->and(app(SalaryBalanceService::class)->profileBalances($this->staff->id)['total'])->toBe(5050.0)
        ->and(SalaryBalanceRecovery::count())->toBe(1)->and(AccountTransaction::count())->toBe(0);
    $this->delete(route('technicians.salaries.destroy', $source))->assertSessionHasErrors('month');
    $this->post(route('technicians.salaries.store'), $this->input)->assertSessionHasErrors('month');
    $this->post(route('technicians.salaries.adjustments', $source), ['type' => 'addition', 'amount' => 1, 'description' => 'Change recovered debt'])->assertSessionHasErrors('reason');
    expect((float) $source->fresh()->net_payable)->toBe(-6050.0)->and(TechnicianSalarySheet::count())->toBe(2);
    $this->post(route('technicians.salaries.reopen', $next), ['reason' => 'Undo next month recovery'])->assertSessionHasNoErrors();
    expect((float) $debt->fresh()->recovered_amount)->toBe(0.0)
        ->and(app(SalaryBalanceService::class)->profileBalances($this->staff->id)['total'])->toBe(6050.0);
});

it('does not duplicate the draft debt when finalized reopened or recalculated', function () {
    $sheet = ($this->save)($this->input);
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
    $this->post(route('technicians.salaries.refresh-attendance', $sheet), ['reason' => 'Refresh finalized negative salary'])->assertSessionHasNoErrors();
    expect(TechnicianDeduction::where('source_type', 'salary_shortfall')->count())->toBe(1)
        ->and($sheet->fresh()->status)->toBe('Finalized')->and((float) $sheet->fresh()->overpaid_amount)->toBe(0.0);
    $this->post(route('technicians.salaries.reopen', $sheet), ['reason' => 'Correct negative salary'])->assertSessionHasNoErrors();
    expect($sheet->fresh()->status)->toBe('Draft')->and(TechnicianDeduction::where('source_type', 'salary_shortfall')->count())->toBe(1);
});

it('rejects an outgoing salary payment when staff owes the shop', function () {
    $sheet = ($this->save)($this->input);
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
    $account = Account::systemAccount('main');
    $account->update(['opening_balance' => 100000]);
    $this->post(route('technicians.salaries.pay', $sheet), ['amount' => 100, 'account_id' => $account->id, 'payment_method' => 'Cash'])->assertSessionHasErrors('amount');
    expect((float) $sheet->fresh()->paid_amount)->toBe(0.0)->and(AccountTransaction::count())->toBe(0);
});

it('handles a shortfall caused by attendance and salary advances', function () {
    $this->staff->update(['basic_salary' => 50000]);
    TechnicianAdvance::create(['number' => 'ADV-NEGATIVE', 'technician_id' => $this->staff->id,
        'account_id' => Account::systemAccount('main')->id, 'payment_method' => 'Cash',
        'amount' => 36300, 'payment_date' => '2026-11-01', 'deduct_month' => '2026-11-01', 'status' => 'Pending Deduction', 'created_by' => auth()->id()]);
    foreach (['01', '02', '03', '04', '05', '07', '08', '09', '10', '11'] as $day) {
        TechnicianAttendance::create(['technician_id' => $this->staff->id, 'date' => '2026-11-'.$day, 'status' => 'Absent', 'created_by' => auth()->id()]);
    }
    $sheet = ($this->save)(['technician_id' => $this->staff->id, 'month' => '2026-11', 'manual_additions' => 300, 'other_deductions' => 50]);
    expect((float) $sheet->gross_salary)->toBe(50300.0)->and((float) $sheet->total_deductions)->toBe(56350.0)
        ->and((float) $sheet->net_payable)->toBe(-6050.0)->and((float) $sheet->overpaid_amount)->toBe(0.0);
});

it('caps next month recovery at available earnings and never creates a second debt for the same shortfall', function () {
    $source = ($this->save)($this->input);
    $debt = TechnicianDeduction::where('source_type', 'salary_shortfall')->sole();
    $this->staff->update(['basic_salary' => 1000]);
    $next = ($this->save)(['technician_id' => $this->staff->id, 'month' => '2026-12']);
    expect((float) $next->net_payable)->toBe(0.0)->and($next->old_balance_deduction)->toBe(1000.0)
        ->and(TechnicianDeduction::where('source_type', 'salary_shortfall')->count())->toBe(1)
        ->and(app(SalaryBalanceService::class)->profileBalances($this->staff->id)['total'])->toBe(6050.0);
    $this->post(route('technicians.salaries.finalize', $next))->assertSessionHasNoErrors();
    expect((float) $debt->fresh()->recovered_amount)->toBe(1000.0)
        ->and(app(SalaryBalanceService::class)->profileBalances($this->staff->id)['total'])->toBe(5050.0);
});

it('removes a fully recovered draft debt from the outstanding profile balance', function () {
    $source = ($this->save)($this->input);
    $next = ($this->save)(['technician_id' => $this->staff->id, 'month' => '2026-12']);
    $this->post(route('technicians.salaries.finalize', $next))->assertSessionHasNoErrors();
    expect(TechnicianDeduction::where('source_type', 'salary_shortfall')->sole()->status)->toBe('deducted')
        ->and(app(SalaryBalanceService::class)->profileBalances($this->staff->id)['total'])->toBe(0.0)
        ->and($source->fresh()->status)->toBe('Draft');
    $this->getJson(route('technicians.salaries.preview', ['technician_id' => $this->staff->id, 'month' => '2027-01']))->assertOk()
        ->assertJsonCount(0, 'old_balances');
});

it('cancels an unused carry when a saved adjustment clears the negative balance', function () {
    $sheet = ($this->save)($this->input);
    $this->post(route('technicians.salaries.adjustments', $sheet), ['type' => 'addition', 'amount' => 6050, 'description' => 'Cover salary shortage'])->assertSessionHasNoErrors();
    expect((float) $sheet->fresh()->net_payable)->toBe(0.0)
        ->and(TechnicianDeduction::where('source_type', 'salary_shortfall')->sole()->status)->toBe('cancelled')
        ->and(app(SalaryBalanceService::class)->profileBalances($this->staff->id)['total'])->toBe(0.0);
});
