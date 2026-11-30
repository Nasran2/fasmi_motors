<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('technician_attendance', 'is_auto_checkin')) {
            Schema::table('technician_attendance', function (Blueprint $table) {
                $table->boolean('is_auto_checkin')->default(false)->after('in_time');
            });
        }

        if (! Schema::hasColumn('technician_salary_sheets', 'auto_checkin_days')) {
            Schema::table('technician_salary_sheets', function (Blueprint $table) {
                $table->unsignedInteger('auto_checkin_days')->default(0)->after('auto_checkout_days');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('technician_attendance', 'is_auto_checkin')) {
            Schema::table('technician_attendance', function (Blueprint $table) {
                $table->dropColumn('is_auto_checkin');
            });
        }

        if (Schema::hasColumn('technician_salary_sheets', 'auto_checkin_days')) {
            Schema::table('technician_salary_sheets', function (Blueprint $table) {
                $table->dropColumn('auto_checkin_days');
            });
        }
    }
};
