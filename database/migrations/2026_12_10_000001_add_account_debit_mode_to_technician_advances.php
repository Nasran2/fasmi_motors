<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('technician_advances', function (Blueprint $table) {
            // NULL preserves the actual net-payment treatment of existing advances.
            $table->string('account_debit_mode', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('technician_advances', function (Blueprint $table) {
            $table->dropColumn('account_debit_mode');
        });
    }
};
