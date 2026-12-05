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
        Schema::create('rental_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('id_type');
            $table->date('rental_start_date');
            $table->date('rental_end_date');
            $table->date('actual_return_date')->nullable();
            $table->decimal('security_deposit_amount', 12, 2)->default(0);
            $table->decimal('security_deposit_refunded_amount', 12, 2)->nullable();
            $table->timestamp('security_deposit_refunded_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rental_details');
    }
};
