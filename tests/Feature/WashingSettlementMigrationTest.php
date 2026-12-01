<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\AccountTransfer;
use App\Models\CashierSession;
use App\Models\User;
use App\Services\AccountService;

beforeEach(function () {
    Account::ensureSystemAccounts();
    User::factory()->create();
    $this->opener = User::factory()->create();
    $this->closer = User::factory()->create();
    Account::systemAccount('main')->update(['opening_balance' => 2000]);
    Account::systemAccount('washing')->update(['opening_balance' => -1000]);
    $this->migration = require database_path('migrations/2026_12_02_000001_settle_negative_washing_balance_on_closed_session.php');
});

test('closed washing deficit migrates without authentication and can be rerun safely', function (bool $hasCloser) {
    $closedAt = now()->subDay()->setTime(17, 27, 43);
    $cashier = CashierSession::create([
        'session_date' => $closedAt->toDateString(), 'status' => 'closed', 'opening_balance' => 1000,
        'opened_by' => $this->opener->id, 'closed_by' => $hasCloser ? $this->closer->id : null,
        'opened_at' => $closedAt->copy()->startOfDay(), 'closed_at' => $closedAt,
    ]);
    expect(auth()->id())->toBeNull();

    $this->migration->up();
    $this->migration->up();

    $creator = $hasCloser ? $this->closer->id : $this->opener->id;
    $transfer = AccountTransfer::sole();
    expect($transfer->created_by)->toBe($creator)
        ->and($transfer->reference_number)->toBe('Cashier #'.$cashier->id)
        ->and($transfer->payment_method)->toBe('Adjustment')
        ->and($transfer->transfer_date->equalTo($closedAt))->toBeTrue()
        ->and((float) $transfer->amount)->toBe(1000.0)
        ->and(Account::systemAccount('washing')->balance)->toBe(0.0)
        ->and(Account::systemAccount('main')->balance)->toBe(1000.0)
        ->and(AccountTransaction::count())->toBe(2)
        ->and($transfer->transactions()->count())->toBe(2)
        ->and($transfer->transactions()->pluck('created_by')->unique()->all())->toBe([$creator])
        ->and(auth()->id())->toBeNull();
})->with([true, false]);

test('washing migration leaves no partial settlement if a ledger entry fails', function () {
    CashierSession::create([
        'session_date' => today()->subDay(), 'status' => 'closed', 'opening_balance' => 1000,
        'opened_by' => $this->opener->id, 'closed_by' => $this->closer->id,
        'opened_at' => now()->subDay(), 'closed_at' => now()->subDay(),
    ]);
    $this->partialMock(AccountService::class, function ($mock) {
        $mock->shouldReceive('recordTransaction')->once()->ordered()->passthru();
        $mock->shouldReceive('recordTransaction')->once()->ordered()->andThrow(new RuntimeException('Ledger write failed'));
    });

    expect(fn () => $this->migration->up())->toThrow(RuntimeException::class, 'Ledger write failed');
    expect(AccountTransfer::count())->toBe(0)
        ->and(AccountTransaction::count())->toBe(0)
        ->and(Account::systemAccount('washing')->balance)->toBe(-1000.0)
        ->and(Account::systemAccount('main')->balance)->toBe(2000.0);
});
