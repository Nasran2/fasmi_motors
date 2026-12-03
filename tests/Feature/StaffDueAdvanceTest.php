<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Payment;
use App\Models\Role;
use App\Models\SmsLog;
use App\Models\SmsSetting;
use App\Models\StaffDueSettlement;
use App\Models\Technician;
use App\Models\TechnicianAdvance;
use App\Models\TechnicianDeduction;
use App\Models\TechnicianSalarySheet;
use App\Models\User;
use App\Services\StaffDueService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->travelTo('2026-12-03 12:00:00');
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response('OK:STAFF-DUE', 200)]);
    $this->actingAs(User::factory()->create())->withOpenCashier();
    Account::ensureSystemAccounts();
    $this->main = Account::systemAccount('main');
    $this->main->update(['opening_balance' => 10000]);
    $this->staff = Technician::create(['name' => 'Dues Staff', 'phone' => '0771234567', 'active' => true,
        'salary_type' => 'Monthly', 'basic_salary' => 50000, 'epf_eligible' => false, 'etf_eligible' => false]);
    $this->debt = fn ($name, $amount, $date = '2026-12-01') => TechnicianDeduction::create([
        'technician_id' => $this->staff->id, 'source_type' => 'staff_loan', 'deduction_name' => $name,
        'amount' => $amount, 'recovered_amount' => 0, 'deduction_date' => $date, 'status' => 'pending',
        'reference_no' => 'REF-'.$name, 'created_by' => auth()->id(),
    ]);
    $this->first = ($this->debt)('First due', 2000, '2026-11-29');
    $this->second = ($this->debt)('Second due', 3000);
    $this->advanceData = ['technician_id' => $this->staff->id, 'payment_date' => today()->toDateString(),
        'amount' => 4000, 'account_id' => $this->main->id, 'payment_method' => 'Cash',
        'deduct_month' => '2026-12', 'due_allocations_present' => 1,
        'due_allocations' => ['debt_'.$this->first->id => 1500, 'debt_'.$this->second->id => 1500]];
    $this->repair = function ($amount = 2500) {
        $job = JobCard::create(['number' => 'JOB-DUE-REPAIR', 'is_staff_bike' => true, 'staff_bike_owner_id' => $this->staff->id,
            'is_quick_job' => true, 'quick_bike_details' => ['number' => 'STAFF-4321'], 'status' => 'Billed', 'created_by' => auth()->id()]);

        return Invoice::create(['number' => 'INV-STAFF-DUE', 'invoice_type' => 'Job Card Bill', 'job_card_id' => $job->id,
            'subtotal' => $amount, 'service_amount' => $amount, 'total' => $amount, 'due_amount' => $amount,
            'public_token' => 'staff-due-repair-token', 'bill_date' => '2026-12-01', 'status' => 'Unpaid', 'created_by' => auth()->id()]);
    };
});

test('staff due entries remain separate by category date and reference with a combined live total', function () {
    $bill = ($this->repair)();
    $this->post(route('technicians.dues.store'), ['technician_id' => $this->staff->id, 'source_type' => 'staff_old_balance',
        'deduction_name' => 'November balance', 'amount' => 800, 'deduction_date' => '2026-11-30', 'reference_no' => 'NOV-2026'])->assertSessionHasNoErrors();
    expect(TechnicianDeduction::count())->toBe(3)->and(AccountTransaction::count())->toBe(0);
    $this->getJson(route('technicians.dues.data', ['technician_id' => $this->staff->id, 'date' => '2026-12-03']))->assertOk()->assertJsonCount(4, 'items')->assertJsonPath('total', 8300);
    $this->getJson(route('technicians.dues.data', ['technician_id' => $this->staff->id, 'date' => '2026-11-30']))->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('total', 2800);
    $this->get(route('technicians.history', ['technician' => $this->staff->id]))->assertOk()->assertSeeText('November balance')->assertSeeText('STAFF-4321')->assertSeeText('8,300.00');
    $this->get(route('technicians.dues.index', ['technician' => $this->staff->id]))->assertOk()->assertSeeText('First due')->assertSeeText($bill->number);
});

test('a 4000 advance recovers two 1500 dues pays out 1000 and remains a gross salary advance', function () {
    $this->post(route('technicians.advances.store'), $this->advanceData)->assertSessionHasNoErrors();
    $advance = TechnicianAdvance::sole();
    expect((float) $advance->amount)->toBe(4000.0)->and((float) $advance->due_recovered_amount)->toBe(3000.0)
        ->and((float) $advance->net_amount)->toBe(1000.0)->and($this->main->fresh()->balance)->toBe(9000.0)
        ->and((float) $this->first->fresh()->recovered_amount)->toBe(1500.0)->and((float) $this->second->fresh()->recovered_amount)->toBe(1500.0)
        ->and(StaffDueSettlement::sole()->allocations)->toHaveCount(2)->and(app(StaffDueService::class)->summary($this->staff->id)['total'])->toBe(2000.0)
        ->and((float) AccountTransaction::where('status', 'active')->sum('debit'))->toBe(1000.0);
    $this->getJson(route('technicians.salaries.preview', ['technician_id' => $this->staff->id, 'month' => '2026-12']))->assertOk()->assertJsonPath('total_advance_deduction', 4000);
    Http::assertNothingSent();
});

test('giving an advance without selecting dues pays its full amount and leaves debts unchanged', function () {
    $this->post(route('technicians.advances.store'), array_replace($this->advanceData, ['due_allocations' => []]))->assertSessionHasNoErrors();
    expect($this->main->fresh()->balance)->toBe(6000.0)->and((float) $this->first->fresh()->recovered_amount)->toBe(0.0)
        ->and(StaffDueSettlement::count())->toBe(0)->and((float) TechnicianAdvance::sole()->net_amount)->toBe(4000.0);
});

test('a fully offset advance does not require cash funds or create a second receipt', function () {
    $this->main->update(['opening_balance' => 0]);
    $this->post(route('technicians.advances.store'), array_replace($this->advanceData, ['amount' => 3000]))->assertSessionHasNoErrors();
    expect((float) TechnicianAdvance::sole()->net_amount)->toBe(0.0)->and(AccountTransaction::count())->toBe(0)
        ->and(Payment::count())->toBe(0)->and(app(StaffDueService::class)->summary($this->staff->id)['total'])->toBe(2000.0);
});

test('bike repair dues can be offset from an advance without cash income and delete restores the bill', function () {
    $bill = ($this->repair)();
    $data = array_replace($this->advanceData, ['due_allocations' => ['invoice_'.$bill->id => 2000]]);
    $this->post(route('technicians.advances.store'), $data)->assertSessionHasNoErrors();
    $advance = TechnicianAdvance::sole();
    $payment = Payment::sole();
    expect((float) $bill->fresh()->due_amount)->toBe(500.0)->and($payment->method)->toBe('Advance Deduction')
        ->and((float) $payment->received_amount)->toBe(0.0)->and($payment->correction_block_reason)->not->toBeNull()
        ->and((float) AccountTransaction::sum('credit'))->toBe(0.0)->and($this->main->fresh()->balance)->toBe(8000.0);
    $this->delete(route('technicians.advances.destroy', $advance))->assertSessionHasNoErrors();
    expect((float) $bill->fresh()->due_amount)->toBe(2500.0)->and((float) $bill->fresh()->paid_amount)->toBe(0.0)
        ->and($payment->fresh()->status)->toBe('Cancelled')->and($this->main->fresh()->balance)->toBe(10000.0);
});

test('editing an advance restores old recoveries before applying the new chosen amounts', function () {
    $this->post(route('technicians.advances.store'), $this->advanceData)->assertSessionHasNoErrors();
    $advance = TechnicianAdvance::sole();
    $this->getJson(route('technicians.dues.data', ['technician_id' => $this->staff->id, 'date' => '2026-12-03', 'advance_id' => $advance->id]))->assertOk()->assertJsonPath('total', 5000);
    $this->put(route('technicians.advances.update', $advance), array_replace($this->advanceData, ['due_allocations' => ['debt_'.$this->first->id => 500]]))->assertSessionHasNoErrors();
    expect((float) $this->first->fresh()->recovered_amount)->toBe(500.0)->and((float) $this->second->fresh()->recovered_amount)->toBe(0.0)
        ->and((float) $advance->fresh()->net_amount)->toBe(3500.0)->and($this->main->fresh()->balance)->toBe(6500.0);
    $this->delete(route('technicians.advances.destroy', $advance))->assertSessionHasNoErrors();
    expect($this->main->fresh()->balance)->toBe(10000.0)->and((float) $this->first->fresh()->recovered_amount)->toBe(0.0);
});

test('fully recovered dues are available in the edit preview without changing live balances', function () {
    $this->post(route('technicians.advances.store'), array_replace($this->advanceData, ['due_allocations' => ['debt_'.$this->first->id => 2000]]))->assertSessionHasNoErrors();
    $advance = TechnicianAdvance::sole();
    expect($this->first->fresh()->status)->toBe('deducted');
    $this->getJson(route('technicians.dues.data', ['technician_id' => $this->staff->id, 'date' => '2026-12-03', 'advance_id' => $advance->id]))->assertOk()->assertJsonPath('total', 5000)->assertJsonCount(2, 'items');
    expect((float) $this->first->fresh()->recovered_amount)->toBe(2000.0);
});

test('dated direct repayments recover each chosen due separately and can be reversed', function () {
    $bill = ($this->repair)();
    $this->post(route('technicians.dues.collect'), ['technician_id' => $this->staff->id, 'payment_date' => '2026-12-02',
        'due_allocations' => ['debt_'.$this->first->id => 500, 'invoice_'.$bill->id => 700], 'account_id' => $this->main->id, 'payment_method' => 'Cash'])->assertSessionHasNoErrors();
    expect((float) $this->first->fresh()->recovered_amount)->toBe(500.0)->and((float) $bill->fresh()->due_amount)->toBe(1800.0)
        ->and((float) AccountTransaction::sum('credit'))->toBe(1200.0)->and(StaffDueSettlement::sole()->payment_date->toDateString())->toBe('2026-12-02');
    $this->delete(route('technicians.dues.reverse', StaffDueSettlement::sole()))->assertSessionHasNoErrors();
    expect((float) $this->first->fresh()->recovered_amount)->toBe(0.0)->and((float) $bill->fresh()->due_amount)->toBe(2500.0)
        ->and($this->main->fresh()->balance)->toBe(10000.0);
});

test('invalid or foreign debt choices cannot create advances recover money or change existing balances', function () {
    $other = Technician::create(['name' => 'Different Staff', 'phone' => '0771234568', 'active' => true]);
    $foreign = ($this->debt)('Foreign due', 500);
    $foreign->update(['technician_id' => $other->id]);
    foreach ([['debt_'.$foreign->id => 100], ['debt_'.$this->first->id => 2001], ['debt_'.$this->first->id => -1], ['debt_'.$this->first->id => '1.001'], ['debt_'.$this->first->id => 5000]] as $choices) {
        $this->postJson(route('technicians.advances.store'), array_replace($this->advanceData, ['due_allocations' => $choices]))->assertUnprocessable();
    }
    $this->postJson(route('technicians.advances.store'), array_replace($this->advanceData, ['payment_date' => '2026-11-28']))->assertUnprocessable();
    expect(TechnicianAdvance::count())->toBe(0)->and(StaffDueSettlement::count())->toBe(0)->and(AccountTransaction::count())->toBe(0)
        ->and((float) TechnicianDeduction::sum('recovered_amount'))->toBe(0.0);
});

test('advance SMS includes its date gross amount two deductions cash given and remaining due breakdown', function () {
    SmsSetting::instance()->update(['enabled' => true, 'textit_id' => 'test', 'textit_password' => 'test']);
    $this->post(route('technicians.advances.store'), $this->advanceData + ['send_sms' => 1])->assertSessionHasNoErrors();
    $sms = SmsLog::where('module', 'staff_advance')->sole();
    expect($sms->status)->toBe('sent')->and($sms->message)->toContain('03 Dec 2026', 'Advance: Rs. 4,000.00', 'First due (2026-11-29): deducted Rs. 1,500.00, due Rs. 500.00',
        'Second due (2026-12-01): deducted Rs. 1,500.00, due Rs. 1,500.00', 'Cash/payment given: Rs. 1,000.00', 'Remaining total due: Rs. 2,000.00');
    Http::assertSentCount(1);
});

test('new manually recorded dues participate in salary recovery once and a stale draft cannot recover them again', function () {
    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-12',
        'old_balance_installments' => [$this->first->id => 1000]])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::latest('id')->firstOrFail();
    $this->post(route('technicians.advances.store'), $this->advanceData)->assertSessionHasNoErrors();
    $this->postJson(route('technicians.salaries.finalize', $sheet))->assertUnprocessable();
    expect($sheet->fresh()->status)->toBe('Draft')->and((float) $this->first->fresh()->recovered_amount)->toBe(1500.0);
});

test('staff dues and repayments require the existing advance permission', function () {
    $role = Role::create(['name' => 'Staff history only', 'permissions' => ['technician.view', 'technician.history']]);
    $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    $this->get(route('technicians.dues.index'))->assertForbidden();
    $this->postJson(route('technicians.dues.store'), [])->assertForbidden();
    $this->postJson(route('technicians.dues.collect'), [])->assertForbidden();
    $this->delete(route('technicians.dues.cancel', $this->first))->assertForbidden();
    $this->get(route('technicians.history', ['technician' => $this->staff->id]))->assertOk()->assertSeeText('First due');
});

test('insufficient net payout funds roll back every deduction and do not send an SMS', function () {
    $this->main->update(['opening_balance' => 500]);
    $this->postJson(route('technicians.advances.store'), $this->advanceData + ['send_sms' => 1])->assertUnprocessable();
    expect(TechnicianAdvance::count())->toBe(0)->and(StaffDueSettlement::count())->toBe(0)
        ->and((float) TechnicianDeduction::sum('recovered_amount'))->toBe(0.0)
        ->and($this->main->fresh()->balance)->toBe(500.0)->and(SmsLog::count())->toBe(0);
    Http::assertNothingSent();
});

test('a cash repayment invalidates an earlier salary balance draft before it can deduct the same debt', function () {
    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-12',
        'old_balance_installments' => [$this->first->id => 1000]])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::latest('id')->firstOrFail();
    $this->post(route('technicians.dues.collect'), ['technician_id' => $this->staff->id, 'payment_date' => '2026-12-03',
        'due_allocations' => ['debt_'.$this->first->id => 500], 'account_id' => $this->main->id, 'payment_method' => 'Cash'])->assertSessionHasNoErrors();
    $this->postJson(route('technicians.salaries.finalize', $sheet))->assertUnprocessable();
    expect((float) $this->first->fresh()->recovered_amount)->toBe(500.0)->and($sheet->fresh()->status)->toBe('Draft');
});

test('a fully offset repair is restored in an edit preview and an advance correction without duplicate recovery', function () {
    $bill = ($this->repair)();
    $this->post(route('technicians.advances.store'), array_replace($this->advanceData, ['due_allocations' => ['invoice_'.$bill->id => 2500]]))->assertSessionHasNoErrors();
    $advance = TechnicianAdvance::sole();
    expect($bill->fresh()->status)->toBe('Paid');
    $this->getJson(route('technicians.dues.data', ['technician_id' => $this->staff->id, 'date' => '2026-12-03', 'advance_id' => $advance->id]))->assertOk()->assertJsonPath('total', 7500);
    expect((float) $bill->fresh()->due_amount)->toBe(0.0);
    $this->put(route('technicians.advances.update', $advance), array_replace($this->advanceData, ['due_allocations' => ['invoice_'.$bill->id => 500]]))->assertSessionHasNoErrors();
    expect((float) $bill->fresh()->due_amount)->toBe(2000.0)->and((float) $bill->fresh()->paid_amount)->toBe(500.0)
        ->and($this->main->fresh()->balance)->toBe(6500.0)->and(Payment::where('status', 'Completed')->count())->toBe(1);
});

test('an unexpected SMS service failure leaves the committed advance and recoveries saved with a failed SMS log', function () {
    $sender = Mockery::mock(\App\Services\Sms\TextitSmsService::class);
    $sender->shouldReceive('send')->once()->andThrow(new RuntimeException('Provider unavailable'));
    app()->instance(\App\Services\Sms\TextitSmsService::class, $sender);
    $this->post(route('technicians.advances.store'), $this->advanceData + ['send_sms' => 1])->assertSessionHasNoErrors();
    expect(TechnicianAdvance::count())->toBe(1)->and((float) $this->first->fresh()->recovered_amount)->toBe(1500.0)
        ->and($this->main->fresh()->balance)->toBe(9000.0)->and(SmsLog::where('module', 'staff_advance')->sole()->status)->toBe('failed');
});
