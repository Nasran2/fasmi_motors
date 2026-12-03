<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Cheque;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Payment;
use App\Models\User;
use App\Services\SettlementService;
use App\Support\InvoiceDocument;
use App\Support\PreviousCustomerBalance;

beforeEach(function () {
    $this->actingAs(User::factory()->create())->withOpenCashier();
    Account::ensureSystemAccounts();
    $this->customer = Customer::create(['name' => 'Two Bike Customer', 'phone' => '0778000001']);
    $this->bikes = collect(['BIKE-ONE', 'BIKE-TWO'])->map(fn ($number) => $this->customer->bikes()->create(['number' => $number, 'model' => 'Yamaha']));
    $this->jobs = collect();
    $this->bills = collect();
    foreach ([100, 200, 300] as $i => $amount) {
        $date = today()->subDays(20 - 8 * $i);
        $intake = $this->bikes[$i === 1 ? 1 : 0]->intakes()->create(['intake_number' => 'IN-MULTI-'.$i, 'complaint' => 'Repair', 'created_by' => auth()->id()]);
        $job = JobCard::create(['number' => 'JOB-MULTI-'.$i, 'bike_intake_id' => $intake->id, 'status' => 'Billed', 'priority' => 'Normal', 'service_total' => $amount, 'bill_date' => $date, 'created_by' => auth()->id()]);
        $this->jobs->push($job);
        $this->bills->push(Invoice::create(['number' => 'INV-MULTI-'.$i, 'invoice_type' => 'Job Card Bill', 'job_card_id' => $job->id, 'customer_id' => $this->customer->id, 'bike_id' => $intake->bike_id, 'bill_date' => $date, 'subtotal' => $amount, 'service_amount' => $amount, 'total' => $amount, 'due_amount' => $amount, 'status' => 'Unpaid', 'public_token' => 'multi-token-'.$i, 'created_by' => auth()->id()]));
    }
    $this->cash = ['method' => 'Cash', 'amount' => 250, 'account_id' => Account::systemAccount('main')->id];
});

test('every old and new bill lists customer dues across both bikes with current statuses', function () {
    foreach ($this->jobs as $i => $job) {
        expect(PreviousCustomerBalance::forJob($job)->pluck('invoice_id')->all())->toEqualCanonicalizing($this->bills->except($i)->pluck('id')->all());
        $this->get(route('jobs.show', $job))->assertOk()->assertSeeText('Customer total due:')->assertSeeText('Rs. 600.00')->assertSeeText('BIKE-ONE')->assertSeeText('BIKE-TWO');
        foreach (['a4', 'a5', '80mm'] as $format) {
            $this->get(route('invoices.public', ['token' => $this->bills[$i]->public_token, 'format' => $format]))->assertOk()
                ->assertSeeText('Customer bills')->assertSeeText('BIKE-ONE')->assertSeeText('BIKE-TWO')->assertSeeText('600.00');
        }
    }
});

test('payments with no selected bills cover oldest first and all bill views reflect paid and partial statuses', function () {
    $this->post(route('jobs.dues.payment', $this->jobs[2]), ['paid_at' => today()->toDateString(), 'payments' => [$this->cash]])->assertSessionHasNoErrors();
    expect((float) $this->bills[0]->fresh()->due_amount)->toBe(0.0)->and($this->bills[0]->fresh()->status)->toBe('Paid')
        ->and((float) $this->bills[1]->fresh()->due_amount)->toBe(50.0)->and((float) $this->bills[2]->fresh()->due_amount)->toBe(300.0)
        ->and((float) Payment::sum('amount'))->toBe(250.0)->and(Account::systemAccount('main')->balance)->toBe(250.0);
    foreach ($this->bills as $bill) {
        expect(InvoiceDocument::data($bill->fresh())['totalBalanceDue'])->toBe(350.0);
        $this->get(route('invoices.public', $bill->public_token))->assertOk()->assertSeeText('350.00')->assertSeeText('Paid');
    }
});

test('a fully paid older bill can collect a newer bill across another bike', function () {
    $this->bills[0]->update(['paid_amount' => 100, 'due_amount' => 0, 'status' => 'Paid']);
    $this->post(route('jobs.dues.payment', $this->jobs[0]), ['paid_at' => today()->toDateString(), 'invoice_ids' => [$this->bills[1]->id], 'payments' => [array_replace($this->cash, ['amount' => 200])]])->assertSessionHasNoErrors();
    expect($this->bills[1]->fresh()->status)->toBe('Paid')->and($this->bills[0]->payments()->count())->toBe(0);
    $this->get(route('invoices.public', $this->bills[0]->public_token))->assertOk()
        ->assertDontSeeText('JOB-MULTI-1')
        ->assertSeeText('JOB-MULTI-2')
        ->assertSeeText('Paid')
        ->assertSeeText('300.00');
});

test('per bill inclusion choices persist on old bills without hiding debts from other bills', function () {
    $this->put(route('jobs.update', $this->jobs[0]), ['status' => 'Billed', 'balance_selection_present' => 1, 'excluded_balance_invoice_ids' => [$this->bills[2]->id]])->assertSessionHasNoErrors();
    expect($this->jobs[0]->fresh()->excluded_balance_invoice_ids)->toBe([$this->bills[2]->id]);
    expect(InvoiceDocument::data($this->bills[0]->fresh())['totalBalanceDue'])->toBe(300.0)
        ->and(InvoiceDocument::data($this->bills[1]->fresh())['totalBalanceDue'])->toBe(600.0);
    $this->get(route('invoices.public', $this->bills[0]->public_token))->assertDontSeeText('JOB-MULTI-2');
    $this->get(route('jobs.show', $this->jobs[0]))->assertOk()->assertSeeText('JOB-MULTI-2')->assertSeeText('Rs. 600.00');
    $this->put(route('jobs.update', $this->jobs[0]), ['status' => 'Billed', 'balance_selection_present' => 1])->assertSessionHasNoErrors();
    expect(InvoiceDocument::data($this->bills[0]->fresh())['totalBalanceDue'])->toBe(600.0);
});

test('exact payment allocations respect amounts and calculate excess cash only once', function () {
    $this->post(route('jobs.dues.payment', $this->jobs[1]), [
        'paid_at' => today()->toDateString(), 'invoice_ids' => [$this->bills[0]->id, $this->bills[2]->id],
        'bill_allocations' => [$this->bills[0]->id => 20, $this->bills[2]->id => 100],
        'payments' => [array_replace($this->cash, ['amount' => 150])],
    ])->assertSessionHasNoErrors();
    expect((float) $this->bills[0]->fresh()->due_amount)->toBe(80.0)->and((float) $this->bills[1]->fresh()->due_amount)->toBe(200.0)
        ->and((float) $this->bills[2]->fresh()->due_amount)->toBe(200.0)->and((float) Payment::sum('received_amount'))->toBe(150.0)
        ->and((float) Payment::sum('change_amount'))->toBe(30.0)->and(Account::systemAccount('main')->balance)->toBe(120.0);
});

test('invalid allocations cannot change any bill or record money', function () {
    $base = ['paid_at' => today()->toDateString(), 'invoice_ids' => [$this->bills[0]->id], 'payments' => [$this->cash]];
    foreach ([[$this->bills[0]->id => 101], [$this->bills[1]->id => 10], [$this->bills[0]->id => -1], [$this->bills[0]->id => '1.001'], [$this->bills[0]->id => 0]] as $amounts) {
        $this->postJson(route('jobs.dues.payment', $this->jobs[2]), $base + ['bill_allocations' => $amounts])->assertUnprocessable();
    }
    $this->postJson(route('jobs.dues.payment', $this->jobs[2]), ['paid_at' => today()->toDateString(), 'invoice_ids' => [], 'payments' => []])->assertUnprocessable();
    expect(Payment::count())->toBe(0)->and(AccountTransaction::count())->toBe(0)->and((float) Invoice::sum('due_amount'))->toBe(600.0);
});

test('cheque allocation clearing and return keep every bill and balance consistent', function () {
    $cheque = ['method' => 'Cheque', 'amount' => 200, 'account_id' => Account::systemAccount('bank')->id, 'cheque_date' => today()->toDateString(), 'cheque_number' => 'MULTI-CHQ', 'bank_name' => 'Test Bank'];
    $this->post(route('jobs.dues.payment', $this->jobs[1]), ['paid_at' => today()->toDateString(), 'bill_allocations' => [$this->bills[0]->id => 50, $this->bills[2]->id => 150], 'payments' => [$cheque]])->assertSessionHasNoErrors();
    $record = Cheque::sole();
    expect($record->payments()->count())->toBe(2)->and((float) $this->bills[0]->fresh()->hold_amount)->toBe(50.0)->and(AccountTransaction::count())->toBe(0);
    app(SettlementService::class)->resolve($record, 'Cleared', today()->toDateString());
    expect((float) $this->bills[0]->fresh()->paid_amount)->toBe(50.0)->and((float) $this->bills[2]->fresh()->paid_amount)->toBe(150.0);
    app(SettlementService::class)->resolve($record->fresh(), 'Returned', reason: 'Cheque rejected');
    expect((float) Invoice::sum('due_amount'))->toBe(600.0)->and(Account::systemAccount('bank')->balance)->toBe(0.0);
});

test('new bill generation supports exact allocations and saves inclusion choices atomically', function () {
    $intake = $this->bikes[1]->intakes()->create(['intake_number' => 'IN-GENERATE-ALLOC', 'complaint' => 'Repair', 'created_by' => auth()->id()]);
    $job = JobCard::create(['number' => 'JOB-GENERATE-ALLOC', 'bike_intake_id' => $intake->id, 'status' => 'Received', 'priority' => 'Normal', 'service_total' => 400, 'created_by' => auth()->id()]);
    $this->post(route('jobs.invoice', $job), ['payments' => [$this->cash], 'bill_allocations' => ['current' => 200, $this->bills[1]->id => 50], 'balance_selection_present' => 1, 'excluded_balance_invoice_ids' => [$this->bills[0]->id]])->assertSessionHasNoErrors();
    expect((float) $job->fresh()->invoice->paid_amount)->toBe(200.0)->and((float) $this->bills[0]->fresh()->due_amount)->toBe(100.0)
        ->and((float) $this->bills[1]->fresh()->due_amount)->toBe(150.0)->and($job->fresh()->excluded_balance_invoice_ids)->toBe([$this->bills[0]->id]);
});

test('bill preferences and allocations cannot reference another customer or shop', function () {
    $other = Customer::create(['name' => 'Other Bill Owner', 'phone' => '0778000002']);
    foreach ([['customer_id' => $other->id], ['shop_type' => 'helmet']] as $i => $changes) {
        $foreign = Invoice::create(array_replace(['number' => 'INV-FOREIGN-'.$i, 'invoice_type' => 'Parts Sale', 'customer_id' => $this->customer->id, 'subtotal' => 100, 'total' => 100, 'due_amount' => 100, 'status' => 'Unpaid', 'public_token' => 'foreign-token-'.$i, 'created_by' => auth()->id()], $changes));
        $this->putJson(route('jobs.update', $this->jobs[0]), ['status' => 'Billed', 'balance_selection_present' => 1, 'excluded_balance_invoice_ids' => [$foreign->id]])->assertUnprocessable();
        $this->postJson(route('jobs.dues.payment', $this->jobs[0]), ['paid_at' => today()->toDateString(), 'bill_allocations' => [$foreign->id => 50], 'payments' => [$this->cash]])->assertUnprocessable();
    }
    expect(Payment::count())->toBe(0)->and($this->jobs[0]->fresh()->excluded_balance_invoice_ids)->toBeNull();
});

test('legacy bills missing customer ids remain visible across bikes and empty selection uses oldest first', function () {
    $this->bills[1]->update(['customer_id' => null, 'bike_id' => null]);
    expect(PreviousCustomerBalance::forJob($this->jobs[0])->pluck('invoice_id'))->toContain($this->bills[1]->id);
    $this->post(route('jobs.dues.payment', $this->jobs[2]), ['paid_at' => today()->toDateString(), 'invoice_ids' => [], 'payments' => [$this->cash]])->assertSessionHasNoErrors();
    expect((float) $this->bills[0]->fresh()->due_amount)->toBe(0.0)->and((float) $this->bills[1]->fresh()->due_amount)->toBe(50.0)
        ->and($this->bills[1]->fresh()->customer_id)->toBe($this->customer->id);
});

test('excluding a paid allocation preserves the full tender and explains money applied outside the printed balance', function () {
    $this->post(route('jobs.dues.payment', $this->jobs[0]), ['paid_at' => today()->toDateString(), 'bill_allocations' => [$this->bills[1]->id => 50, $this->bills[2]->id => 100], 'payments' => [array_replace($this->cash, ['amount' => 150])]])->assertSessionHasNoErrors();
    $this->jobs[0]->update(['excluded_balance_invoice_ids' => [$this->bills[2]->id]]);
    $data = InvoiceDocument::data($this->bills[0]->fresh());
    expect($data['summaryPaid'])->toBe(50.0)->and($data['summaryReceived'])->toBe(150.0)->and($data['excludedPaymentAllocation'])->toBe(100.0)
        ->and($data['totalBalanceDue'])->toBe(250.0);
    foreach (['a4', '80mm'] as $format) {
        $this->get(route('invoices.public', ['token' => $this->bills[0]->public_token, 'format' => $format]))->assertOk()->assertSeeText('Allocated to bills not included');
    }
});

test('extra cash after another payment row settles selected allocations never pays an unselected bill', function () {
    $card = ['method' => 'Card', 'amount' => 50, 'account_id' => Account::systemAccount('bank')->id];
    $this->post(route('jobs.dues.payment', $this->jobs[0]), ['paid_at' => today()->toDateString(),
        'invoice_ids' => [$this->bills[2]->id], 'bill_allocations' => [$this->bills[2]->id => 50],
        'payments' => [$card, array_replace($this->cash, ['amount' => 75])],
    ])->assertSessionHasNoErrors();
    expect((float) $this->bills[0]->fresh()->due_amount)->toBe(100.0)->and((float) $this->bills[1]->fresh()->due_amount)->toBe(200.0)
        ->and((float) $this->bills[2]->fresh()->due_amount)->toBe(250.0)->and((float) Payment::sum('amount'))->toBe(50.0)
        ->and((float) Payment::sum('received_amount'))->toBe(125.0)->and((float) Payment::sum('change_amount'))->toBe(75.0)
        ->and(Account::systemAccount('bank')->balance)->toBe(48.75);
});

test('default payment skips unchecked outstanding bills and pays selected balances oldest first', function () {
    $this->jobs[2]->update(['excluded_balance_invoice_ids' => [$this->bills[0]->id]]);
    $this->post(route('jobs.dues.payment', $this->jobs[2]), ['paid_at' => today()->toDateString(), 'payments' => [$this->cash]])->assertSessionHasNoErrors();
    expect((float) $this->bills[0]->fresh()->due_amount)->toBe(100.0)
        ->and((float) $this->bills[1]->fresh()->due_amount)->toBe(0.0)
        ->and((float) $this->bills[2]->fresh()->due_amount)->toBe(250.0);
});

test('default payment covers only the current bill when outstanding balances are disabled', function () {
    $this->jobs[2]->update(['show_previous_balance_on_bill' => false]);
    $this->post(route('jobs.dues.payment', $this->jobs[2]), ['paid_at' => today()->toDateString(), 'payments' => [$this->cash]])->assertSessionHasNoErrors();
    expect((float) $this->bills[0]->fresh()->due_amount)->toBe(100.0)
        ->and((float) $this->bills[1]->fresh()->due_amount)->toBe(200.0)
        ->and((float) $this->bills[2]->fresh()->due_amount)->toBe(50.0);
});

test('payment uses unsaved outstanding selections and saves them together with the collection', function () {
    $this->post(route('jobs.dues.payment', $this->jobs[2]), ['paid_at' => today()->toDateString(),
        'balance_selection_present' => 1, 'show_previous_balance_on_bill' => 1,
        'excluded_balance_invoice_ids' => [$this->bills[0]->id], 'invoice_ids' => [], 'payments' => [$this->cash],
    ])->assertSessionHasNoErrors();
    expect((float) $this->bills[0]->fresh()->due_amount)->toBe(100.0)
        ->and((float) $this->bills[1]->fresh()->due_amount)->toBe(0.0)
        ->and((float) $this->bills[2]->fresh()->due_amount)->toBe(250.0)
        ->and($this->jobs[2]->fresh()->excluded_balance_invoice_ids)->toBe([$this->bills[0]->id]);
});

test('invalid payment leaves outstanding preferences and every bill unchanged', function () {
    $this->postJson(route('jobs.dues.payment', $this->jobs[2]), ['paid_at' => today()->toDateString(),
        'balance_selection_present' => 1, 'show_previous_balance_on_bill' => 0,
        'excluded_balance_invoice_ids' => [$this->bills[0]->id],
        'bill_allocations' => [$this->bills[2]->id => 301], 'payments' => [$this->cash],
    ])->assertUnprocessable();
    expect($this->jobs[2]->fresh()->show_previous_balance_on_bill)->toBeTrue()
        ->and($this->jobs[2]->fresh()->excluded_balance_invoice_ids)->toBeNull()
        ->and((float) Invoice::sum('due_amount'))->toBe(600.0)->and(Payment::count())->toBe(0);
});

test('invoice generation and advances follow the outstanding bill checkboxes', function () {
    $intake = $this->bikes[1]->intakes()->create(['intake_number' => 'IN-SELECTED-GENERATE', 'complaint' => 'Repair', 'created_by' => auth()->id()]);
    $job = JobCard::create(['number' => 'JOB-SELECTED-GENERATE', 'bike_intake_id' => $intake->id, 'status' => 'Received', 'priority' => 'Normal', 'service_total' => 400, 'created_by' => auth()->id()]);
    $this->post(route('jobs.advances.store', $job), ['advance_amount' => 100, 'advance_method' => 'Cash', 'advance_account_id' => Account::systemAccount('main')->id, 'advance_paid_at' => today()->toDateString(), 'send_advance_sms' => 0])->assertSessionHasNoErrors();
    $this->post(route('jobs.invoice', $job), ['show_previous_balance_on_bill' => 1, 'balance_selection_present' => 1,
        'excluded_balance_invoice_ids' => [$this->bills[0]->id], 'payments' => [$this->cash],
    ])->assertSessionHasNoErrors();
    expect((float) $this->bills[0]->fresh()->due_amount)->toBe(100.0)
        ->and((float) $this->bills[1]->fresh()->due_amount)->toBe(0.0)
        ->and((float) $this->bills[2]->fresh()->due_amount)->toBe(150.0)
        ->and((float) $job->fresh()->invoice->due_amount)->toBe(400.0)
        ->and($job->fresh()->excluded_balance_invoice_ids)->toBe([$this->bills[0]->id]);
});

test('explicit bill amounts can override the saved default payment selection', function () {
    $this->jobs[2]->update(['excluded_balance_invoice_ids' => [$this->bills[0]->id]]);
    $this->post(route('jobs.dues.payment', $this->jobs[2]), ['paid_at' => today()->toDateString(),
        'bill_allocations' => [$this->bills[0]->id => 50, $this->bills[2]->id => 200], 'payments' => [$this->cash],
    ])->assertSessionHasNoErrors();
    expect((float) $this->bills[0]->fresh()->due_amount)->toBe(50.0)
        ->and((float) $this->bills[1]->fresh()->due_amount)->toBe(200.0)
        ->and((float) $this->bills[2]->fresh()->due_amount)->toBe(100.0);
});
