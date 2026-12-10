<?php

use App\Models\Account;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\OwnerDailySummary;
use App\Models\OwnerSummarySetting;
use App\Models\Payment;
use App\Models\User;
use App\Services\AccountService;
use App\Services\OwnerAccountSummaryService;
use App\Services\OwnerDailySummaryService;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-12-10 20:00:00');
    $this->actingAs(User::factory()->create())->withOpenCashier();
    Account::ensureSystemAccounts('workshop');
    $this->main = Account::systemAccount('main');
    $this->spare = Account::systemAccount('spare_parts');
    $this->main->update(['opening_balance' => 1000]);
    $this->spare->update(['opening_balance' => 2000]);
    $this->ledger = app(AccountService::class);
    $this->bill = function ($job = true) {
        $card = $job ? JobCard::withoutEvents(fn () => JobCard::create(['number' => 'JOB-'.Str::random(8), 'status' => 'Billed', 'created_by' => auth()->id()])) : null;

        return Invoice::withoutEvents(fn () => Invoice::create(['number' => 'BAL-'.Str::random(8), 'job_card_id' => $card?->id,
            'invoice_type' => $job ? 'Job Card Bill' : 'Parts Sale', 'bill_date' => '2026-12-09', 'status' => 'Unpaid',
            'subtotal' => 5000, 'total' => 5000, 'parts_amount' => 3000, 'labor_amount' => 2000,
            'due_amount' => 5000, 'public_token' => Str::random(64), 'created_by' => auth()->id()]));
    };
    $this->receipt = function ($bill, $parts, $main, $date = '2026-12-10') {
        $payment = Payment::withoutEvents(fn () => Payment::create(['number' => 'PAY-'.Str::random(8), 'invoice_id' => $bill->id,
            'amount' => $parts + $main, 'method' => 'Cash', 'status' => 'Completed', 'paid_at' => $date, 'created_by' => auth()->id()]));
        foreach (['spare_parts' => $parts, 'main' => $main] as $account => $amount) {
            if ($amount) {
                $this->ledger->recordTransaction($account, 'income', $amount, 'Sales receipt', $payment, 'Cash', transactionDate: $date, category: $account === 'main' ? 'service' : 'parts');
            }
        }

        return $payment;
    };
});

test('owner account totals combine job and POS receipts and reconcile both final balances through the selected date', function () {
    $this->ledger->recordTransaction('spare_parts', 'income', 500, 'Earlier receipt', paymentMethod: 'Cash', transactionDate: '2026-12-09');
    ($this->receipt)(($this->bill)(), 3000, 2000);
    ($this->receipt)(($this->bill)(false), 1000, 500);
    ($this->bill)(false)->update(['bill_date' => '2026-12-10', 'total' => 90000]); // An unpaid bill is not account income.
    $this->ledger->recordTransaction('spare_parts', 'income', 100, 'Other income', paymentMethod: 'Cash', transactionDate: '2026-12-10');
    $this->ledger->recordTransaction('main', 'income', 50, 'Other income', paymentMethod: 'Cash', transactionDate: '2026-12-10');
    $this->ledger->recordTransaction('spare_parts', 'expense', 400, 'Parts expense', paymentMethod: 'Cash', transactionDate: '2026-12-10');
    $this->ledger->recordTransaction('main', 'expense', 200, 'Workshop expense', paymentMethod: 'Cash', transactionDate: '2026-12-10');
    $this->ledger->recordTransaction('spare_parts', 'transfer_out', 100, 'Transfer to Main', paymentMethod: 'Cash', transactionDate: '2026-12-10');
    $this->ledger->recordTransaction('main', 'transfer_in', 100, 'Transfer from Parts', paymentMethod: 'Cash', transactionDate: '2026-12-10');
    $this->ledger->recordTransaction('spare_parts', 'income', 9999, 'Later receipt', paymentMethod: 'Cash', transactionDate: '2026-12-11');
    $summary = app(OwnerAccountSummaryService::class)->build('2026-12-10');
    expect($summary['spare_parts'])->toBe(['label' => 'Spare Parts Account', 'opening' => 2500.0, 'job_receipts' => 3000.0,
        'pos_receipts' => 1000.0, 'other_in' => 100.0, 'outgoings' => 500.0, 'sales_receipts' => 4000.0, 'closing' => 6100.0])
        ->and($summary['main'])->toBe(['label' => 'Main Account', 'opening' => 1000.0, 'job_receipts' => 2000.0,
            'pos_receipts' => 500.0, 'other_in' => 150.0, 'outgoings' => 200.0, 'sales_receipts' => 2500.0, 'closing' => 3450.0]);
});

test('reversed receipts cancel once and prior day receipts reversed today reconcile the opening balance', function () {
    $old = ($this->receipt)(($this->bill)(), 1200, 0, '2026-12-09');
    $today = ($this->receipt)(($this->bill)(false), 700, 0);
    foreach ([$old, $today] as $payment) {
        $transaction = $this->spare->transactions()->where('reference_id', $payment->id)->sole();
        $this->ledger->reverseTransaction($transaction, 'Customer receipt cancelled');
    }
    $summary = app(OwnerAccountSummaryService::class)->build('2026-12-10')['spare_parts'];
    expect($summary['opening'])->toBe(3200.0)->and($summary['job_receipts'])->toBe(-1200.0)
        ->and($summary['pos_receipts'])->toBe(0.0)->and($summary['closing'])->toBe(2000.0);
});

test('direct bank receipts do not inflate main or spare receipts and bank conversion outgoings remain visible', function () {
    $bill = ($this->bill)();
    $bank = Payment::withoutEvents(fn () => Payment::create(['number' => 'DIRECT-BANK', 'invoice_id' => $bill->id, 'amount' => 500,
        'method' => 'Bank Transfer', 'status' => 'Completed', 'receiving_account' => 'bank', 'paid_at' => now(), 'created_by' => auth()->id()]));
    $this->ledger->receiveInvoicePayment($bill, $bank, reallocate: false);
    $converted = Payment::withoutEvents(fn () => Payment::create(['number' => 'BANK-CONVERTED', 'invoice_id' => $bill->id, 'amount' => 4500,
        'method' => 'Bank Transfer', 'status' => 'Completed', 'paid_at' => now(), 'created_by' => auth()->id()]));
    $this->ledger->receiveInvoicePayment($bill, $converted, reallocate: false);
    $summary = app(OwnerAccountSummaryService::class)->build('2026-12-10');
    expect($summary['main']['job_receipts'])->toBe(1500.0)->and($summary['main']['closing'])->toBe(2500.0)
        ->and($summary['spare_parts']['job_receipts'])->toBe(0.0)->and($summary['spare_parts']['outgoings'])->toBe(1500.0)
        ->and($summary['spare_parts']['closing'])->toBe(500.0);
});

test('workshop report account balances stay in workshop while the selected shop is helmet', function () {
    ($this->receipt)(($this->bill)(), 1000, 500);
    Account::ensureSystemAccounts('helmet');
    Account::withoutGlobalScopes()->where('code', Account::systemCode('spare_parts', 'helmet'))->update(['opening_balance' => 999999]);
    $this->withSession(['shop_mode' => 'helmet']);
    $summary = app(OwnerDailySummaryService::class)->build('2026-12-10')['account_summary'];
    expect($summary['spare_parts']['closing'])->toBe(3000.0)->and($summary['main']['closing'])->toBe(1500.0);
});

test('saved owner balances are protected by PIN and remain fixed when account entries change', function () {
    ($this->receipt)(($this->bill)(), 1000, 500);
    $saved = app(OwnerDailySummaryService::class)->build('2026-12-10');
    $report = OwnerDailySummary::create(['summary_date' => '2026-12-10', 'token' => Str::random(64), 'snapshot' => $saved]);
    $stored = $report->fresh()->snapshot;
    $this->get(route('owner-summary.open', $report->token))->assertOk()->assertDontSeeText('Spare Parts & Main account balances');
    $this->postJson(route('owner-summary.unlock', $report->token), ['pin' => '0000'])->assertOk();
    $this->ledger->recordTransaction('spare_parts', 'expense', 100, 'Later change', paymentMethod: 'Cash', transactionDate: '2026-12-10');
    $this->get(route('owner-summary.open', $report->token))->assertOk()->assertSeeText('Spare Parts & Main account balances')
        ->assertSeeText('POS parts receipts')->assertSeeText('Job cards + POS total')->assertSeeText('3,000.00');
    expect($report->fresh()->snapshot)->toBe($stored)->and(app(OwnerDailySummaryService::class)->build('2026-12-10')['account_summary']['spare_parts']['closing'])->toBe(2900.0);
});

test('older saved reports render a regeneration notice and reports without receipts do not expose balances', function () {
    $saved = app(OwnerDailySummaryService::class)->build('2026-12-10');
    unset($saved['account_summary']);
    $report = OwnerDailySummary::create(['summary_date' => '2026-12-10', 'token' => Str::random(64), 'snapshot' => $saved]);
    $this->postJson(route('owner-summary.unlock', $report->token), ['pin' => '0000'])->assertOk();
    $this->get(route('owner-summary.open', $report->token))->assertOk()->assertSeeText('This saved report predates the account breakdown.');
    OwnerSummarySetting::instance()->update(['sections' => ['intakes', 'expenses']]);
    expect(app(OwnerDailySummaryService::class)->build('2026-12-10'))->not->toHaveKey('account_summary');
});
