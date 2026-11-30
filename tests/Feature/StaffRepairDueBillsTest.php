<?php

use App\Models\AccountTransaction;
use App\Models\BikeIntake;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Payment;
use App\Models\Technician;
use App\Models\TechnicianBikeDeduction;
use App\Models\TechnicianSalarySheet;
use App\Models\User;
use App\Services\StaffBikeRepairService;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-11-30 12:00:00');
    $this->actingAs(User::factory()->create());
    $this->staff = Technician::create(['name' => 'All Bills Staff', 'phone' => '0700001845', 'active' => true,
        'salary_type' => 'Monthly', 'basic_salary' => 65000, 'epf_eligible' => false, 'etf_eligible' => false]);
    $this->job = JobCard::create(['number' => 'JOB-ALL-DUE', 'is_staff_bike' => true, 'staff_bike_owner_id' => $this->staff->id,
        'is_quick_job' => true, 'quick_bike_details' => ['number' => 'WK-8841'], 'status' => 'Billed', 'created_by' => auth()->id()]);
    $this->bill = fn ($number, $due, $date = '2026-11-30', $job = null) => Invoice::create([
        'number' => $number, 'invoice_type' => 'Job Card Bill', 'job_card_id' => ($job ?? $this->job)->id,
        'subtotal' => $due, 'total' => $due, 'due_amount' => $due, 'bill_date' => $date,
        'status' => $due > 0 ? 'Unpaid' : 'Paid', 'public_token' => Str::random(32), 'created_by' => auth()->id(),
    ]);
    $this->plan = fn ($bill, $month = '2026-11', $amount = 1000) => TechnicianBikeDeduction::create([
        'number' => 'PLAN-'.$bill->number.'-'.Str::random(5), 'technician_id' => $this->staff->id, 'job_card_id' => $bill->job_card_id,
        'invoice_id' => $bill->id, 'total_amount' => $bill->due_amount, 'deduction_type' => 'Monthly installment',
        'installment_amount' => $amount, 'start_month' => $month.'-01', 'next_deduction_month' => $month.'-01', 'created_by' => auth()->id(),
    ]);
    $this->preview = fn ($choices = []) => $this->getJson(route('technicians.salaries.preview', [
        'technician_id' => $this->staff->id, 'month' => '2026-11', 'bike_installments' => $choices,
    ]));
    $this->save = function ($choices = []) {
        $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-11', 'bike_installments' => $choices])->assertSessionHasNoErrors();

        return TechnicianSalarySheet::latest('id')->firstOrFail();
    };
});

it('lists older and current unpaid bills on the same job separately and hides paid cancelled and other staff bills', function () {
    $first = ($this->bill)('INV-OLD-1845', 1845, '2025-03-01');
    $plan = ($this->plan)($first);
    $second = ($this->bill)('INV-CURRENT-1600', 1600);
    ($this->bill)('INV-FULLY-PAID', 0);
    ($this->bill)('INV-CANCELLED', 500)->update(['status' => 'Cancelled']);
    $other = Technician::create(['name' => 'Other Owner', 'phone' => '0700009999']);
    $otherJob = JobCard::create(['number' => 'JOB-OTHER-STAFF', 'is_staff_bike' => true, 'staff_bike_owner_id' => $other->id,
        'main_technician_id' => $this->staff->id, 'status' => 'Billed', 'created_by' => auth()->id()]);
    ($this->bill)('INV-OTHER-STAFF', 999, job: $otherJob);
    $response = ($this->preview)()->assertOk()->assertJsonCount(2, 'pending_deductions.items')
        ->assertJsonPath('pending_deductions.items.0.invoice_number', $first->number)->assertJsonPath('pending_deductions.items.0.remaining_balance', 1845)
        ->assertJsonPath('pending_deductions.items.1.invoice_number', $second->number)->assertJsonPath('pending_deductions.items.1.remaining_balance', 1600)
        ->assertJsonPath('pending_deductions.items.1.amount', 0)->assertJsonPath('debt_summary.total_owed', 3445);
    expect(TechnicianBikeDeduction::count())->toBe(1)->and(Payment::count())->toBe(0);
    $sheet = ($this->save)([$plan->id => 1000, 'invoice_'.$second->id => 500]);
    expect($sheet->repair_deduction_amount)->toBe(1500.0)->and((float) $sheet->net_payable)->toBe(63500.0);
    $this->getJson(route('technicians.salaries.repair-deductions', $sheet))->assertOk()->assertJsonCount(2, 'rows')
        ->assertJsonPath('rows.0.invoice_number', $first->number)->assertJsonPath('rows.1.invoice_number', $second->number);
    $this->get(route('technicians.salaries.slip', $sheet))->assertOk()->assertSeeText($first->number)->assertSeeText($second->number)
        ->assertDontSeeText('INV-FULLY-PAID')->assertDontSeeText('INV-CANCELLED')->assertDontSeeText('INV-OTHER-STAFF');
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
    expect((float) $first->fresh()->due_amount)->toBe(845.0)->and((float) $second->fresh()->due_amount)->toBe(1100.0)
        ->and(TechnicianBikeDeduction::count())->toBe(2)->and(Payment::where('method', 'Salary Deduction')->count())->toBe(2)
        ->and(AccountTransaction::count())->toBe(0);
    $this->post(route('technicians.salaries.reopen', $sheet), ['reason' => 'Review both separate bill deductions'])->assertSessionHasNoErrors();
    expect((float) $first->fresh()->due_amount)->toBe(1845.0)->and((float) $second->fresh()->due_amount)->toBe(1600.0);
});

it('shows later scheduled bills without an automatic deduction and accepts an explicit earlier amount', function () {
    $bill = ($this->bill)('INV-LATER-PLAN', 1600);
    $plan = ($this->plan)($bill, '2026-12', 500);
    ($this->preview)()->assertOk()->assertJsonCount(1, 'pending_deductions.items')->assertJsonPath('own_bike_deduction', 0);
    $sheet = ($this->save)([$plan->id => 200]);
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
    expect((float) $bill->fresh()->due_amount)->toBe(1400.0)->and((float) $plan->fresh()->deducted_amount)->toBe(200.0);
});

it('does not create a plan or a payment for a displayed bill whose deduction is zero', function () {
    $bill = ($this->bill)('INV-SKIP-UNSCHEDULED', 1600);
    $sheet = ($this->save)();
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
    expect(TechnicianBikeDeduction::count())->toBe(0)->and(Payment::count())->toBe(0)
        ->and((float) $bill->fresh()->due_amount)->toBe(1600.0);
    $this->getJson(route('technicians.salaries.repair-deductions', $sheet))->assertOk()->assertJsonPath('rows.0.remaining_balance', 1600);
});

it('rejects another staff bill and a bill paid after draft preparation without settling any debt', function () {
    $bill = ($this->bill)('INV-PAID-AFTER-DRAFT', 1600);
    ($this->preview)(['invoice_999999' => 1])->assertUnprocessable()->assertJsonValidationErrors('bike_installments');
    ($this->preview)(['invoice_'.$bill->id => 1601])->assertUnprocessable()->assertJsonValidationErrors('bike_installments');
    $sheet = ($this->save)(['invoice_'.$bill->id => 1000]);
    $bill->update(['paid_amount' => 1600, 'due_amount' => 0, 'status' => 'Paid']);
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasErrors('month');
    expect($sheet->fresh()->status)->toBe('Draft')->and(TechnicianBikeDeduction::count())->toBe(0)->and(Payment::count())->toBe(0);
    ($this->preview)()->assertOk()->assertJsonCount(0, 'pending_deductions.items');
});

it('lists a bill once even when legacy recovery plans overlap', function () {
    $bill = ($this->bill)('INV-DUPLICATE-PLANS', 1845);
    ($this->plan)($bill);
    $second = ($this->plan)($bill);
    $second->update(['number' => 'SECOND-LEGACY-PLAN']);
    ($this->preview)()->assertOk()->assertJsonCount(1, 'pending_deductions.items')->assertJsonPath('debt_summary.total_owed', 1845);
});

it('creates recovery plans against the requested bill rather than the first bill on a job', function () {
    $first = ($this->bill)('INV-FIRST-ON-JOB', 1845);
    $second = ($this->bill)('INV-SECOND-ON-JOB', 1600);
    $service = app(StaffBikeRepairService::class);
    $data = ['deduction_type' => 'Full deduction', 'start_month' => '2026-11'];
    $a = $service->createPlan($this->job, $data, $first);
    $b = $service->createPlan($this->job, $data, $second);
    expect($a->invoice_id)->toBe($first->id)->and($b->invoice_id)->toBe($second->id)
        ->and((float) $a->total_amount)->toBe(1845.0)->and((float) $b->total_amount)->toBe(1600.0);
    ($this->preview)()->assertOk()->assertJsonCount(2, 'pending_deductions.items');
});

it('stops displaying a fully paid bill while preserving its recorded salary deduction', function () {
    $bill = ($this->bill)('INV-RECOVER-IN-FULL', 1600);
    $sheet = ($this->save)(['invoice_'.$bill->id => 1600]);
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
    expect((float) $bill->fresh()->due_amount)->toBe(0.0);
    ($this->preview)()->assertOk()->assertJsonCount(0, 'pending_deductions.items');
    $this->get(route('technicians.salaries.slip', $sheet))->assertOk()->assertSeeText($bill->number)->assertSeeText('1,600.00');
});

it('shows missing bills on an earlier draft and includes them after recalculation without changing deductions', function () {
    $first = ($this->bill)('INV-ORIGINAL-DRAFT', 1845);
    $plan = ($this->plan)($first);
    $sheet = ($this->save)([$plan->id => 1000]);
    $second = ($this->bill)('INV-ADDED-AFTER-DRAFT', 1600);
    $this->get(route('technicians.salaries.slip', $sheet))->assertOk()->assertSeeText($first->number)->assertSeeText($second->number)
        ->assertSeeText('Additional unpaid bills')->assertSeeText('1,600.00');
    $this->post(route('technicians.salaries.refresh-attendance', $sheet), ['reason' => 'Include all outstanding bills separately'])->assertSessionHasNoErrors();
    expect($sheet->fresh()->repair_deduction_amount)->toBe(1000.0)
        ->and(count($sheet->fresh()->calculation_snapshot['pending_deductions']['items']))->toBe(2);
    $this->get(route('technicians.salaries.slip', $sheet))->assertOk()->assertSeeText($second->number)->assertDontSeeText('Additional unpaid bills');
});

it('keeps corrections linked to the exact bill when an unscheduled bill is recovered from salary', function () {
    $bill = ($this->bill)('INV-CORRECT-NEW-PLAN', 1600);
    $sheet = ($this->save)(['invoice_'.$bill->id => 500]);
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
    $payment = Payment::where('method', 'Salary Deduction')->sole();
    $this->put(route('technicians.salaries.repairs.update', $payment), ['amount' => 200, 'expected_amount' => 500, 'reason' => 'Correct deduction for this bill'])->assertSessionHasNoErrors();
    expect((float) $bill->fresh()->due_amount)->toBe(1400.0)
        ->and($sheet->fresh()->repair_deduction_amount)->toBe(200.0)
        ->and((float) TechnicianBikeDeduction::sole()->deducted_amount)->toBe(200.0);
});

it('includes older registered and quick staff bike bills without job staff flags or recovery plans', function () {
    $customer = Customer::create(['name' => 'Legacy Staff Customer', 'phone' => '0700002222']);
    $bike = $customer->bikes()->create(['number' => 'LEGACY-STAFF-BIKE', 'model' => 'Staff bike', 'is_technician_bike' => true, 'technician_id' => $this->staff->id]);
    $intake = BikeIntake::create(['intake_number' => 'IN-LEGACY-STAFF', 'bike_id' => $bike->id, 'complaint' => 'Repair', 'created_by' => auth()->id()]);
    $registered = JobCard::create(['number' => 'JOB-LEGACY-REGISTERED', 'bike_intake_id' => $intake->id, 'status' => 'Billed', 'created_by' => auth()->id()]);
    $quick = JobCard::create(['number' => 'JOB-LEGACY-QUICK', 'is_quick_job' => true, 'quick_bike_id' => $bike->id, 'status' => 'Billed', 'created_by' => auth()->id()]);
    ($this->bill)('INV-LEGACY-REGISTERED', 500, job: $registered);
    ($this->bill)('INV-LEGACY-QUICK', 700, job: $quick);
    ($this->preview)()->assertOk()->assertJsonCount(2, 'pending_deductions.items')
        ->assertJsonPath('pending_deductions.items.0.invoice_number', 'INV-LEGACY-REGISTERED')
        ->assertJsonPath('pending_deductions.items.1.invoice_number', 'INV-LEGACY-QUICK')
        ->assertJsonPath('debt_summary.total_owed', 1200);
});

it('keeps the unpaid remainder visible after an older partial recovery plan is completed', function () {
    $bill = ($this->bill)('INV-PARTIAL-PLAN-BALANCE', 1845);
    $plan = ($this->plan)($bill);
    $plan->update(['total_amount' => 1000]);
    $sheet = ($this->save)([$plan->id => 1500]);
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
    expect((float) $bill->fresh()->due_amount)->toBe(345.0)->and($plan->fresh()->status)->toBe('Completed');
    ($this->preview)()->assertOk()->assertJsonCount(1, 'pending_deductions.items')
        ->assertJsonPath('pending_deductions.items.0.invoice_number', $bill->number)
        ->assertJsonPath('pending_deductions.items.0.remaining_balance', 345)
        ->assertJsonPath('pending_deductions.items.0.amount', 0);
});
