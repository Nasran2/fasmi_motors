<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\BikeIntake;
use App\Models\Cheque;
use App\Models\JobCard;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CashierService;
use App\Services\CollectionReportService;

beforeEach(function () {
    $this->actingAs(User::factory()->create())->withOpenCashier();
    $this->post(route('intakes.store'), ['bike_number' => 'SOURCE-100', 'bike_model' => 'Honda', 'complaint' => 'Service'])->assertSessionHasNoErrors();
    $this->post(route('jobs.store'), ['bike_intake_id' => BikeIntake::sole()->id, 'priority' => 'Normal'])->assertSessionHasNoErrors();
    $this->job = JobCard::sole();
});

function saveIncomeRows($test, array $rows, array $amounts = []): void
{
    $test->put(route('jobs.update', $test->job), ['status' => 'Received', 'main_account_charges' => $rows] + $amounts)->assertSessionHasNoErrors();
}

function receiveIncomePayment($test, float $amount, string $method = 'Cash', ?string $destination = null)
{
    $row = ['method' => $method, 'amount' => $amount, 'account_id' => Account::systemAccount($method === 'Cash' ? 'main' : 'bank')->id];
    if ($destination) {
        $row['receiving_account'] = $destination;
    }
    if (! $test->job->fresh()->invoice) {
        $test->post(route('jobs.invoice', $test->job), ['payments' => [$row]])->assertSessionHasNoErrors();
    } else {
        $test->post(route('jobs.dues.payment', $test->job), ['paid_at' => today()->toDateString(),
            'invoice_ids' => [$test->job->fresh()->invoice->id], 'payments' => [$row]])->assertSessionHasNoErrors();
    }

    return $test->job->fresh()->invoice->payments()->latest('id')->firstOrFail();
}

test('each income row saves a source and credits only its chosen cash or bank pool', function () {
    saveIncomeRows($this, [
        ['name' => 'Pickup', 'amount' => 120],
        ['name' => 'Cash income', 'amount' => 80, 'source' => 'spare_parts_cashier'],
        ['name' => 'Opening income', 'amount' => 40, 'source' => 'spare_parts', 'show_on_bill' => 0],
        ['name' => 'Bank income', 'amount' => 60, 'source' => 'bank'],
    ], ['service_total' => 200, 'labor_total' => 100, 'other_total' => 150]);
    expect($this->job->fresh()->main_account_charges[0]['source'])->toBe('main');
    receiveIncomePayment($this, 750);
    expect(Account::systemAccount('main')->balance)->toBe(420.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(270.0)
        ->and(Account::systemAccount('bank')->balance)->toBe(60.0);
    $rows = app(CollectionReportService::class)->rows(today()->toDateString(), today()->toDateString());
    expect((float) $rows->sum('amount'))->toBe(750.0)
        ->and((float) $rows->where('in_drawer', true)->sum('amount'))->toBe(650.0)
        ->and((float) $rows->sum(fn ($row) => $row['components']['service']))->toBe(500.0);
    $summary = app(CashierService::class)->summary(today()->toDateString());
    expect($summary['cash_received'])->toBe(650.0)->and($summary['bank_received'])->toBe(60.0);
    $this->get(route('jobs.show', $this->job))->assertOk()->assertSeeText('Source')->assertSee('main_account_charges[', false);
});

test('partial receipts fund each income row once in order after base service', function () {
    saveIncomeRows($this, [
        ['name' => 'Cash', 'amount' => 50, 'source' => 'spare_parts_cashier'],
        ['name' => 'Opening', 'amount' => 75, 'source' => 'spare_parts'],
        ['name' => 'Bank', 'amount' => 25, 'source' => 'bank'],
        ['name' => 'Main', 'amount' => 50],
    ], ['service_total' => 100, 'labor_total' => 20]);
    $expected = [[125, 100, 25, 0], [70, 0, 70, 0], [55, 0, 30, 25], [70, 70, 0, 0]];
    foreach ($expected as [$amount, $main, $spare, $bank]) {
        $payment = receiveIncomePayment($this, $amount);
        $allocation = app(AccountService::class)->paymentReceiptAllocation($payment->invoice, $payment);
        expect($allocation['main'])->toBe($main * 100)->and($allocation['spare_parts'])->toBe($spare * 100)
            ->and($allocation['bank'] ?? 0)->toBe($bank * 100);
    }
    expect(Account::systemAccount('main')->balance)->toBe(170.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(125.0)
        ->and(Account::systemAccount('bank')->balance)->toBe(25.0);
    $before = AccountTransaction::count();
    app(AccountService::class)->reallocateInvoiceReceipts($this->job->fresh()->invoice);
    expect(AccountTransaction::count())->toBe($before);
});

test('changing only a saved source moves existing income between accounts and pools', function () {
    saveIncomeRows($this, [['name' => 'Pickup', 'amount' => 100]]);
    receiveIncomePayment($this, 100);
    $this->post(route('jobs.unlock', $this->job), ['status' => 'Diagnosis', 'reason' => 'Correct income account'])->assertSessionHasNoErrors();
    foreach (['spare_parts_cashier', 'spare_parts', 'bank', 'main'] as $source) {
        $this->put(route('jobs.update', $this->job), ['status' => 'Diagnosis',
            'main_account_charges' => [['name' => 'Pickup', 'amount' => 100, 'source' => $source]]])->assertSessionHasNoErrors();
        foreach (['main', 'spare_parts', 'bank'] as $type) {
            expect(Account::systemAccount($type)->balance)->toBe($type === str_replace('_cashier', '', $source) ? 100.0 : 0.0);
        }
        $collections = app(CollectionReportService::class)->rows(today()->toDateString(), today()->toDateString());
        expect((float) $collections->sum('amount'))->toBe(100.0)
            ->and((float) $collections->where('in_drawer', true)->sum('amount'))->toBe(in_array($source, ['main', 'spare_parts_cashier']) ? 100.0 : 0.0);
        $before = AccountTransaction::count();
        app(AccountService::class)->reallocateInvoiceReceipts($this->job->fresh()->invoice);
        expect(AccountTransaction::count())->toBe($before);
    }
});

test('invalid row sources are rejected without changing saved income', function () {
    saveIncomeRows($this, [['name' => 'Pickup', 'amount' => 100]]);
    $this->put(route('jobs.update', $this->job), ['status' => 'Received',
        'main_account_charges' => [['name' => 'Pickup', 'amount' => 100, 'source' => 'unknown']]])->assertSessionHasErrors('main_account_charges.0.source');
    expect($this->job->fresh()->main_account_charges[0]['source'])->toBe('main');
});

test('an explicit receiving account still overrides automatic row allocation', function () {
    saveIncomeRows($this, [['name' => 'Pickup', 'amount' => 100, 'source' => 'spare_parts']]);
    receiveIncomePayment($this, 100, destination: 'main');
    expect(Account::systemAccount('main')->balance)->toBe(100.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(0.0);
});

test('noncash receipts preserve Bank collection and convert only the chosen Main share', function () {
    saveIncomeRows($this, [['name' => 'Spare', 'amount' => 100, 'source' => 'spare_parts_cashier'],
        ['name' => 'Bank', 'amount' => 50, 'source' => 'bank']], ['service_total' => 200]);
    receiveIncomePayment($this, 350, 'Bank Transfer');
    expect(Account::systemAccount('main')->balance)->toBe(200.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(-200.0)
        ->and(Account::systemAccount('bank')->balance)->toBe(350.0);
});

test('deleting an earlier payment reallocates remaining income rows without leaving stale pool entries', function () {
    saveIncomeRows($this, [['name' => 'Opening', 'amount' => 100, 'source' => 'spare_parts'],
        ['name' => 'Bank', 'amount' => 100, 'source' => 'bank']], ['service_total' => 100]);
    $first = receiveIncomePayment($this, 150);
    receiveIncomePayment($this, 150);
    $this->delete(route('jobs.payments.destroy', [$this->job, $first]))->assertSessionHasNoErrors();
    expect(Account::systemAccount('main')->balance)->toBe(100.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(50.0)
        ->and(Account::systemAccount('bank')->balance)->toBe(0.0);
});

test('one cent partial receipts preserve each selected income source', function () {
    saveIncomeRows($this, [['name' => 'Cash cent', 'amount' => 0.01, 'source' => 'spare_parts_cashier'],
        ['name' => 'Bank cent', 'amount' => 0.01, 'source' => 'bank']], ['service_total' => 0.01]);
    foreach (range(1, 3) as $_) {
        receiveIncomePayment($this, 0.01);
    }
    expect(Account::systemAccount('main')->balance)->toBe(0.01)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(0.01)
        ->and(Account::systemAccount('bank')->balance)->toBe(0.01);
});

test('a forwarded cheque never creates a Bank receipt for a Bank directed income row', function () {
    saveIncomeRows($this, [['name' => 'Pickup', 'amount' => 100, 'source' => 'bank']]);
    $this->post(route('jobs.invoice', $this->job), ['payments' => []])->assertSessionHasNoErrors();
    $invoice = $this->job->fresh()->invoice;
    $supplier = Supplier::create(['name' => 'Income cheque supplier']);
    $cheque = Cheque::create(['cheque_type' => 'Received', 'cheque_number' => 'INCOME-FORWARDED', 'bank_name' => 'Test Bank',
        'amount' => 100, 'cheque_date' => today(), 'status' => 'Cleared', 'forwarded_supplier_id' => $supplier->id,
        'created_by' => auth()->id()]);
    $payment = $invoice->payments()->create(['number' => 'INCOME-CHEQUE', 'amount' => 100, 'method' => 'Cheque',
        'cheque_id' => $cheque->id, 'status' => 'Completed', 'paid_at' => now(), 'created_by' => auth()->id()]);
    app(AccountService::class)->receiveInvoicePayment($invoice, $payment, postBank: false);
    expect(Account::systemAccount('bank')->balance)->toBe(0.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(100.0)
        ->and(app(AccountService::class)->expectedAccountAllocation($invoice, $payment, postBank: false))
        ->toBe(['spare_parts' => 10000, 'washing' => 0, 'main' => 0]);
    $before = AccountTransaction::count();
    app(AccountService::class)->reallocateInvoiceReceipts($invoice);
    expect(AccountTransaction::count())->toBe($before);
});
