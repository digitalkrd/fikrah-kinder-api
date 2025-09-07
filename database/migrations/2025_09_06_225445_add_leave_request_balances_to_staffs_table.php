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
            $table->after('total_working_days', function ($table) {
                $table->integer('leave_request_balance')->nullable();
                $table->integer('remaining_leave_request_balance')->nullable();
                $table->integer('remaining_leave_request_hours')->nullable();
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('staffs', function (Blueprint $table) {
            $table->dropColumn(['leave_request_balance', 'remaining_leave_request_balance',  'remaining_leave_request_hours']);
        });
    }
};
