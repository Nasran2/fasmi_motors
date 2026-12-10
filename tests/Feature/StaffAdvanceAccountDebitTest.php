<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\AuditLog;
use App\Models\StaffDueSettlement;
use App\Models\Technician;
use App\Models\TechnicianAdvance;
use App\Models\TechnicianDeduction;
use App\Models\User;
use App\Services\StaffAdvanceAccountService;

beforeEach(function () {
    $this->travelTo('2026-12-10 18:00:00');
    $this->actingAs(User::factory()->create())->withOpenCashier();
    Account::ensureSystemAccounts();
    $this->main = Account::systemAccount('main');
    $this->main->update(['opening_balance' => 20000]);
    $this->staff = Technician::create(['name' => 'Advance Account Staff', 'phone' => '0776554500', 'active' => true,
        'salary_type' => 'Monthly', 'basic_salary' => 50000, 'epf_eligible' => false, 'etf_eligible' => false]);
    $this->due = TechnicianDeduction::create(['technician_id' => $this->staff->id, 'source_type' => 'staff_old_balance',
        'deduction_name' => 'Old shop due', 'amount' => 5000, 'deduction_date' => '2026-11-15', 'status' => 'pending', 'created_by' => auth()->id()]);
    $this->data = ['technician_id' => $this->staff->id, 'payment_date' => '2026-12-10', 'amount' => 6500,
        'account_id' => $this->main->id, 'payment_method' => 'Cash', 'deduct_month' => '2026-12',
        'due_allocations_present' => 1, 'due_allocations' => ['debt_'.$this->due->id => 2000]];
    $this->legacy = function ($date = '2026-12-10', $number = 'ADV-261210-MKOSG') {
        $advance = TechnicianAdvance::create(['technician_id' => $this->staff->id, 'number' => $number,
            'payment_date' => $date, 'amount' => 6500, 'due_recovered_amount' => 2000, 'net_amount' => 4500,
            'account_id' => $this->main->id, 'payment_method' => 'Cash', 'deduct_month' => '2026-12-01',
            'funding_allocations' => [['source' => 'main', 'amount' => '4500.00']], 'created_by' => auth()->id()]);
        app(StaffAdvanceAccountService::class)->post($advance);

        return $advance;
    };
});

test('today defaults to deducting the full advance while dues net payment and salary recovery remain separate', function () {
    $this->get(route('technicians.advances'))->assertOk()->assertSeeText('Full advance · default')
        ->assertSeeText('Only payment given to staff')->assertSee('data-amount-name="account_debit_amount_preview"', false);
    $this->post(route('technicians.advances.store'), $this->data)->assertSessionHasNoErrors();
    $advance = TechnicianAdvance::sole();
    expect($advance->account_debit_mode)->toBe('full')->and($advance->account_debit_amount)->toBe(6500.0)
        ->and((float) $advance->amount)->toBe(6500.0)->and((float) $advance->net_amount)->toBe(4500.0)
        ->and((float) $advance->due_recovered_amount)->toBe(2000.0)->and((float) $this->due->fresh()->recovered_amount)->toBe(2000.0)
        ->and($this->main->fresh()->balance)->toBe(13500.0)->and((float) AccountTransaction::where('status', 'active')->sum('debit'))->toBe(6500.0);
    $this->getJson(route('technicians.salaries.preview', ['technician_id' => $this->staff->id, 'month' => '2026-12']))
        ->assertOk()->assertJsonPath('total_advance_deduction', 6500);
    $this->get(route('technicians.history', ['technician' => $this->staff->id]))->assertOk()
        ->assertSeeText('Dues: Rs. 2,000.00 · Given: Rs. 4,500.00')->assertSeeText('Account deduction: Rs. 6,500.00 · Full advance');
});

test('payment given only deducts 4500 from the selected account and keeps the 6500 salary advance', function () {
    $this->post(route('technicians.advances.store'), $this->data + ['account_debit_mode' => 'net'])->assertSessionHasNoErrors();
    $advance = TechnicianAdvance::sole();
    expect($advance->account_debit_mode)->toBe('net')->and($advance->account_debit_amount)->toBe(4500.0)
        ->and((float) $advance->amount)->toBe(6500.0)->and((float) $advance->net_amount)->toBe(4500.0)
        ->and($this->main->fresh()->balance)->toBe(15500.0)->and((float) $this->due->fresh()->recovered_amount)->toBe(2000.0);
});

test('the full account amount uses the selected main spare or bank source', function ($source, $method) {
    $account = Account::systemAccount($source);
    $account->update(['opening_balance' => 20000]);
    $this->post(route('technicians.advances.store'), array_replace($this->data, ['account_id' => $account->id,
        'payment_method' => $method, 'funding' => [['source' => $source, 'amount' => 6500]]]))->assertSessionHasNoErrors();
    expect($account->fresh()->balance)->toBe(13500.0)->and((int) AccountTransaction::sole()->account_id)->toBe($account->id);
})->with([['main', 'Cash'], ['spare_parts', 'Cash'], ['bank', 'Bank Transfer']]);

test('future advances keep the full default while backdated advances retain net payment treatment', function ($date, $mode, $debit) {
    $this->post(route('technicians.advances.store'), array_replace($this->data, ['payment_date' => $date, 'account_debit_mode' => 'full']))->assertSessionHasNoErrors();
    $advance = TechnicianAdvance::sole();
    expect($advance->account_debit_mode)->toBe($mode)->and($advance->account_debit_amount)->toBe($debit)
        ->and($this->main->fresh()->balance)->toBe(20000.0 - $debit);
})->with([['2026-12-09', 'net', 4500.0], ['2026-12-11', 'full', 6500.0]]);

test('switching modes reverses the prior account posting and never recovers the due twice', function () {
    $this->post(route('technicians.advances.store'), $this->data)->assertSessionHasNoErrors();
    $advance = TechnicianAdvance::sole();
    foreach (['net' => 15500.0, 'full' => 13500.0] as $mode => $balance) {
        $this->put(route('technicians.advances.update', $advance), $this->data + ['account_debit_mode' => $mode])->assertSessionHasNoErrors();
        expect($this->main->fresh()->balance)->toBe($balance)->and((float) $this->due->fresh()->recovered_amount)->toBe(2000.0)
            ->and(StaffDueSettlement::where('status', 'Active')->count())->toBe(1)
            ->and(AccountTransaction::where('status', 'active')->where('transaction_type', '!=', 'reversal')->count())->toBe(1);
    }
    $this->delete(route('technicians.advances.destroy', $advance))->assertSessionHasNoErrors();
    expect($this->main->fresh()->balance)->toBe(20000.0)->and((float) $this->due->fresh()->recovered_amount)->toBe(0.0);
});

test('a fully offset advance can debit its full amount or no money according to the selected mode', function ($mode, $debit) {
    $this->post(route('technicians.advances.store'), array_replace($this->data, ['amount' => 2000, 'account_debit_mode' => $mode]))->assertSessionHasNoErrors();
    expect((float) TechnicianAdvance::sole()->net_amount)->toBe(0.0)->and(TechnicianAdvance::sole()->account_debit_amount)->toBe($debit)
        ->and($this->main->fresh()->balance)->toBe(20000.0 - $debit);
})->with([['full', 2000.0], ['net', 0.0]]);

test('insufficient full advance funds roll back the advance and due recovery', function () {
    $this->main->update(['opening_balance' => 5000]);
    $this->postJson(route('technicians.advances.store'), $this->data)->assertUnprocessable();
    expect(TechnicianAdvance::count())->toBe(0)->and(StaffDueSettlement::count())->toBe(0)
        ->and(AccountTransaction::count())->toBe(0)->and((float) $this->due->fresh()->recovered_amount)->toBe(0.0);
    $this->post(route('technicians.advances.store'), $this->data + ['account_debit_mode' => 'net'])->assertSessionHasNoErrors();
    expect($this->main->fresh()->balance)->toBe(500.0);
});

test('invalid modes and allocations matching the wrong debit basis cannot post money', function () {
    $this->postJson(route('technicians.advances.store'), $this->data + ['account_debit_mode' => 'invalid'])->assertUnprocessable();
    $this->postJson(route('technicians.advances.store'), $this->data + ['funding' => [['source' => 'main', 'amount' => 4500]]])->assertUnprocessable();
    expect(TechnicianAdvance::count())->toBe(0)->and(AccountTransaction::count())->toBe(0);
});

test('the targeted correction previews then fixes only unreviewed December 10 records and is repeatable', function () {
    $old = ($this->legacy)('2026-12-09', 'OLD-ADVANCE');
    $today = ($this->legacy)();
    $oldAttributes = $old->fresh()->getAttributes();
    $oldLedger = AccountTransaction::where('reference_id', $old->id)->get()->toArray();
    $this->artisan('staff-advances:correct-dec10-accounts')->assertSuccessful();
    expect($today->fresh()->account_debit_mode)->toBeNull()->and($this->main->fresh()->balance)->toBe(11000.0);
    $this->artisan('staff-advances:correct-dec10-accounts --advance=ADV-261210-MKOSG --apply')->assertSuccessful();
    expect($today->fresh()->account_debit_mode)->toBe('full')->and($this->main->fresh()->balance)->toBe(9000.0)
        ->and((float) $today->fresh()->net_amount)->toBe(4500.0)->and($old->fresh()->getAttributes())->toBe($oldAttributes)
        ->and(AccountTransaction::where('reference_id', $old->id)->get()->toArray())->toBe($oldLedger)
        ->and(AuditLog::where('event', 'Staff Advance Account Deduction Corrected')->count())->toBe(1);
    $this->artisan('staff-advances:correct-dec10-accounts --apply')->assertSuccessful();
    expect($this->main->fresh()->balance)->toBe(9000.0);
});

test('the correction preserves explicit net choices and does not change earlier or later dates', function () {
    $old = ($this->legacy)('2026-12-09', 'OLD-PRESERVED');
    $later = ($this->legacy)('2026-12-11', 'LATER-PRESERVED');
    $today = ($this->legacy)();
    $today->update(['account_debit_mode' => 'net']);
    $this->artisan('staff-advances:correct-dec10-accounts --apply')->assertSuccessful();
    expect($old->fresh()->account_debit_mode)->toBeNull()->and($later->fresh()->account_debit_mode)->toBeNull()
        ->and($today->fresh()->account_debit_mode)->toBe('net')->and($this->main->fresh()->balance)->toBe(6500.0);
});

test('failed correction rolls back reversals without changing legacy balances', function () {
    $this->main->update(['opening_balance' => 5000]);
    $advance = ($this->legacy)();
    $before = AccountTransaction::all()->toArray();
    $this->artisan('staff-advances:correct-dec10-accounts --apply')->assertFailed();
    expect($advance->fresh()->account_debit_mode)->toBeNull()->and($this->main->fresh()->balance)->toBe(500.0)
        ->and(AccountTransaction::all()->toArray())->toBe($before);
});
