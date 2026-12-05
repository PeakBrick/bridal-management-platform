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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_category_id')->constrained();
            $table->string('name');
            $table->decimal('cleaning_amount', 12, 2)->default(0);
            $table->decimal('suggested_rent_amount', 12, 2)->nullable();
            $table->string('status')->default('active')->index();
            $table->string('current_location')->default('in_store')->index();
            $table->unsignedInteger('rent_count')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
