<?php

namespace App\Console\Commands;

use App\Models\TechnicianAdvance;
use App\Services\StaffAdvanceAccountService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CorrectStartDateAdvanceAccountDebits extends Command
{
    protected $signature = 'staff-advances:correct-dec10-accounts {--shop=workshop} {--advance= : Limit to this advance number} {--apply : Reverse and repost the account deduction}';

    protected $description = 'Preview or correct unreviewed 10 December 2026 advances to full account deduction; earlier dates are excluded';

    public function handle(StaffAdvanceAccountService $accounts): int
    {
        $shop = $this->option('shop');
        if (! in_array($shop, ['workshop', 'helmet'], true)) {
            $this->error('Unknown shop.');

            return self::FAILURE;
        }
        if (! request()->hasSession()) {
            request()->setLaravelSession(app('session')->driver());
        }
        $previousShop = session('shop_mode', 'workshop');
        session(['shop_mode' => $shop]);
        try {
            return $this->correct($accounts, $shop);
        } finally {
            session(['shop_mode' => $previousShop]);
        }
    }

    private function correct(StaffAdvanceAccountService $accounts, string $shop): int
    {
        $advances = TechnicianAdvance::whereDate('payment_date', TechnicianAdvance::ACCOUNT_DEBIT_RULE_START)
            ->whereHas('account', fn ($query) => $query->where('shop_type', $shop))
            ->whereNull('account_debit_mode')->where('status', 'Pending Deduction')->whereNull('salary_sheet_id')
            ->where('due_recovered_amount', '>', 0)
            ->when($this->option('advance'), fn ($query, $number) => $query->where('number', $number))->orderBy('id')->get();
        $this->table(['Advance', 'Payment date', 'Current account debit', 'Full account debit', 'Payment given'],
            $advances->map(fn ($advance) => [$advance->number, $advance->payment_date->toDateString(),
                number_format($advance->account_debit_amount, 2), number_format((float) $advance->amount, 2), number_format((float) $advance->net_amount, 2)])->all());
        if (! $this->option('apply')) {
            $this->info('Preview only. Use --apply to correct these records. Dates before 10 December 2026 are never changed.');

            return self::SUCCESS;
        }
        $failed = false;
        foreach ($advances as $advance) {
            try {
                if ($accounts->correctStartDate($advance)) {
                    $this->info($advance->number.': account deduction corrected; salary advance and due recoveries preserved.');
                }
            } catch (ValidationException $exception) {
                $failed = true;
                $this->error($advance->number.': '.collect($exception->errors())->flatten()->implode(' '));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
