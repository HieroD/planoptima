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
        Schema::create('factory_configurations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_line_id')->constrained('production_lines')->cascadeOnDelete();
            $table->integer('version');
            $table->integer('Rmin')->default(500);
            $table->integer('Rmax')->default(5000);
            $table->decimal('Tmax', 5, 2)->default(12);
            $table->decimal('CLdaily', 10, 2)->default(300);
            $table->integer('train_n_samples')->default(1000);
            $table->json('train_splits')->nullable();
            $table->boolean('is_active')->default(false);
            $table->string('change_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['production_line_id', 'version']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('factory_configurations');
    }
};
