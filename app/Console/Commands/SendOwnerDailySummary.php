<?php

namespace App\Console\Commands;

use App\Models\OwnerSummarySetting;
use App\Services\OwnerDailySummaryService;
use Illuminate\Console\Command;

class SendOwnerDailySummary extends Command
{
    protected $signature = 'owner-summary:send {--date= : Summary date (YYYY-MM-DD)} {--scheduled : Only send after 8 PM Sri Lanka time}';

    protected $description = 'Send the PIN-protected daily summary to the owner, once per date';

    public function handle(OwnerDailySummaryService $service): int
    {
        $now = now('Asia/Colombo');
        if ($this->option('scheduled')) {
            OwnerSummarySetting::instance()->update(['scheduler_checked_at' => now()]);
            if ($now->format('H:i') < '20:00') {
                $this->info('Owner summary is due at 8:00 PM Sri Lanka time.');

                return self::SUCCESS;
            }
        }
        $date = $this->option('date') ?: $now->toDateString();
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (! $parsed || $parsed->format('Y-m-d') !== $date || $date > $now->toDateString()) {
            $this->error('Choose a valid date on or before today (YYYY-MM-DD).');

            return self::FAILURE;
        }
        $result = $service->send($date);
        if ($result['success']) {
            $this->info($result['status'] === 'duplicate' ? 'Already sent for '.$date.'. No duplicate SMS sent.' : 'Owner summary sent for '.$date.'.');

            return self::SUCCESS;
        }
        if ($result['status'] === 'disabled') {
            $this->warn($result['error']);

            return self::SUCCESS;
        }
        $this->error($result['error']);

        return self::FAILURE;
    }
}
