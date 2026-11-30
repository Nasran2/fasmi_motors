<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_cycle_settings', function (Blueprint $table) {
            $table->enum('salary_cycle_mode', ['month_end', 'normal_calendar', 'custom_cutoff'])->default('month_end')->change();
        });

        DB::table('salary_cycle_settings')->update([
            'salary_cycle_mode' => 'month_end', 'custom_cutoff_enabled' => false, 'carry_missing_days' => true,
        ]);
        // Apply the company-wide rule to existing staff as well as new profiles.
        // Saved paysheets and payment records retain their historical periods.
        DB::table('technicians')->update(['salary_period_mode' => 'system_default', 'salary_start_day' => null]);
    }

    public function down(): void
    {
        DB::table('salary_cycle_settings')->where('salary_cycle_mode', 'month_end')->update(['salary_cycle_mode' => 'normal_calendar']);
        DB::table('technicians')->where('salary_period_mode', 'month_end')->update(['salary_period_mode' => 'system_default']);

        Schema::table('salary_cycle_settings', function (Blueprint $table) {
            $table->enum('salary_cycle_mode', ['normal_calendar', 'custom_cutoff'])->default('normal_calendar')->change();
        });
    }
};
