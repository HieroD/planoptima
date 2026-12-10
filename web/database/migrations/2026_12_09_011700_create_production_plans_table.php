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
        Schema::create('production_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_line_id')->constrained('production_lines')->cascadeOnDelete();
            $table->foreignId('forecast_run_id')->nullable()->constrained('forecast_runs')->nullOnDelete();
            $table->foreignId('demand_dataset_id')->nullable()->constrained('demand_datasets')->nullOnDelete();
            $table->string('target_source')->default('forecast');
            $table->string('name')->nullable(); // scenario_name for Gambar 4.9
            $table->integer('target_yield');
            $table->integer('result_yield')->nullable();
            $table->integer('gap')->nullable();
            $table->decimal('toper', 5, 2)->nullable();
            $table->decimal('cost', 12, 2)->nullable();
            $table->json('xl')->nullable();
            $table->json('xm')->nullable();
            $table->integer('Lact')->nullable();
            $table->integer('Mact')->nullable();
            $table->decimal('S', 10, 2)->default(0);
            $table->decimal('I', 10, 2)->default(50);
            $table->integer('batch')->default(20);
            $table->decimal('alpha', 3, 2)->default(0.9);
            $table->text('manual_reason')->nullable();
            $table->string('status')->default('pending');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('production_plans');
    }
};
