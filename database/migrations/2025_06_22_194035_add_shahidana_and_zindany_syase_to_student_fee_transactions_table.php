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
        Schema::table('student_fee_transactions', function (Blueprint $table) {
            $table->after('government_discount_percentage', function ($table) {
                $table->integer('zindany_syase_discount_percentage')->nullable();
                $table->integer('shahidana_discount_percentage')->nullable();
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_fee_transactions', function (Blueprint $table) {
            $table->dropColumn([
                'zindany_syase_discount_percentage',
                'shahidana_discount_percentage'
            ]);
        });
    }
};
