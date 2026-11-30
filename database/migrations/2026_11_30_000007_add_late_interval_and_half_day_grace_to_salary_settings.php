<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('salary_settings', 'late_half_day_grace_minutes')) {
                $table->unsignedInteger('late_half_day_grace_minutes')->default(60)->after('late_grace_minutes');
            }
            if (! Schema::hasColumn('salary_settings', 'late_interval_minutes')) {
                $table->unsignedInteger('late_interval_minutes')->default(15)->after('late_half_day_grace_minutes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('salary_settings', function (Blueprint $table) {
            $drop = array_values(array_filter([
                Schema::hasColumn('salary_settings', 'late_half_day_grace_minutes') ? 'late_half_day_grace_minutes' : null,
                Schema::hasColumn('salary_settings', 'late_interval_minutes') ? 'late_interval_minutes' : null,
            ]));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
