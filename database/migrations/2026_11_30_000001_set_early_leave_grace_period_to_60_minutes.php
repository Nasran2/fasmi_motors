<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_settings', function (Blueprint $table) {
            $table->unsignedInteger('early_leave_grace_minutes')->default(60)->change();
        });

        DB::table('salary_settings')
            ->where('early_leave_grace_minutes', 15)
            ->update(['early_leave_grace_minutes' => 60]);
    }

    public function down(): void
    {
        Schema::table('salary_settings', function (Blueprint $table) {
            $table->unsignedInteger('early_leave_grace_minutes')->default(15)->change();
        });

        DB::table('salary_settings')
            ->where('early_leave_grace_minutes', 60)
            ->update(['early_leave_grace_minutes' => 15]);
    }
};
