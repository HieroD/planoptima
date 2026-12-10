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
        Schema::create('forecast_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('demand_dataset_id')->constrained('demand_datasets')->cascadeOnDelete();
            $table->foreignId('production_line_id')->constrained('production_lines')->cascadeOnDelete();
            $table->integer('horizon')->default(7);
            $table->json('arima_order')->nullable();
            $table->json('ensemble_weights')->nullable();
            $table->json('metrics')->nullable();
            $table->decimal('e_alpha', 10, 2)->nullable();
            $table->string('status')->default('completed');
            $table->text('error_message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('forecast_runs');
    }
};
