<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreStock;
use App\Models\Technician;
use App\Models\TechnicianAdvance;
use App\Models\TechnicianDeduction;
use App\Models\TechnicianSalarySheet;
use App\Models\User;
use App\Services\SalaryCalculationService;
use App\Services\StaffDueService;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-12-09 12:00:00');
    $this->actingAs(User::factory()->create())->withOpenCashier();
    Account::ensureSystemAccounts();
    $this->main = Account::systemAccount('main');
    $this->main->update(['opening_balance' => 100000]);
    $this->staff = Technician::create(['name' => 'Staff Purchaser', 'phone' => '0775000909', 'active' => true,
        'salary_type' => 'Monthly', 'basic_salary' => 50000, 'epf_eligible' => false, 'etf_eligible' => false]);
    $this->store = Store::create(['name' => 'Staff POS Store', 'active' => true]);
    $this->product = Product::create(['code' => 'STAFF-POS', 'name' => 'Staff Part', 'cost_price' => 40, 'selling_price' => 1000, 'active' => true]);
    $this->stock = StoreStock::create(['store_id' => $this->store->id, 'product_id' => $this->product->id, 'quantity' => 10]);
    $this->sale = ['customer_mode' => 'staff', 'staff_customer_id' => $this->staff->id, 'store_id' => $this->store->id,
        'invoice_type' => 'Parts Sale', 'bill_date' => '2026-12-09', 'payments' => [], 'paid_amount' => 0,
        'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 1000]]];
    $this->bill = fn ($date = '2025-01-15') => Invoice::create(['number' => 'STAFF-'.Str::random(8), 'invoice_type' => 'Parts Sale',
        'staff_customer_id' => $this->staff->id, 'subtotal' => 1500, 'total' => 1500, 'due_amount' => 1500,
        'bill_date' => $date, 'status' => 'Unpaid', 'public_token' => Str::random(32), 'created_by' => auth()->id()]);
});

test('staff can buy POS parts on due with stock movement and a named printable bill', function () {
    $this->get(route('sales.parts'))->assertOk()->assertSee('value="staff:'.$this->staff->id.'"', false)->assertSeeText('Save as staff due');
    $response = $this->postJson(route('sales.parts.store'), $this->sale)->assertOk();
    $bill = Invoice::findOrFail($response->json('invoice_id'));
    expect((int) $bill->staff_customer_id)->toBe($this->staff->id)->and($bill->customer_id)->toBeNull()
        ->and((float) $bill->due_amount)->toBe(2000.0)->and($bill->status)->toBe('Unpaid')
        ->and((float) $this->stock->fresh()->quantity)->toBe(8.0)->and(Payment::count())->toBe(0)->and(AccountTransaction::count())->toBe(0);
    $this->get(route('invoices.public', $bill->public_token))->assertOk()->assertSeeText($this->staff->name);
    $this->get(route('invoices.public', ['token' => $bill->public_token, 'format' => '80mm']))->assertOk()->assertSeeText($this->staff->name);
    $this->get(route('sales.invoices.show', $bill))->assertOk()->assertSeeText($this->staff->name);
    $this->get(route('sales.parts.index'))->assertOk()->assertSeeText($this->staff->name);
    $this->get(route('sales.invoices'))->assertOk()->assertSeeText($this->staff->name);
    $this->get(route('sales.dues'))->assertOk()->assertSeeText($this->staff->name);
    expect(app(StaffDueService::class)->summary($this->staff->id)['total'])->toBe(2000.0);
});

test('staff can pay a POS purchase in full without creating salary or advance dues', function ($method) {
    $account = $method === 'Cash' ? $this->main : Account::systemAccount('bank');
    $response = $this->postJson(route('sales.parts.store'), array_replace($this->sale, [
        'payments' => [['method' => $method, 'amount' => 2000, 'account_id' => $account->id]],
    ]))->assertOk();
    $bill = Invoice::findOrFail($response->json('invoice_id'));
    expect((int) $bill->staff_customer_id)->toBe($this->staff->id)->and($bill->status)->toBe('Paid')
        ->and((float) $bill->paid_amount)->toBe(2000.0)->and((float) $bill->due_amount)->toBe(0.0)
        ->and((float) $this->stock->fresh()->quantity)->toBe(8.0)
        ->and(Payment::sole()->method)->toBe($method)->and(TechnicianDeduction::count())->toBe(0)
        ->and(app(StaffDueService::class)->summary($this->staff->id)['total'])->toBe(0.0);
    $this->getJson(route('technicians.salaries.preview', ['technician_id' => $this->staff->id, 'month' => '2026-11']))
        ->assertOk()->assertJsonCount(0, 'pending_deductions.items')->assertJsonPath('net_payable', 50000);
    $this->getJson(route('technicians.dues.data', ['technician_id' => $this->staff->id, 'date' => '2026-12-09']))
        ->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('total', 0);
})->with(['Cash', 'Card', 'Bank Transfer']);

test('fully paid staff job cards do not appear as salary or advance dues', function () {
    $this->post(route('jobs.quick.store'), ['is_technician_bike' => 1, 'technician_id' => $this->staff->id,
        'bike_number' => 'STAFF-PAID', 'service_total' => 3000, 'complaint' => 'Staff repair paid immediately'])->assertSessionHasNoErrors();
    $job = JobCard::sole();
    $this->post(route('jobs.invoice', $job), ['staff_repair_payment' => 'normal', 'paid_amount' => 3000,
        'payment_method' => 'Cash', 'account_id' => $this->main->id, 'include_previous_balance' => 0])->assertSessionHasNoErrors();
    $bill = $job->fresh()->invoice;
    expect($bill->status)->toBe('Paid')->and((float) $bill->due_amount)->toBe(0.0)
        ->and(app(StaffDueService::class)->summary($this->staff->id)['total'])->toBe(0.0);
    $this->getJson(route('technicians.salaries.preview', ['technician_id' => $this->staff->id, 'month' => '2026-11']))
        ->assertOk()->assertJsonCount(0, 'pending_deductions.items')->assertJsonPath('net_payable', 50000);
});

test('a staff POS due paid off in full is removed from salary and advance recovery', function () {
    $bill = ($this->bill)('2026-12-09');
    $this->post(route('technicians.dues.collect'), ['technician_id' => $this->staff->id, 'payment_date' => '2026-12-09',
        'due_allocations' => ['invoice_'.$bill->id => 1500], 'account_id' => $this->main->id, 'payment_method' => 'Cash'])->assertSessionHasNoErrors();
    expect($bill->fresh()->status)->toBe('Paid')->and((float) $bill->fresh()->due_amount)->toBe(0.0)
        ->and(app(StaffDueService::class)->summary($this->staff->id)['total'])->toBe(0.0);
    $this->getJson(route('technicians.salaries.preview', ['technician_id' => $this->staff->id, 'month' => '2026-11']))
        ->assertOk()->assertJsonCount(0, 'pending_deductions.items')->assertJsonPath('net_payable', 50000);
});

test('earlier salary months offer old POS bills today job bills and today loans with separate chosen recoveries', function () {
    $old = ($this->bill)();
    $today = ($this->bill)('2026-12-09');
    $job = JobCard::create(['number' => 'TODAY-STAFF-JOB', 'is_staff_bike' => true, 'staff_bike_owner_id' => $this->staff->id,
        'is_quick_job' => true, 'quick_bike_details' => ['number' => 'STAFF-909'], 'status' => 'Billed', 'created_by' => auth()->id()]);
    $repair = ($this->bill)('2026-12-09');
    $repair->update(['staff_customer_id' => null, 'job_card_id' => $job->id, 'invoice_type' => 'Job Card Bill']);
    $loan = TechnicianDeduction::create(['technician_id' => $this->staff->id, 'source_type' => 'staff_loan', 'deduction_name' => 'Today loan',
        'amount' => 3000, 'deduction_date' => '2026-12-09', 'status' => 'pending', 'created_by' => auth()->id()]);
    $input = ['technician_id' => $this->staff->id, 'month' => '2026-11',
        'old_balance_installments' => [$loan->id => 800],
        'bike_installments' => ['invoice_'.$old->id => 400, 'invoice_'.$today->id => 500, 'invoice_'.$repair->id => 600]];
    $this->getJson(route('technicians.salaries.preview', $input))->assertOk()->assertJsonCount(3, 'pending_deductions.items')
        ->assertJsonCount(1, 'old_balances')->assertJsonPath('old_balances.0.date', '2026-12-09')->assertJsonPath('net_payable', 47700);
    $this->post(route('technicians.salaries.store'), $input)->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::sole();
    expect((float) $old->fresh()->due_amount)->toBe(1500.0)->and(Payment::count())->toBe(0);
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
    expect((float) $old->fresh()->due_amount)->toBe(1100.0)->and((float) $today->fresh()->due_amount)->toBe(1000.0)
        ->and((float) $repair->fresh()->due_amount)->toBe(900.0)->and((float) $loan->fresh()->recovered_amount)->toBe(800.0)
        ->and(Payment::where('method', 'Salary Deduction')->count())->toBe(3)->and(AccountTransaction::count())->toBe(0);
    $this->postJson(route('technicians.salaries.finalize', $sheet))->assertUnprocessable();
    $this->post(route('technicians.salaries.reopen', $sheet), ['reason' => 'Review staff purchase recoveries'])->assertSessionHasNoErrors();
    expect((float) $old->fresh()->due_amount)->toBe(1500.0)->and((float) $today->fresh()->due_amount)->toBe(1500.0)
        ->and((float) $repair->fresh()->due_amount)->toBe(1500.0)->and((float) $loan->fresh()->recovered_amount)->toBe(0.0);
});

test('unrecovered advances from old months and today are included once in an earlier salary month', function () {
    $make = fn ($number, $date, $month, $amount, $status = 'Pending Deduction') => TechnicianAdvance::create([
        'number' => $number, 'technician_id' => $this->staff->id, 'account_id' => $this->main->id,
        'payment_date' => $date, 'deduct_month' => $month.'-01', 'amount' => $amount, 'payment_method' => 'Cash',
        'status' => $status, 'created_by' => auth()->id(),
    ]);
    $old = $make('OLD-ADV', '2025-02-10', '2025-02', 2000);
    $today = $make('TODAY-ADV', '2026-12-09', '2026-12', 3000);
    $make('CANCELLED-ADV', '2026-12-09', '2026-12', 700, 'Cancelled');
    $make('DEDUCTED-ADV', '2026-11-01', '2026-11', 800, 'Deducted');
    $make('SCHEDULED-ADV', '2026-12-09', '2027-01', 900);
    $make('FUTURE-ADV', '2026-12-10', '2026-12', 1000);
    $input = ['technician_id' => $this->staff->id, 'month' => '2026-11'];
    $this->getJson(route('technicians.salaries.preview', $input))->assertOk()->assertJsonCount(2, 'advance_summary.items')
        ->assertJsonPath('total_advance_deduction', 5000)->assertJsonPath('net_payable', 45000);
    $this->post(route('technicians.salaries.store'), $input)->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::sole();
    $this->post(route('technicians.salaries.finalize', $sheet))->assertSessionHasNoErrors();
    expect($old->fresh()->status)->toBe('Deducted')->and($today->fresh()->status)->toBe('Deducted')
        ->and(app(SalaryCalculationService::class)->getAdvanceSummary($this->staff->id, '2026-12')['total_amount'])->toBe(0.0);
    $this->post(route('technicians.salaries.reopen', $sheet), ['reason' => 'Restore advance recovery selection'])->assertSessionHasNoErrors();
    expect(app(SalaryCalculationService::class)->getAdvanceSummary($this->staff->id, '2026-11')['total_amount'])->toBe(5000.0);
});

test('same day advances can settle POS bills and reversal restores the original due', function () {
    $bill = ($this->bill)('2026-12-09');
    $this->post(route('technicians.advances.store'), ['technician_id' => $this->staff->id, 'payment_date' => '2026-12-09',
        'amount' => 2000, 'account_id' => $this->main->id, 'payment_method' => 'Cash', 'deduct_month' => '2026-12',
        'due_allocations_present' => 1, 'due_allocations' => ['invoice_'.$bill->id => 1000]])->assertSessionHasNoErrors();
    $advance = TechnicianAdvance::sole();
    expect((float) $bill->fresh()->due_amount)->toBe(500.0)->and((float) $advance->net_amount)->toBe(1000.0)
        ->and(Payment::sole()->method)->toBe('Advance Deduction');
    $this->delete(route('technicians.advances.destroy', $advance))->assertSessionHasNoErrors();
    expect((float) $bill->fresh()->due_amount)->toBe(1500.0)->and($this->main->fresh()->balance)->toBe(100000.0);
});

test('staff quotations do not become debts and preserve their purchaser when loaded into POS', function () {
    $response = $this->postJson(route('sales.parts.store'), array_replace($this->sale, ['invoice_type' => 'Quotation']))->assertOk();
    $quote = Invoice::findOrFail($response->json('invoice_id'));
    expect(app(StaffDueService::class)->summary($this->staff->id)['total'])->toBe(0.0);
    $this->get(route('sales.parts', ['quotation' => $quote->id]))->assertOk()->assertSee('staff_customer_id', false);
    $response = $this->postJson(route('sales.parts.store'), $this->sale + ['source_quotation_id' => $quote->id])->assertOk();
    expect((int) Invoice::findOrFail($response->json('invoice_id'))->staff_customer_id)->toBe($this->staff->id)
        ->and(app(StaffDueService::class)->summary($this->staff->id)['total'])->toBe(2000.0);
});

test('inactive and missing staff purchasers cannot create a sale or move stock', function () {
    $this->postJson(route('sales.parts.store'), array_replace($this->sale, ['staff_customer_id' => null]))->assertUnprocessable();
    $this->staff->update(['active' => false]);
    $this->postJson(route('sales.parts.store'), $this->sale)->assertUnprocessable();
    expect(Invoice::count())->toBe(0)->and((float) $this->stock->fresh()->quantity)->toBe(10.0);
});

test('new loans and changed staff bill balances invalidate stale salary drafts', function () {
    $bill = ($this->bill)();
    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-11',
        'bike_installments' => ['invoice_'.$bill->id => 500]])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::sole();
    $bill->update(['paid_amount' => 100, 'due_amount' => 1400]);
    $this->postJson(route('technicians.salaries.finalize', $sheet))->assertUnprocessable();
    expect($sheet->fresh()->status)->toBe('Draft')->and(Payment::count())->toBe(0);
    $bill->update(['paid_amount' => 0, 'due_amount' => 1500]);
    TechnicianDeduction::create(['technician_id' => $this->staff->id, 'source_type' => 'staff_loan', 'deduction_name' => 'New same-day loan',
        'amount' => 700, 'deduction_date' => '2026-12-09', 'status' => 'pending', 'created_by' => auth()->id()]);
    $this->postJson(route('technicians.salaries.finalize', $sheet))->assertUnprocessable();
    expect($sheet->fresh()->status)->toBe('Draft')->and(Payment::count())->toBe(0);
});

test('a same day salary payment deducts a staff POS bill once and later partial payments do not repeat recovery', function () {
    $bill = ($this->bill)('2026-12-09');
    $this->post(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-11',
        'bike_installments' => ['invoice_'.$bill->id => 500]])->assertSessionHasNoErrors();
    $sheet = TechnicianSalarySheet::sole();
    $this->post(route('technicians.salaries.finalize', $sheet), ['amount' => 10000, 'account_id' => $this->main->id,
        'payment_method' => 'Cash', 'payment_date' => '2026-12-09'])->assertSessionHasNoErrors();
    expect($sheet->fresh()->status)->toBe('Partially Paid')->and((float) $sheet->fresh()->balance_amount)->toBe(39500.0)
        ->and((float) $bill->fresh()->due_amount)->toBe(1000.0)->and($this->main->fresh()->balance)->toBe(90000.0);
    $this->post(route('technicians.salaries.pay', $sheet), ['amount' => 39500, 'account_id' => $this->main->id,
        'payment_method' => 'Cash', 'payment_date' => '2026-12-09'])->assertSessionHasNoErrors();
    expect($sheet->fresh()->status)->toBe('Paid')->and((float) $bill->fresh()->due_amount)->toBe(1000.0)
        ->and(Payment::where('method', 'Salary Deduction')->count())->toBe(1)->and($this->main->fresh()->balance)->toBe(50500.0);
    $offset = Payment::where('method', 'Salary Deduction')->sole();
    $this->get(route('technicians.salaries.repairs.edit', $offset))->assertOk();
    $this->put(route('technicians.salaries.repairs.update', $offset), ['amount' => 300, 'expected_amount' => 500,
        'reason' => 'Correct agreed staff purchase deduction'])->assertSessionHasNoErrors();
    expect((float) $bill->fresh()->due_amount)->toBe(1200.0)->and((float) $sheet->fresh()->balance_amount)->toBe(200.0)
        ->and($this->main->fresh()->balance)->toBe(50500.0);
});

test('partly paid staff purchases expose only their remaining due and hide other staff bills', function () {
    $response = $this->postJson(route('sales.parts.store'), array_replace($this->sale, [
        'payments' => [['method' => 'Cash', 'amount' => 700, 'account_id' => $this->main->id]],
    ]))->assertOk();
    $bill = Invoice::findOrFail($response->json('invoice_id'));
    $foreign = ($this->bill)();
    $other = Technician::create(['name' => 'Other staff purchaser', 'phone' => '0775000910', 'active' => true]);
    $foreign->update(['staff_customer_id' => $other->id]);
    $this->getJson(route('technicians.salaries.preview', ['technician_id' => $this->staff->id, 'month' => '2026-11']))
        ->assertOk()->assertJsonCount(1, 'pending_deductions.items')->assertJsonPath('pending_deductions.items.0.remaining_balance', 1300);
    $this->postJson(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-11',
        'bike_installments' => ['invoice_'.$foreign->id => 500]])->assertUnprocessable();
    $this->postJson(route('technicians.salaries.store'), ['technician_id' => $this->staff->id, 'month' => '2026-11',
        'bike_installments' => ['invoice_'.$bill->id => 1301]])->assertUnprocessable();
    expect(TechnicianSalarySheet::count())->toBe(0)->and((float) $bill->fresh()->due_amount)->toBe(1300.0);
});

test('POS bills recovered by an advance cannot be edited returned or cancelled behind the recovery', function () {
    $response = $this->postJson(route('sales.parts.store'), $this->sale)->assertOk();
    $bill = Invoice::findOrFail($response->json('invoice_id'));
    $this->post(route('technicians.advances.store'), ['technician_id' => $this->staff->id, 'payment_date' => '2026-12-09',
        'amount' => 2000, 'account_id' => $this->main->id, 'payment_method' => 'Cash', 'deduct_month' => '2026-12',
        'due_allocations_present' => 1, 'due_allocations' => ['invoice_'.$bill->id => 1000]])->assertSessionHasNoErrors();
    $this->getJson(route('sales.parts.edit', $bill))->assertUnprocessable();
    $this->postJson(route('sales.parts.return.store', $bill), ['reason' => 'Return recovered item', 'quantities' => [$bill->items()->sole()->id => 1]])->assertUnprocessable();
    $this->deleteJson(route('sales.parts.destroy', $bill), ['reason' => 'Delete recovered item'])->assertUnprocessable();
    expect((float) $bill->fresh()->due_amount)->toBe(1000.0)->and($bill->fresh()->status)->toBe('Partially Paid')
        ->and((float) $this->stock->fresh()->quantity)->toBe(8.0);
});
