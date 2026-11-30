<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('salary_cycle_settings')
            ->where('salary_cycle_mode', 'normal_calendar')
            ->where('custom_cutoff_enabled', false)
            ->update(['salary_cycle_mode' => 'month_end']);
    }

    public function down(): void
    {
        // Intentional no-op: keep restored month_end salary cycle mode.
    }
};
