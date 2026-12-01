<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\CashierSession;
use App\Services\WashingSettlementService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('accounts') || ! Schema::hasTable('cashier_sessions')) {
            return;
        }

        $washing = Account::where('code', Account::systemCode('washing'))->first();
        $main = Account::where('code', Account::systemCode('main'))->first();
        if (! $washing || ! $main) {
            return;
        }

        $latestSession = CashierSession::latest('session_date')->first();
        if (! $latestSession || $latestSession->status !== 'closed') {
            return;
        }

        $washingBalance = round(
            (float) $washing->opening_balance
            + (float) AccountTransaction::posted()->where('account_id', $washing->id)->sum('credit')
            - (float) AccountTransaction::posted()->where('account_id', $washing->id)->sum('debit'),
            2
        );

        if ($washingBalance < -0.001) {
            $at = $latestSession->closed_at ?? $latestSession->session_date->copy()->endOfDay();
            DB::transaction(function () use ($latestSession, $washingBalance, $at) {
                app(WashingSettlementService::class)->settle($latestSession, $washingBalance, 0.0, $at, 'closing');
            });
        }
    }

    public function down(): void
    {
        // Account settlements are audit-locked accounting entries.
    }
};
