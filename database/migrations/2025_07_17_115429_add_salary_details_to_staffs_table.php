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
        Schema::table('staffs', function (Blueprint $table) {
            $table->decimal('per_hour_price', 10, 2)->nullable();
            $table->decimal('per_day_price', 10, 2)->nullable();
            $table->decimal('contract_salary', 10, 2)->nullable();
            $table->integer('total_working_days')->nullable();
             $table->decimal('total_salary', 10, 2)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('staffs', function (Blueprint $table) {
            $table->dropColumn([
                'per_hour_price',
                'per_day_price',
                'contract_salary',
                'total_working_days',
                'total_salary',
            ]);
        });
    }
};
