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
        Schema::create('student_fee_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id')->index();
            $table->unsignedBigInteger('academic_context_id')->index();
            $table->unsignedBigInteger('fee_type_id')->index();
            $table->unsignedBigInteger('discount_id')->nullable()->index();
            $table->dateTime('date');
            $table->text('note')->nullable();
            $table->decimal('debt_amount', 10, 2);
            $table->decimal('credit_amount', 10, 2);
            $table->unsignedBigInteger('added_by')->index();
            $table->datetime('created_at')->useCurrent();
            $table->datetime('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_fee_transactions');
    }
};
