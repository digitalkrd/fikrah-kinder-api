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
            $table->after('blood_group', function ($table) {
                $table->decimal('basic_salary', 10, 2)->nullable();
                $table->decimal('extra_salary', 10, 2)->nullable();
                $table->decimal('per_subject_price', 10, 2)->nullable();
                $table->decimal('per_section_price', 10, 2)->nullable();
                $table->boolean('has_social_security')->default(false);
                $table->string('contract_salary_type')->nullable();
                $table->decimal('monthly_working_hour')->nullable();
                $table->integer('total_subjects')->nullable();
                $table->integer('total_sections')->nullable();
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('staffs', function (Blueprint $table) {
            $table->dropColumn([
                'basic_salary',
                'extra_salary',
                'per_subject_price',
                'per_section_price',
                'has_social_security',
                'contract_salary_type',
                'monthly_working_hour',
                'total_subjects',
                'total_sections',
            ]);
        });
    }
};
