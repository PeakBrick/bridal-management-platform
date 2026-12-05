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
        Schema::create('measurement_template_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('measurement_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('measurement_field_id')->constrained()->cascadeOnDelete();
            $table->string('label')->nullable();
            $table->boolean('is_required')->default(false);
            $table->string('unit', 20)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->string('section')->nullable();
            $table->timestamps();

            $table->unique(['measurement_template_id', 'measurement_field_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('measurement_template_fields');
    }
};
