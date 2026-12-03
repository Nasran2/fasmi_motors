<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('technician_advances', function (Blueprint $table) {
            $table->decimal('net_amount', 14, 2)->nullable();
            $table->decimal('due_recovered_amount', 14, 2)->default(0);
        });
        Schema::create('staff_due_settlements', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('technician_id')->constrained()->restrictOnDelete();
            $table->foreignId('technician_advance_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('mode');
            $table->date('payment_date');
            $table->decimal('amount', 14, 2);
            $table->foreignId('account_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('payment_method');
            $table->json('allocations');
            $table->text('note')->nullable();
            $table->string('status')->default('Active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['technician_id', 'status', 'payment_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_due_settlements');
        Schema::table('technician_advances', fn (Blueprint $table) => $table->dropColumn(['net_amount', 'due_recovered_amount']));
    }
};
