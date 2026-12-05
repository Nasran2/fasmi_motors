<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\AccountTransfer;
use App\Models\CashierSession;
use App\Models\Customer;
use App\Models\DailyClosing;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CashierService;
use App\Services\CollectionReportService;
use App\Services\OutgoingFundingService;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    Account::ensureSystemAccounts();
    Account::systemAccount('main')->update(['opening_balance' => 68578]);
    Account::systemAccount('spare_parts')->update(['opening_balance' => 100000]);
    Account::systemAccount('bank')->update(['opening_balance' => 50000]);
    $this->service = app(CashierService::class);
    $this->accounts = app(AccountService::class);
});

it('keeps the 3000 internal transfer in the drawer and adds 12950 to Main without changing its 124048 balance', function () {
    Account::systemAccount('main')->update(['opening_balance' => 122578]);
    Account::systemAccount('spare_parts')->update(['opening_balance' => 511479.21]);
    Account::systemAccount('bank')->update(['opening_balance' => 155414.01]);
    $session = $this->service->open(5150, 'Opening cash count', separateCash: true, allocations: [
        'main' => 122578, 'spare_parts' => 511479.21, 'bank' => 155414.01, 'washing' => 0,
    ]);
    $invoice = Invoice::create([
        'number' => 'INV-INTERNAL-3000', 'invoice_type' => 'Job Card Bill',
        'service_amount' => 12950, 'parts_amount' => 28570, 'subtotal' => 41520, 'total' => 41520,
        'paid_amount' => 41520, 'due_amount' => 0, 'status' => 'Paid',
        'created_by' => auth()->id(), 'public_token' => 'internal-3000',
    ]);
    foreach ([['Cash', 9950], ['Bank Transfer', 3000], ['Cash', 28570]] as $index => [$method, $amount]) {
        $payment = $invoice->payments()->create([
            'number' => 'INTERNAL-PAY-'.$index, 'amount' => $amount, 'method' => $method,
            'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id(),
        ]);
        $this->accounts->receiveInvoicePayment($invoice, $payment);
    }
    $this->accounts->recordTransaction('main', 'expense', 11480, 'Opening-funded expense', paymentMethod: 'Cash', fundingSource: 'main');
    $summary = $this->service->summary(today()->toDateString());
    expect($summary['cash_paid'])->toBe(0.0)
        ->and($summary['cash_other_in'])->toBe(0.0)
        ->and($summary['cash_received'])->toBe(38520.0)
        ->and($summary['cash_in_hand'])->toBe(43670.0)
        ->and((float) $summary['cashier_funds']['total'])->toBe(43670.0)
        ->and($summary['allocation_accounts']['main']['suggested_addition'])->toBe(12950.0)
        ->and($summary['allocation_accounts']['main']['base'])->toBe(111098.0)
        ->and($summary['allocation_accounts']['main']['bank_converted_drawer_cash'])->toBe(3000.0)
        ->and($summary['allocation_accounts']['spare_parts']['suggested_addition'])->toBe(30720.0);
    $this->get(route('cashier.index'))->assertOk()
        ->assertSeeText('+ Added today: Rs. 12,950.00')
        ->assertSeeText('Account balance after addition: Rs. 124,048.00');
    $this->get(route('cashier.card-details', ['date' => today()->toDateString(), 'card' => 'paid']))
        ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 0)
        ->assertDontSeeText('Bank transfer Main share');

    $this->accounts->recordTransaction('spare_parts', 'expense', 120, 'Actual drawer expense', paymentMethod: 'Cash', fundingSource: 'spare_parts_cashier');
    $summary = $this->service->summary(today()->toDateString());
    expect($summary['cash_paid'])->toBe(120.0)->and($summary['cash_in_hand'])->toBe(43550.0);
    $this->get(route('cashier.card-details', ['date' => today()->toDateString(), 'card' => 'paid']))
        ->assertOk()->assertSeeText('Actual drawer expense')->assertDontSeeText('Bank transfer Main share')
        ->assertViewHas('rows', fn ($rows) => $rows->total() === 1);
    $this->get(route('cashier.card-details', ['date' => today()->toDateString(), 'card' => 'balance']))
        ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->last()['running_balance'] === 43550);
    $this->service->close($session, [
        'owner_withdrawal' => 0, 'closing_balance' => 0,
        'account_additions' => ['main' => 12950, 'spare_parts' => 30600],
        'balances' => ['bank' => 158414.01], 'balance_version' => $this->service->fingerprint($summary),
    ]);
    expect((float) $session->fresh()->actual_balances['main'])->toBe(124048.0)
        ->and((float) DailyClosing::sole()->cash_difference)->toBe(0.0);
});

it('combines Main movements in Added today while preserving the ledger drawer count and next opening', function () {
    Account::systemAccount('main')->update(['opening_balance' => 36183]);
    $session = $this->service->open(5000, 'Opening count', separateCash: true, allocations: [
        'main' => 36183, 'spare_parts' => 100000, 'bank' => 50000, 'washing' => 0,
    ]);
    $invoice = Invoice::create([
        'number' => 'INV-MAIN-NET-ADDITION', 'invoice_type' => 'Job Card Bill',
        'service_amount' => 60550, 'parts_amount' => 39450, 'subtotal' => 100000, 'total' => 100000,
        'paid_amount' => 100000, 'due_amount' => 0, 'status' => 'Paid',
        'created_by' => auth()->id(), 'public_token' => 'main-net-addition',
    ]);
    foreach ([['Cash', 25600], ['Bank Transfer', 34950], ['Cash', 39450]] as $index => [$method, $amount]) {
        $payment = $invoice->payments()->create([
            'number' => 'NET-ADDITION-'.$index, 'amount' => $amount, 'method' => $method,
            'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id(),
        ]);
        $this->accounts->receiveInvoicePayment($invoice, $payment);
    }
    $this->accounts->recordTransaction('main', 'expense', 12070, 'Account-funded expense', paymentMethod: 'Cash', fundingSource: 'main');
    $this->accounts->recordTransaction('main', 'adjustment_increase', 3700, 'Verified carried funds correction', paymentMethod: 'Adjustment', category: 'cashier_account_balance_correction', fundingSource: 'main');
    $summary = $this->service->summary(today()->toDateString());
    $transactionIds = AccountTransaction::pluck('id')->all();

    expect($summary['allocation_accounts']['main']['other_movements'])->toBe(3700.0)
        ->and($summary['allocation_accounts']['main']['suggested_addition'])->toBe(60550.0)
        ->and($summary['accounts']['main']['closing'])->toBe(88363.0)
        ->and($summary['cashier_funds']['total'])->toBe(70050);
    $this->get(route('cashier.index'))->assertOk()
        ->assertSeeText('+ Added today: Rs. 64,250.00')
        ->assertSeeText('Account balance after addition: Rs. 88,363.00')
        ->assertSee('x-model="mainAdditionInput" value="64250.00"', false)
        ->assertSee('name="account_additions[main]" :value="additions.main" value="60550"', false)
        ->assertSeeText('Included transfers / adjustments: +Rs. 3,700.00')
        ->assertDontSeeText('Transfers / adjustments: Rs. 3,700.00')
        ->assertDontSeeText('+ Bank transfer to Main:');
    expect(AccountTransaction::pluck('id')->all())->toBe($transactionIds);

    $this->service->close($session, [
        'owner_withdrawal' => 0, 'closing_balance' => 5000,
        'account_additions' => ['main' => 60550, 'spare_parts' => 4500],
        'balances' => ['bank' => 84950], 'balance_version' => $this->service->fingerprint($summary),
    ]);
    expect(Account::systemAccount('main')->balance)->toBe(88363.0)
        ->and(AccountTransaction::pluck('id')->all())->toBe($transactionIds)
        ->and((float) DailyClosing::sole()->cash_difference)->toBe(0.0)
        ->and((float) $session->fresh()->drawer_closing_balance)->toBe(5000.0);
    $this->travel(1)->days();
    expect($this->service->suggestedOpening())->toBe(5000.0);
    $next = $this->service->open(5000, 'Next opening', separateCash: true, allocations: [
        'main' => 88363, 'spare_parts' => 104500, 'bank' => 84950, 'washing' => 0,
    ]);
    expect((float) $next->account_opening_balances['main'])->toBe(88363.0)
        ->and(AccountTransaction::pluck('id')->all())->toBe($transactionIds);
});

it('routes explicit receipt destinations and counts a physical Main to Spare Parts cash transfer once', function () {
    $session = $this->service->open(7775, 'Opening count', separateCash: true, allocations: [
        'main' => 79998, 'spare_parts' => 100000, 'bank' => 50000, 'washing' => 0,
    ]);
    $invoice = Invoice::create([
        'number' => 'INV-RECEIVING-ACCOUNTS', 'invoice_type' => 'Job Card Bill',
        'subtotal' => 100565, 'service_amount' => 100565, 'total' => 100565, 'due_amount' => 100565,
        'status' => 'Unpaid', 'created_by' => auth()->id(), 'public_token' => 'receiving-accounts',
    ]);
    $this->get(route('customers.dues'))->assertOk()->assertSeeText('Spare Parts Cash')->assertSeeText('Spare Parts Opening Balance');
    $this->post(route('customers.dues.payment', $invoice), ['payments' => [
        ['method' => 'Cash', 'amount' => 75220, 'receiving_account' => 'main'],
        ['method' => 'Cash', 'amount' => 3100, 'receiving_account' => 'spare_parts_cashier'],
        ['method' => 'Cash', 'amount' => 8245, 'receiving_account' => 'spare_parts'],
        ['method' => 'Bank Transfer', 'amount' => 14000, 'receiving_account' => 'bank'],
    ]])->assertSessionHasNoErrors();

    $this->post(route('accounts.transfers.store'), [
        'from_account' => 'main', 'to_account' => 'spare_parts_cashier',
        'amount' => 50000, 'transfer_date' => now()->format('Y-m-d\TH:i'), 'payment_method' => 'Cash',
    ])->assertSessionHasNoErrors();
    $summary = $this->service->summary(today()->toDateString());
    expect($summary['cash_received'])->toBe(3100.0)
        ->and($summary['cash_other_in'])->toBe(50000.0)
        ->and($summary['cash_in_hand'])->toBe(60875.0)
        ->and($summary['total_received'])->toBe(100565.0)
        ->and($summary['accounts']['main']['closing'])->toBe(105218.0)
        ->and($summary['accounts']['spare_parts']['closing'])->toBe(161345.0)
        ->and($summary['accounts']['bank']['closing'])->toBe(64000.0);

    $this->post(route('accounts.transfers.store'), [
        'funding' => [['source' => 'spare_parts_cashier', 'amount' => 34500]],
        'to_account' => 'spare_parts', 'amount' => 34500,
        'transfer_date' => now()->format('Y-m-d\TH:i'), 'payment_method' => 'Cash',
    ])->assertSessionHasNoErrors();
    $summary = $this->service->summary(today()->toDateString());
    expect($summary['cash_in_hand'])->toBe(26375.0)
        ->and($summary['allocation_accounts']['main']['suggested_addition'])->toBe(0.0);

    $this->service->close($session, [
        'owner_withdrawal' => 0, 'closing_balance' => 6675,
        'account_additions' => ['main' => 4200, 'spare_parts' => 15500],
        'balances' => ['bank' => 64000], 'balance_version' => $this->service->fingerprint($summary),
    ]);
    expect((float) $session->fresh()->drawer_closing_balance)->toBe(6675.0)
        ->and((float) DailyClosing::sole()->cash_difference)->toBe(0.0)
        ->and((float) $session->fresh()->actual_balances['main'])->toBe(109418.0);
});

it('keeps revised bank shares internal and preserves drawer cash', function () {
    $this->service->open(5000, 'Opening count', separateCash: true);
    $this->accounts->recordTransaction('spare_parts', 'income', 10000, 'Parts cash', paymentMethod: 'Cash');
    $invoice = Invoice::create([
        'number' => 'INV-REVISED-INTERNAL', 'invoice_type' => 'Job Card Bill',
        'service_amount' => 3000, 'parts_amount' => 7000, 'subtotal' => 10000, 'total' => 10000,
        'paid_amount' => 10000, 'due_amount' => 0, 'status' => 'Paid',
        'created_by' => auth()->id(), 'public_token' => 'revised-internal',
    ]);
    $payment = $invoice->payments()->create([
        'number' => 'PAY-REVISED-INTERNAL', 'amount' => 10000, 'method' => 'Bank Transfer',
        'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id(),
    ]);
    $this->accounts->receiveInvoicePayment($invoice, $payment);
    $invoice->update(['service_amount' => 2000, 'parts_amount' => 8000]);
    $this->accounts->reallocateInvoiceReceipts($invoice->fresh());
    $summary = $this->service->summary(today()->toDateString());
    expect($summary['cash_paid'])->toBe(0.0)
        ->and($summary['cash_other_in'])->toBe(0.0)
        ->and($summary['cash_in_hand'])->toBe(15000.0)
        ->and($summary['allocation_accounts']['main']['suggested_addition'])->toBe(2000.0)
        ->and($summary['allocation_accounts']['main']['bank_converted_drawer_cash'])->toBe(2000.0)
        ->and($summary['allocation_accounts']['spare_parts']['suggested_addition'])->toBe(13000.0);
});

it('keeps legacy opening-funded bank conversions outside drawer additions', function () {
    $this->service->open(5000, 'Opening count', separateCash: true);
    $invoice = Invoice::create([
        'number' => 'INV-LEGACY-CONVERSION', 'invoice_type' => 'Job Card Bill',
        'service_amount' => 3000, 'subtotal' => 3000, 'total' => 3000,
        'created_by' => auth()->id(), 'public_token' => 'legacy-conversion',
    ]);
    $payment = $invoice->payments()->create([
        'number' => 'PAY-LEGACY-CONVERSION', 'amount' => 3000, 'method' => 'Bank Transfer',
        'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id(),
    ]);
    $this->accounts->recordTransaction('main', 'income', 3000, 'Legacy converted Main share', $payment, 'Bank Transfer', convertedFromMethod: 'Bank Transfer');
    $this->accounts->recordTransaction('spare_parts', 'transfer_out', 3000, 'Legacy opening transfer', $payment, 'Bank Transfer', category: 'bank_to_main_cash', fundingSource: 'spare_parts', convertedFromMethod: 'Bank Transfer');
    $summary = $this->service->summary(today()->toDateString());
    expect($summary['cash_in_hand'])->toBe(5000.0)
        ->and($summary['cash_paid'])->toBe(0.0)
        ->and($summary['allocation_accounts']['main']['suggested_addition'])->toBe(0.0)
        ->and($summary['allocation_accounts']['main']['bank_converted_drawer_cash'])->toBe(0.0)
        ->and($summary['allocation_accounts']['main']['base'])->toBe(71578.0);
});

it('converts bank transfer main share to cashier cash without duplicating collections or bank transfers', function () {
    $this->service->open(5000, 'Start of day count', separateCash: true, allocations: ['main' => 68578, 'spare_parts' => 100000, 'bank' => 50000, 'washing' => 0]);

    $invoice = Invoice::create([
        'number' => 'INV-BANK-ONCE', 'invoice_type' => 'Job Card Bill',
        'subtotal' => 49750, 'service_amount' => 39750, 'parts_amount' => 10000, 'total' => 49750,
        'due_amount' => 0, 'paid_amount' => 49750, 'status' => 'Paid',
        'created_by' => auth()->id(), 'public_token' => 'inv-bank-once',
    ]);
    $cashPayment = $invoice->payments()->create(['number' => 'RCPT-CASH', 'amount' => 30750, 'method' => 'Cash', 'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id()]);
    $bankPayment = $invoice->payments()->create(['number' => 'RCPT-BANK', 'amount' => 9000, 'method' => 'Bank Transfer', 'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id()]);
    $partsPayment = $invoice->payments()->create(['number' => 'RCPT-PARTS', 'amount' => 10000, 'method' => 'Cash', 'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id()]);
    $this->accounts->receiveInvoicePayment($invoice, $cashPayment);
    $this->accounts->receiveInvoicePayment($invoice, $bankPayment);
    $this->accounts->receiveInvoicePayment($invoice, $partsPayment);

    $expense = Expense::create([
        'number' => 'EXP-MAIN-1', 'expense_date' => today(), 'category' => 'Workshop',
        'description' => 'Workshop expense', 'account_id' => Account::systemAccount('main')->id,
        'amount' => 4620, 'payment_method' => 'Cash', 'created_by' => auth()->id(),
    ]);
    app(OutgoingFundingService::class)->post([['source' => 'main', 'amount' => 4620]], 4620, 'Workshop expense', $expense, 'Cash', today()->toDateString(), 'Workshop');

    $summary = $this->service->summary(today()->toDateString());
    $main = $summary['allocation_accounts']['main'];
    $parts = $summary['allocation_accounts']['spare_parts'];

    expect($main['opening'])->toBe(68578.0)
        ->and($main['expenses'])->toBe(4620.0)
        ->and($main['suggested_addition'])->toBe(39750.0)
        ->and($main['bank_converted_cash'])->toBe(9000.0)
        ->and($main['non_cash_income'])->toBe(0.0)
        ->and($main['other_movements'])->toBe(0.0)
        ->and(round($main['base'] + $main['suggested_addition'], 2))->toBe(103708.0)
        ->and($parts['opening'])->toBe(100000.0)
        ->and($parts['opening_cash'])->toBe(5000.0)
        ->and($parts['suggested_addition'])->toBe(6000.0)
        ->and($parts['bank_conversion_deduction'])->toBe(0.0)
        ->and($parts['base'])->toBe(100000.0)
        ->and($summary['cash_received'])->toBe(40750.0)
        ->and($summary['bank_received'])->toBe(9000.0)
        ->and($summary['cash_accounts']['main']['other_in'])->toBe(9000.0)
        ->and($summary['cash_in_hand'])->toBe(45750.0)
        ->and(Account::systemAccount('main')->balance)->toBe(103708.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(101000.0)
        ->and(Account::systemAccount('bank')->balance)->toBe(59000.0);

    $collections = app(CollectionReportService::class)->rows(today()->toDateString(), today()->toDateString());
    expect($collections)->toHaveCount(3)
        ->and(round((float) $collections->sum('amount'), 2))->toBe(49750.0);

    $this->get(route('cashier.index'))->assertOk()
        ->assertSeeText('Opening balance: Rs. 68,578.00')
        ->assertSeeText('Opening balance: Rs. 100,000.00')
        ->assertSeeText('(Rs. 1,000.00 today’s cash + Rs. 5,000.00 opening cashier cash)')
        ->assertDontSeeText('Includes Rs. 5,000.00 opening cashier cash')
        ->assertSeeText('Rs. 4,620.00')
        ->assertSeeText('+ Added today: Rs. 39,750.00')
        ->assertSeeText('(Rs. 30,750.00 cash + Rs. 9,000.00 bank transfer from Spare Parts)')
        ->assertDontSeeText('Bank transfer to Main (opening):')
        ->assertSeeText('Account balance after addition: Rs. 103,708.00')
        ->assertDontSeeText('Cash moved to drawer for Main:')
        ->assertDontSeeText('Transfers / adjustments');
});

it('does not count prior-cycle cash or reversed entries or transfers as bank transfers', function () {
    $session = $this->service->open(5000, 'Morning open', separateCash: true, allocations: ['main' => 68578, 'spare_parts' => 100000, 'bank' => 50000, 'washing' => 0]);

    // Cycle 1: 9,000 cash receipt + 500 bank receipt + 200 expense, then close and reopen.
    $this->accounts->recordTransaction('main', 'income', 9000, 'Cycle 1 cash', paymentMethod: 'Cash');
    $this->accounts->recordTransaction('main', 'income', 500, 'Cycle 1 bank', paymentMethod: 'Bank Transfer');
    $this->accounts->recordTransaction('bank', 'income', 500, 'Cycle 1 bank', paymentMethod: 'Bank Transfer');
    $this->accounts->recordTransaction('main', 'expense', 200, 'Cycle 1 expense', paymentMethod: 'Cash', fundingSource: 'main');

    $summaryBeforeClose = $this->service->summary(today()->toDateString());
    $this->service->close($session, [
        'owner_withdrawal' => 0,
        'closing_balance' => 5000,
        'separate_cash_balance' => 1,
        'account_additions' => ['main' => 9000, 'spare_parts' => 0],
        'balances' => ['bank' => 50500],
        'balance_version' => $this->service->fingerprint($summaryBeforeClose),
    ]);

    // Reopen same day.
    $this->service->open(5000, 'Afternoon reopen', separateCash: true, allocations: ['main' => 77878, 'spare_parts' => 100000, 'bank' => 50500, 'washing' => 0]);

    // Cycle 2: 3,000 cash + reversed 1,000 cash + reversed 400 expense + 1,500 transfer from Spare Parts.
    $this->accounts->recordTransaction('main', 'income', 3000, 'Cycle 2 cash', paymentMethod: 'Cash');
    $revCash = $this->accounts->recordTransaction('main', 'income', 1000, 'Mistaken cash receipt', paymentMethod: 'Cash');
    $this->accounts->reverseTransaction($revCash, 'Duplicate receipt');
    $revExp = $this->accounts->recordTransaction('main', 'expense', 400, 'Mistaken expense', paymentMethod: 'Cash', fundingSource: 'main');
    $this->accounts->reverseTransaction($revExp, 'Wrong amount');

    $transfer = AccountTransfer::create([
        'transfer_no' => 'AT-TEST-1',
        'from_account_id' => Account::systemAccount('spare_parts')->id,
        'to_account_id' => Account::systemAccount('main')->id,
        'amount' => 1500, 'transfer_date' => now(), 'payment_method' => 'Cash', 'status' => 'Completed', 'created_by' => auth()->id(),
    ]);
    $this->accounts->recordTransaction('spare_parts', 'transfer_out', 1500, 'Transfer to Main', $transfer, 'Cash', category: 'transfer', fundingSource: 'spare_parts');
    $this->accounts->recordTransaction('main', 'transfer_in', 1500, 'Transfer from Spare Parts', $transfer, 'Cash', category: 'transfer');

    $summary = $this->service->summary(today()->toDateString());
    $main = $summary['allocation_accounts']['main'];

    expect($main['opening'])->toBe(77878.0)
        ->and($main['expenses'])->toBe(0.0)
        ->and($main['suggested_addition'])->toBe(3000.0)
        ->and($main['non_cash_income'])->toBe(0.0)
        ->and($main['other_movements'])->toBe(1500.0)
        ->and(round($main['base'] + $main['suggested_addition'], 2))->toBe(82378.0);

    $this->get(route('cashier.index'))->assertOk()
        ->assertSeeText('Opening balance: Rs. 77,878.00')
        ->assertDontSeeText('+ Transfers / adjustments: Rs. 1,500.00')
        ->assertSeeText('+ Added today: Rs. 4,500.00')
        ->assertSeeText('Account balance after addition: Rs. 82,378.00')
        ->assertDontSeeText('bank transfer');
});

it('does not double count cashier-funded spare parts payouts in card expenses', function () {
    $this->service->open(5000, 'Start of day count', separateCash: true, allocations: ['main' => 68578, 'spare_parts' => 100000, 'bank' => 50000, 'washing' => 0]);

    $this->accounts->recordTransaction('spare_parts', 'income', 20000, 'Parts cash sale', paymentMethod: 'Cash');
    $this->accounts->recordTransaction('spare_parts', 'expense', 2000, 'Cashier-funded expense', paymentMethod: 'Cash', fundingSource: 'spare_parts_cashier');
    $this->accounts->recordTransaction('spare_parts', 'expense', 5000, 'Opening-funded expense', paymentMethod: 'Cash', fundingSource: 'spare_parts');

    $summary = $this->service->summary(today()->toDateString());
    $parts = $summary['allocation_accounts']['spare_parts'];

    expect($parts['opening'])->toBe(100000.0)
        ->and($parts['opening_cash'])->toBe(5000.0)
        ->and($parts['expenses'])->toBe(5000.0)
        ->and($parts['suggested_addition'])->toBe(23000.0)
        ->and($parts['non_cash_income'])->toBe(0.0)
        ->and($parts['other_movements'])->toBe(0.0)
        ->and(round($parts['base'] + $parts['suggested_addition'], 2))->toBe(118000.0);
});

it('posts full mixed bank transfer to bank, converts main share from spare parts cashier, and minuses it from spare parts cashier cash', function () {
    $this->service->open(5000, 'Start of day count', separateCash: true, allocations: ['main' => 68578, 'spare_parts' => 100000, 'bank' => 50000, 'washing' => 0]);
    $customer = Customer::create(['name' => 'Walk-in Customer', 'phone' => '0770001111']);
    $invoice = Invoice::create([
        'number' => 'INV-20261110-0003', 'invoice_type' => 'Job Card Bill', 'customer_id' => $customer->id,
        'parts_amount' => 17460, 'service_amount' => 5500, 'subtotal' => 22960, 'total' => 22960,
        'due_amount' => 0, 'paid_amount' => 22960, 'status' => 'Paid',
        'created_by' => auth()->id(), 'public_token' => 'inv-mixed-bank-conversion',
    ]);
    $payment = $invoice->payments()->create([
        'number' => 'RCPT-MIX-BANK', 'amount' => 12960, 'method' => 'Bank Transfer',
        'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id(),
    ]);
    $partsCash = $invoice->payments()->create([
        'number' => 'RCPT-MIX-CASH', 'amount' => 10000, 'method' => 'Cash',
        'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id(),
    ]);
    $this->accounts->receiveInvoicePayment($invoice, $payment);
    $this->accounts->receiveInvoicePayment($invoice, $partsCash);

    $txs = AccountTransaction::where('reference_id', $payment->id)->orderBy('id')->get();
    expect($txs)->toHaveCount(3)
        ->and($txs->firstWhere('account_type', 'bank')->credit)->toBe('12960.00')
        ->and($txs->firstWhere('account_type', 'main')->payment_method)->toBe('Bank Transfer')
        ->and($txs->firstWhere('account_type', 'main')->funding_source)->toBeNull()
        ->and($txs->firstWhere('account_type', 'main')->converted_from_method)->toBe('Bank Transfer')
        ->and($txs->firstWhere('account_type', 'main')->credit)->toBe('5500.00')
        ->and($txs->firstWhere('account_type', 'spare_parts')->transaction_type)->toBe('transfer_out')
        ->and($txs->firstWhere('account_type', 'spare_parts')->category)->toBe('bank_to_main_cash')
        ->and($txs->firstWhere('account_type', 'spare_parts')->funding_source)->toBe('spare_parts_cashier')
        ->and($txs->firstWhere('account_type', 'spare_parts')->debit)->toBe('5500.00');

    expect(Account::systemAccount('bank')->balance)->toBe(62960.0)
        ->and(Account::systemAccount('main')->balance)->toBe(74078.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(104500.0);

    $summary = $this->service->summary(today()->toDateString());
    expect($summary['cash_received'])->toBe(10000.0)
        ->and($summary['bank_received'])->toBe(12960.0)
        ->and($summary['cash_accounts']['main']['other_in'])->toBe(5500.0)
        ->and($summary['cash_accounts']['spare_parts']['closing'])->toBe(104500.0)
        ->and($summary['cash_in_hand'])->toBe(15000.0)
        ->and($summary['allocation_accounts']['main']['suggested_addition'])->toBe(5500.0)
        ->and($summary['allocation_accounts']['main']['bank_converted_cash'])->toBe(5500.0)
        ->and($summary['allocation_accounts']['main']['other_movements'])->toBe(0.0)
        ->and($summary['allocation_accounts']['spare_parts']['opening'])->toBe(100000.0)
        ->and($summary['allocation_accounts']['spare_parts']['opening_cash'])->toBe(5000.0)
        ->and($summary['allocation_accounts']['spare_parts']['suggested_addition'])->toBe(9500.0)
        ->and($summary['allocation_accounts']['spare_parts']['bank_conversion_deduction'])->toBe(0.0)
        ->and($summary['allocation_accounts']['spare_parts']['base'])->toBe(100000.0);

    $collections = app(CollectionReportService::class)->rows(today()->toDateString(), today()->toDateString());
    expect($collections)->toHaveCount(2);

    $this->get(route('cashier.index'))->assertOk()
        ->assertSeeText('(Rs. 0.00 cash + Rs. 5,500.00 bank transfer from Spare Parts)')
        ->assertSeeText('Opening balance: Rs. 100,000.00')
        ->assertSeeText('(Rs. 4,500.00 today’s cash + Rs. 5,000.00 opening cashier cash)')
        ->assertDontSeeText('Bank transfer to Main (opening):')
        ->assertDontSeeText('Other cash in:')
        ->assertDontSeeText('Cash moved to drawer for Main:');
});

it('does not deduct spare parts for parts-only bank transfers and cleanly reverses mixed cash plus bank cancellations and close snapshots', function () {
    $session = $this->service->open(5000, 'Start of day count', separateCash: true, allocations: ['main' => 68578, 'spare_parts' => 100000, 'bank' => 50000, 'washing' => 0]);
    $customer = Customer::create(['name' => 'Split Customer', 'phone' => '0770002222']);

    $partsOnly = Invoice::create([
        'number' => 'INV-PARTS-BANK', 'invoice_type' => 'Parts Sale', 'customer_id' => $customer->id,
        'parts_amount' => 7460, 'service_amount' => 0, 'subtotal' => 7460, 'total' => 7460,
        'due_amount' => 0, 'paid_amount' => 7460, 'status' => 'Paid',
        'created_by' => auth()->id(), 'public_token' => 'inv-parts-only-bank',
    ]);
    $partsPayment = $partsOnly->payments()->create(['number' => 'RCPT-PARTS-BANK', 'amount' => 7460, 'method' => 'Bank Transfer', 'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id()]);
    $this->accounts->receiveInvoicePayment($partsOnly, $partsPayment);

    expect(Account::systemAccount('bank')->balance)->toBe(57460.0)
        ->and(Account::systemAccount('main')->balance)->toBe(68578.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(100000.0);

    $mixed = Invoice::create([
        'number' => 'INV-MIX-CANCEL', 'invoice_type' => 'Job Card Bill', 'customer_id' => $customer->id,
        'parts_amount' => 7460, 'service_amount' => 5500, 'subtotal' => 12960, 'total' => 12960,
        'due_amount' => 0, 'paid_amount' => 12960, 'status' => 'Paid',
        'created_by' => auth()->id(), 'public_token' => 'inv-mix-cancel',
    ]);
    $cash = $mixed->payments()->create(['number' => 'RCPT-MIX-CASH', 'amount' => 4000, 'method' => 'Cash', 'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id()]);
    $bank = $mixed->payments()->create(['number' => 'RCPT-MIX-BANK2', 'amount' => 8960, 'method' => 'Bank Transfer', 'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id()]);
    $this->accounts->receiveInvoicePayment($mixed, $cash);
    $this->accounts->receiveInvoicePayment($mixed, $bank);

    expect(Account::systemAccount('main')->balance)->toBe(74078.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(98500.0)
        ->and(Account::systemAccount('bank')->balance)->toBe(66420.0);

    $this->delete(route('sales.payments.cancel', $bank), ['reason' => 'Wrong bank transfer posted'])->assertSessionHasNoErrors();
    expect(Account::systemAccount('main')->balance)->toBe(72578.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(100000.0)
        ->and(Account::systemAccount('bank')->balance)->toBe(57460.0);

    $bank2 = $mixed->payments()->create(['number' => 'RCPT-MIX-BANK3', 'amount' => 8960, 'method' => 'Bank Transfer', 'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id()]);
    $this->accounts->receiveInvoicePayment($mixed->fresh(), $bank2);

    $summaryBeforeClose = $this->service->summary(today()->toDateString());
    expect($summaryBeforeClose['allocation_accounts']['main']['bank_converted_cash'])->toBe(1500.0)
        ->and($summaryBeforeClose['allocation_accounts']['main']['suggested_addition'])->toBe(5500.0)
        ->and($summaryBeforeClose['allocation_accounts']['spare_parts']['bank_conversion_deduction'])->toBe(0.0)
        ->and($summaryBeforeClose['cash_in_hand'])->toBe(9000.0);

    $this->service->close($session, [
        'owner_withdrawal' => 0,
        'closing_balance' => 3500,
        'separate_cash_balance' => 1,
        'account_additions' => ['main' => 5500, 'spare_parts' => 0],
        'balances' => ['bank' => 66420],
        'balance_version' => $this->service->fingerprint($summaryBeforeClose),
    ]);

    $this->service->open(5000, 'Reopen same day', separateCash: true, allocations: [
        'main' => 74078, 'spare_parts' => 98500, 'bank' => 66420, 'washing' => 0,
    ]);
    $cycle2 = $this->service->summary(today()->toDateString());
    expect($cycle2['allocation_accounts']['main']['opening'])->toBe(74078.0)
        ->and($cycle2['allocation_accounts']['main']['bank_converted_cash'])->toBe(0.0)
        ->and($cycle2['allocation_accounts']['spare_parts']['bank_conversion_deduction'])->toBe(0.0);
});

it('includes opening cashier cash in Spare Parts addition so closing balance starts at 0 and any reduction stays in cashier closing balance', function () {
    Account::systemAccount('main')->update(['opening_balance' => 94708]);
    Account::systemAccount('spare_parts')->update(['opening_balance' => 470154.21]);
    Account::systemAccount('bank')->update(['opening_balance' => 101697.58]);

    $session = $this->service->open(10225, 'Morning cash count', separateCash: true, allocations: [
        'main' => 94708, 'spare_parts' => 470154.21, 'bank' => 101697.58, 'washing' => 0,
    ]);

    $invoice = Invoice::create([
        'number' => 'INV-NOV11-001', 'invoice_type' => 'Job Card Bill',
        'service_amount' => 27400, 'parts_amount' => 46450, 'subtotal' => 73850, 'total' => 73850,
        'due_amount' => 0, 'paid_amount' => 73850, 'status' => 'Paid',
        'created_by' => auth()->id(), 'public_token' => 'inv-nov11-001',
    ]);
    $mainCash = $invoice->payments()->create(['number' => 'PAY-1', 'amount' => 18000, 'method' => 'Cash', 'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id()]);
    $bank = $invoice->payments()->create(['number' => 'PAY-2', 'amount' => 18750, 'method' => 'Bank Transfer', 'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id()]);
    $partsCash = $invoice->payments()->create(['number' => 'PAY-3', 'amount' => 37100, 'method' => 'Cash', 'paid_at' => now(), 'status' => 'Completed', 'created_by' => auth()->id()]);
    $this->accounts->receiveInvoicePayment($invoice, $mainCash);
    $this->accounts->receiveInvoicePayment($invoice, $bank);
    $this->accounts->receiveInvoicePayment($invoice, $partsCash);

    $expense = Expense::create([
        'number' => 'EXP-NOV11-1', 'expense_date' => today(), 'category' => 'Workshop',
        'description' => 'Workshop expense', 'account_id' => Account::systemAccount('main')->id,
        'amount' => 3680, 'payment_method' => 'Cash', 'created_by' => auth()->id(),
    ]);
    app(OutgoingFundingService::class)->post([['source' => 'main', 'amount' => 3680]], 3680, 'Workshop expense', $expense, 'Cash', today()->toDateString(), 'Workshop');

    $summary = $this->service->summary(today()->toDateString());
    expect($summary['cash_opening'])->toBe(10225.0)
        ->and($summary['cash_received'])->toBe(55100.0)
        ->and($summary['cash_other_in'])->toBe(0.0)
        ->and($summary['cash_paid'])->toBe(0.0)
        ->and($summary['cash_in_hand'])->toBe(65325.0)
        ->and($summary['accounts']['main']['closing'])->toBe(118428.0)
        ->and($summary['accounts']['spare_parts']['closing'])->toBe(497854.21)
        ->and($summary['accounts']['bank']['closing'])->toBe(120447.58)
        ->and($summary['allocation_accounts']['main']['suggested_addition'])->toBe(27400.0)
        ->and($summary['allocation_accounts']['main']['bank_converted_cash'])->toBe(9400.0)
        ->and($summary['allocation_accounts']['main']['base'])->toBe(91028.0)
        ->and($summary['allocation_accounts']['main']['other_movements'])->toBe(0.0)
        ->and($summary['allocation_accounts']['spare_parts']['opening'])->toBe(470154.21)
        ->and($summary['allocation_accounts']['spare_parts']['opening_cash'])->toBe(10225.0)
        ->and($summary['allocation_accounts']['spare_parts']['suggested_addition'])->toBe(37925.0)
        ->and($summary['allocation_accounts']['spare_parts']['bank_conversion_deduction'])->toBe(0.0)
        ->and($summary['allocation_accounts']['spare_parts']['other_movements'])->toBe(0.0);

    $this->get(route('cashier.index'))->assertOk()
        ->assertSeeText('Opening balance: Rs. 470,154.21')
        ->assertSeeText('(Rs. 27,700.00 today’s cash + Rs. 10,225.00 opening cashier cash)')
        ->assertSeeText('Account balance after addition: Rs. 508,079.21')
        ->assertDontSeeText('Includes Rs. 10,225.00 opening cashier cash');

    $this->service->close($session, [
        'owner_withdrawal' => 0,
        'closing_balance' => 0,
        'separate_cash_balance' => 1,
        'account_additions' => ['main' => 27400, 'spare_parts' => 37925],
        'balances' => ['bank' => 120447.58],
        'balance_version' => $this->service->fingerprint($summary),
    ]);

    expect($session->fresh()->status)->toBe('closed')
        ->and((float) $session->fresh()->drawer_closing_balance)->toBe(0.0)
        ->and((float) $session->fresh()->actual_balances['main'])->toBe(118428.0)
        ->and((float) $session->fresh()->actual_balances['spare_parts'])->toBe(508079.21);

    $historyService = app(\App\Services\CashierClosingHistoryService::class);
    $historyService->correct($session->fresh(), [
        'closing_version' => $historyService->version($session->fresh()),
        'reason' => 'Keep Rs. 3,805 in cashier by lowering Spare Parts addition',
        'closing_balance' => 3805,
        'account_additions' => ['main' => 27400, 'spare_parts' => 34120],
        'balances' => ['main' => 118428, 'spare_parts' => 504274.21, 'bank' => 120447.58, 'washing' => 0],
    ]);
    expect((float) $session->fresh()->drawer_closing_balance)->toBe(3805.0)
        ->and((float) $session->fresh()->actual_balances['spare_parts'])->toBe(504274.21);

    $this->travel(1)->days();
    expect($this->service->suggestedOpening())->toBe(3805.0);
});

it('migrates already-posted open session converted bank rows to spare parts cashier without altering closed historical sessions', function () {
    $yesterday = today()->subDay();
    $closed = CashierSession::create([
        'session_date' => $yesterday, 'status' => 'closed', 'opening_balance' => 5000, 'drawer_opening_balance' => 5000,
        'opened_at' => $yesterday->copy()->startOfDay(), 'closed_at' => $yesterday->copy()->endOfDay(), 'opened_by' => auth()->id(), 'closed_by' => auth()->id(),
    ]);
    $closed->events()->create(['action' => 'closed', 'cash_amount' => 5000, 'created_by' => auth()->id()]);

    $open = $this->service->open(10225, 'Today open', separateCash: true, allocations: [
        'main' => 94708, 'spare_parts' => 470154.21, 'bank' => 101697.58, 'washing' => 0,
    ]);

    $legacyClosedTx = $this->accounts->recordTransaction('spare_parts', 'transfer_out', 1000, 'Closed day converted row', null, 'Bank Transfer', 'Transferred Rs. 1,000.00 to Main Account', null, $yesterday->copy()->addHours(12), 'bank_to_main_cash', fundingSource: 'spare_parts');
    $openTx = $this->accounts->recordTransaction('spare_parts', 'transfer_out', 9400, 'Open day converted row', null, 'Bank Transfer', 'Transferred Rs. 9,400.00 to Main Account', null, now(), 'bank_to_main_cash', fundingSource: 'spare_parts');

    $migration = require database_path('migrations/2026_11_17_000004_deduct_bank_main_share_from_spare_parts_cashier.php');
    $migration->up();

    $summary = $this->service->summary(today()->toDateString());
    expect($openTx->fresh()->funding_source)->toBe('spare_parts_cashier');
});

it('shows Session Net before Adjustments as credits minus debits in the account balances table', function () {
    $this->service->open(5000, 'Start day', separateCash: true, allocations: [
        'main' => 11500, 'spare_parts' => 18650, 'bank' => 16800, 'washing' => 0,
    ]);

    $this->accounts->recordTransaction('main', 'income', 1200, 'Service cash', paymentMethod: 'Cash');
    $this->accounts->recordTransaction('main', 'expense', 300, 'Shop expense', paymentMethod: 'Cash', fundingSource: 'main');
    $this->accounts->recordTransaction('main', 'adjustment_increase', 100, 'Manual adjustment', paymentMethod: 'Adjustment');

    $this->get(route('cashier.index'))
        ->assertOk()
        ->assertSeeTextInOrder(['Credits', 'Debits', 'Session Net', 'Adjustments (+ / −)', 'Balance'])
        ->assertSeeText('+900.00');
});

it('exposes the full reconciled main account balance on expenses after closing the day cashier', function () {
    $today = today()->toDateString();
    Account::systemAccount('main')->update(['opening_balance' => 10623]);

    $session = $this->service->open(5000, 'Start day', separateCash: true, allocations: [
        'main' => 10623, 'spare_parts' => 0, 'bank' => 0, 'washing' => 0,
    ]);

    $this->accounts->recordTransaction('main', 'income', 18200, 'Service cash', paymentMethod: 'Cash');
    $this->accounts->recordTransaction('main', 'expense', 8360, 'Early expense', paymentMethod: 'Cash', fundingSource: 'main');

    // While cashier is open, Main shows full balance (2,263 opening + 18,200 today's cashier = 20,463).
    $openBalances = app(OutgoingFundingService::class)->balances($today);
    expect($openBalances['main'])->toBe(20463.0)
        ->and($openBalances['main_opening'])->toBe(2263.0)
        ->and($openBalances['main_cashier'])->toBe(18200.0);

    $summary = $this->service->summary($today);
    $this->service->close($session, [
        'owner_withdrawal' => 0,
        'closing_balance' => 5000,
        'separate_cash_balance' => 1,
        'account_additions' => ['main' => 18200, 'spare_parts' => 0],
        'balances' => ['bank' => 0],
        'balance_version' => $this->service->fingerprint($summary),
    ]);

    // Once closed, Cashier funds are unavailable separately and Expenses see the full 20,463.00 Main balance.
    $closedBalances = app(OutgoingFundingService::class)->balances($today);
    expect($closedBalances['main'])->toBe(20463.0)
        ->and($closedBalances['main_cashier'])->toBe(0.0);

    $this->getJson(route('funding.options', ['date' => $today]))
        ->assertOk()
        ->assertJsonFragment(['value' => 'main', 'balance' => 20463]);

    $expense = Expense::create([
        'number' => 'EXP-AFTER-CLOSE', 'expense_date' => today(), 'category' => 'Workshop',
        'description' => 'After-close payout', 'account_id' => Account::systemAccount('main')->id,
        'amount' => 15000, 'payment_method' => 'Cash', 'created_by' => auth()->id(),
    ]);
    app(OutgoingFundingService::class)->post([['source' => 'main', 'amount' => 15000]], 15000, 'After-close payout', $expense, 'Cash', $today, 'Workshop');

    expect(Account::systemAccount('main')->balance)->toBe(5463.0);
});

it('keeps separate carried cash and excludes negative legacy washing from main on the next day before opening cashier', function () {
    $yesterday = today()->subDay()->toDateString();
    Account::systemAccount('main')->update(['opening_balance' => 20463]);
    Account::systemAccount('spare_parts')->update(['opening_balance' => 1041626.35]);
    Account::systemAccount('bank')->update(['opening_balance' => 147735.51]);
    Account::systemAccount('washing')->update(['opening_balance' => -1000]);

    // Historical cash transactions that must NOT appear as Rs. 4M+ drawer opening on next morning.
    $this->accounts->recordTransaction('main', 'income', 500000, 'Historical service cash', paymentMethod: 'Cash', transactionDate: today()->subDays(5));
    $this->accounts->recordTransaction('main', 'expense', 500000, 'Historical offset', paymentMethod: 'Cash', transactionDate: today()->subDays(5), fundingSource: 'main');

    $session = CashierSession::create([
        'session_date' => $yesterday, 'status' => 'closed',
        'opening_balance' => 10623, 'drawer_opening_balance' => 10840, 'drawer_closing_balance' => 10840,
        'account_opening_balances' => ['main' => 20463, 'spare_parts' => 1041626.35, 'bank' => 147735.51, 'washing' => 0],
        'opened_at' => today()->subDay()->setTime(8, 0), 'closed_at' => today()->subDay()->setTime(17, 30),
        'opened_by' => auth()->id(), 'closed_by' => auth()->id(),
    ]);
    $session->events()->create([
        'action' => 'opened', 'cash_amount' => 10840,
        'details' => ['separate_cash_balance' => true, 'opening_context' => ['version' => 1, 'cash' => 10840, 'accounts' => ['main' => 20463, 'spare_parts' => 1041626.35, 'bank' => 147735.51, 'washing' => 0], 'snapshot' => ['cashier' => ['main' => 0, 'spare_parts' => 0]]]],
        'created_by' => auth()->id(),
    ]);
    $session->events()->create(['action' => 'closed', 'cash_amount' => 10840, 'created_by' => auth()->id()]);

    // Before today's cashier is opened ($session === null), /cashier still stays in separate-cash mode
    // showing Rs. 10,840.00 carried drawer cash and Rs. 20,463.00 Main balance (not Rs. 500k+ cash in hand).
    $todaySummary = $this->service->summary(today()->toDateString());
    expect($todaySummary['separate_cash_balance'])->toBeTrue()
        ->and($todaySummary['cash_opening'])->toBe(10840.0)
        ->and($todaySummary['cash_in_hand'])->toBe(10840.0)
        ->and($todaySummary['display_accounts']['main']['closing'])->toBe(20463.0);

    $this->get(route('cashier.index'))
        ->assertOk()
        ->assertSeeText('Account balances · separate from cashier cash')
        ->assertDontSeeText('Cash in hand by account')
        ->assertSeeText('Rs. 10,840.00')
        ->assertSeeText('20,463.00');

    // Open Cashier popup settles the negative -1,000 washing deficit into Main (20,463 - 1,000 = 19,463).
    $this->get(route('cashier.opening-popup'))
        ->assertOk()
        ->assertViewHas('suggestedOpening', 10840.0)
        ->assertViewHas('openingBalances', fn ($balances) => $balances['main'] === 19463.0 && $balances['washing'] === 0.0);

    // Confirming Open Cashier actually transfers Rs. 1,000 from Main -> Washing so both ledger and cashier match 19,463.00 / 0.00 permanently.
    $this->postJson(route('cashier.open'), [
        'opening_balance' => 10840,
        'opening_balances' => ['main' => 19463, 'spare_parts' => 1041626.35, 'bank' => 147735.51, 'washing' => 0],
        'separate_cash_balance' => 1,
        'balance_version' => $this->service->fingerprint($todaySummary),
    ])->assertOk();

    expect(Account::systemAccount('main')->balance)->toBe(19463.0)
        ->and(Account::systemAccount('washing')->balance)->toBe(0.0);

    // Closing later on the same day must NOT subtract -1,000 a second time.
    $openSummary = $this->service->summary(today()->toDateString());
    $this->service->close(CashierSession::active(), [
        'owner_withdrawal' => 0,
        'closing_balance' => 10840,
        'separate_cash_balance' => 1,
        'account_additions' => ['main' => 0, 'spare_parts' => 0],
        'balances' => ['bank' => 147735.51],
        'balance_version' => $this->service->fingerprint($openSummary),
    ]);

    expect(Account::systemAccount('main')->balance)->toBe(19463.0)
        ->and(Account::systemAccount('washing')->balance)->toBe(0.0)
        ->and(app(OutgoingFundingService::class)->balances(today()->toDateString())['main'])->toBe(19463.0);
});

it('shows combined main balance, spends opening balance before today cashier cash, and never spills to spare parts', function () {
    $today = today()->toDateString();
    Account::systemAccount('main')->update(['opening_balance' => 18000]);
    Account::systemAccount('spare_parts')->update(['opening_balance' => 100000]);

    $this->service->open(0, 'Start day', separateCash: true, allocations: [
        'main' => 18000, 'spare_parts' => 100000, 'bank' => 0, 'washing' => 0,
    ]);

    $this->accounts->recordTransaction('main', 'income', 5000, 'Today Main receipt', paymentMethod: 'Cash');

    $funding = app(OutgoingFundingService::class);
    $balances = $funding->balances($today);
    expect($balances['main'])->toBe(23000.0)
        ->and($balances['main_opening'])->toBe(18000.0)
        ->and($balances['main_cashier'])->toBe(5000.0);

    $this->getJson(route('funding.options', ['date' => $today]))
        ->assertOk()
        ->assertJsonFragment([
            'value' => 'main',
            'balance' => 23000,
            'opening_balance' => 18000,
            'cashier_balance' => 5000,
        ]);

    // Case 1: Rs. 5,000 fits inside Rs. 18,000 opening balance -> 0 cashier out.
    $smallExpense = Expense::create([
        'number' => 'EXP-MAIN-SMALL', 'expense_date' => today(), 'category' => 'Workshop',
        'description' => 'Small main payout', 'account_id' => Account::systemAccount('main')->id,
        'amount' => 5000, 'payment_method' => 'Cash', 'created_by' => auth()->id(),
    ]);
    $funding->post([['source' => 'main', 'amount' => 5000]], 5000, 'Small main payout', $smallExpense, 'Cash', $today, 'Workshop');

    $summaryAfterSmall = $this->service->summary($today);
    expect((float) $summaryAfterSmall['cash_paid'])->toBe(0.0)
        ->and($summaryAfterSmall['cash_in_hand'])->toBe(5000.0)
        ->and($funding->balances($today)['main_opening'])->toBe(13000.0)
        ->and($funding->balances($today)['main_cashier'])->toBe(5000.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(100000.0);

    // Case 2: Rs. 15,000 exceeds remaining Rs. 13,000 opening -> deducts 13,000 opening + 2,000 today cashier.
    $overflowExpense = Expense::create([
        'number' => 'EXP-MAIN-OVER', 'expense_date' => today(), 'category' => 'Staff Advance',
        'description' => 'Advance overflow payout', 'account_id' => Account::systemAccount('main')->id,
        'amount' => 15000, 'payment_method' => 'Cash', 'created_by' => auth()->id(),
    ]);
    $funding->post([['source' => 'main', 'amount' => 15000]], 15000, 'Advance overflow payout', $overflowExpense, 'Cash', $today, 'Staff Advance');

    $summaryAfterOverflow = $this->service->summary($today);
    expect((float) $summaryAfterOverflow['cash_paid'])->toBe(2000.0)
        ->and($summaryAfterOverflow['cash_in_hand'])->toBe(3000.0)
        ->and($summaryAfterOverflow['allocation_accounts']['main']['suggested_addition'])->toBe(3000.0)
        ->and($funding->balances($today)['main'])->toBe(3000.0)
        ->and($funding->balances($today)['main_opening'])->toBe(0.0)
        ->and($funding->balances($today)['main_cashier'])->toBe(3000.0)
        ->and(Account::systemAccount('spare_parts')->balance)->toBe(100000.0);

    $overLimit = Expense::create([
        'number' => 'EXP-MAIN-TOO-HIGH', 'expense_date' => today(), 'category' => 'Workshop',
        'description' => 'Too high', 'account_id' => Account::systemAccount('main')->id,
        'amount' => 3001, 'payment_method' => 'Cash', 'created_by' => auth()->id(),
    ]);
    expect(fn () => $funding->post([['source' => 'main', 'amount' => 3001]], 3001, 'Too high', $overLimit, 'Cash', $today, 'Workshop'))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(Account::systemAccount('spare_parts')->balance)->toBe(100000.0);
});
