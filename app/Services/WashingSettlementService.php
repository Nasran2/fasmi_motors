<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\CashierSession;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

class WashingSettlementService
{
    /** Called inside the locked cashier transaction. Bank funds stay in Bank. */
    public function settle(CashierSession $session, float $balance, float $cash, CarbonInterface $at, string $action): void
    {
        if (abs($balance) <= 0.001) {
            return;
        }

        // Migrations have no authenticated user; retain the cashier's audit identity or fall back to an existing user.
        $createdBy = auth()->id() ?? $session->closed_by ?? $session->opened_by ?? \App\Models\User::query()->value('id');

        if ($balance < -0.001) {
            $deficit = round(abs($balance), 2);
            $settleCash = min($deficit, max(0, round(-$cash, 2)));
            $settleAdjustment = round($deficit - $settleCash, 2);
            foreach (['Cash' => $settleCash, 'Adjustment' => $settleAdjustment] as $method => $amount) {
                if ($amount <= 0.001) {
                    continue;
                }
                $description = 'Washing deficit ('.($method === 'Cash' ? 'cash' : 'non-cash').') settled from Main at cashier '.$action;
                $transfer = AccountTransfer::create([
                    'transfer_no' => 'AT-CASHIER-'.$session->id.'-'.Str::upper(Str::random(6)),
                    'from_account_id' => Account::systemAccount('main')->id, 'to_account_id' => Account::systemAccount('washing')->id,
                    'amount' => $amount, 'transfer_date' => $at, 'payment_method' => $method, 'status' => 'Completed',
                    'reference_number' => 'Cashier #'.$session->id, 'note' => $description, 'created_by' => $createdBy,
                ]);
                foreach (['main' => 'transfer_out', 'washing' => 'transfer_in'] as $type => $transactionType) {
                    app(AccountService::class)->recordTransaction($type, $transactionType, $amount, $description,
                        $transfer, $method, transactionDate: $at, category: 'cashier_washing_sweep', createdBy: $createdBy);
                }
            }

            return;
        }

        $settleCash = min(round($balance, 2), max(0, round($cash, 2)));
        $settleAdjustment = round($balance - $settleCash, 2);

        foreach (['Cash' => $settleCash, 'Adjustment' => $settleAdjustment] as $method => $amount) {
            if ($amount <= 0.001) {
                continue;
            }
            $description = 'Washing '.($method === 'Cash' ? 'cash' : 'non-cash balance').' settlement at cashier '.$action;
            $transfer = AccountTransfer::create([
                'transfer_no' => 'AT-CASHIER-'.$session->id.'-'.Str::upper(Str::random(6)),
                'from_account_id' => Account::systemAccount('washing')->id, 'to_account_id' => Account::systemAccount('main')->id,
                'amount' => $amount, 'transfer_date' => $at, 'payment_method' => $method, 'status' => 'Completed',
                'reference_number' => 'Cashier #'.$session->id, 'note' => $description, 'created_by' => $createdBy,
            ]);
            foreach (['washing' => 'transfer_out', 'main' => 'transfer_in'] as $type => $transactionType) {
                app(AccountService::class)->recordTransaction($type, $transactionType, $amount, $description,
                    $transfer, $method, transactionDate: $at, category: 'cashier_washing_sweep', createdBy: $createdBy);
            }
        }
    }
}
