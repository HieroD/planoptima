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
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('production_manager')->after('password');
            $table->boolean('is_active')->default(true)->after('role');
            $table->string('facility_name')->nullable()->after('is_active');
            $table->string('industry_type')->nullable()->after('facility_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'is_active', 'facility_name', 'industry_type']);
        });
    }
};
