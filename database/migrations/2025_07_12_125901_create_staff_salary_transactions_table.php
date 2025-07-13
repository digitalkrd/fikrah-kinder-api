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
        Schema::create('staff_salary_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id')->index();
            $table->integer('month')->index();
            $table->integer('year')->index();
            $table->date('date')->index();
            $table->decimal('basic_salary', 10, 2)->nullable();
            $table->decimal('extra_salary', 10, 2)->nullable();
            $table->decimal('per_subject_price', 10, 2)->nullable();
            $table->decimal('per_section_price', 10, 2)->nullable();
            $table->decimal('social_security_percentage')->nullable();
            $table->string('contract_salary_type')->nullable();
            $table->string('employment_type')->nullable();
            $table->decimal('monthly_working_hour')->nullable();
            $table->integer('total_subjects')->nullable();
            $table->integer('total_sections')->nullable();
            $table->decimal('added_amount', 10, 2)->nullable();
            $table->decimal('subtracted_amount', 10, 2)->nullable();
            $table->decimal('total_salary', 10, 2)->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('added_by')->index();
            $table->softDeletes();
            $table->datetime('created_at')->useCurrent();
            $table->datetime('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('staff_salary_transactions');
    }
};
