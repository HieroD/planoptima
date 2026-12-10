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
        Schema::create('factory_processes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('factory_configuration_id')->constrained('factory_configurations')->cascadeOnDelete();
            $table->string('process_code');
            $table->string('name');
            $table->string('operation_type')->nullable();
            $table->integer('XLmin')->default(1);
            $table->integer('XLmax')->default(3);
            $table->integer('XMmin')->default(0);
            $table->integer('XMmax')->default(0);
            $table->decimal('CMdaily', 10, 2)->default(0);
            $table->decimal('rho', 10, 2)->nullable();
            $table->decimal('conversion_in', 10, 4)->nullable();
            $table->decimal('conversion_out', 10, 4)->nullable();
            $table->decimal('conversion_ratio', 10, 6)->nullable();
            $table->integer('k_workers_per_machine')->nullable();
            $table->integer('k_machines_per_worker')->nullable();
            $table->decimal('tset', 5, 2)->nullable();
            $table->string('transfer_type')->nullable();
            $table->decimal('transfer_time_unit', 5, 2)->nullable();
            $table->decimal('transfer_time_batch', 5, 2)->nullable();
            $table->timestamps();

            $table->unique(['factory_configuration_id', 'process_code']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('factory_processes');
    }
};
