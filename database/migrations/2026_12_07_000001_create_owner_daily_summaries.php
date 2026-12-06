<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_summary_settings', function (Blueprint $table) {
            $table->id();
            $table->string('phone')->nullable();
            $table->boolean('enabled')->default(true);
            $table->string('pin_hash');
            $table->json('sections')->nullable();
            $table->timestamp('scheduler_checked_at')->nullable();
            $table->timestamps();
        });
        DB::table('owner_summary_settings')->insert([
            'id' => 1, 'phone' => '0762472822', 'pin_hash' => Hash::make('0000'), 'enabled' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::create('owner_daily_summaries', function (Blueprint $table) {
            $table->id();
            $table->date('summary_date')->index();
            $table->string('token', 64)->unique();
            $table->string('delivery_mode', 10)->default('automatic');
            $table->json('snapshot');
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sms_log_id')->nullable()->constrained('sms_logs')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_daily_summaries');
        Schema::dropIfExists('owner_summary_settings');
    }
};
