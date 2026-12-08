<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('type')->index();
            $table->nullableMorphs('transactionable');
            $table->foreignId('user_id')->constrained();
            $table->string('payment_method');
            $table->string('status')->default('completed');
            $table->decimal('amount', 12, 2);
            $table->text('notes')->nullable();
            $table->date('transaction_date')->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
