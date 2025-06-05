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
        Schema::disableForeignKeyConstraints();

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->json('full_name');
            $table->string('record_page_number');
            $table->string('student_code');
            $table->unsignedBigInteger('school_id')->index();
            $table->unsignedBigInteger('department_id')->index();
            $table->unsignedBigInteger('current_school_class_id')->index();
            $table->unsignedBigInteger('current_section_id')->index();
            $table->unsignedBigInteger('shift_id')->index();
            $table->date('birth_date');
            $table->unsignedBigInteger('religion_id')->index();
            $table->string('gender');
            $table->string('blood_group');
            $table->date('admission_date');
            $table->unsignedBigInteger('guardian_id')->nullable()->index();
            $table->string('birth_place');
            $table->string('nationality');
            $table->string('address');
            $table->smallInteger('status_id')->index();
            $table->string('national_card_number')->nullable();
            $table->decimal('average_mark')->nullable();
            $table->string('parwarda_student_code')->nullable();
            $table->string('mother_full_name')->nullable();
            $table->string('uniform_size')->nullable();
            $table->unsignedBigInteger('added_by')->index();
            $table->datetime('created_at')->useCurrent();
            $table->datetime('updated_at')->useCurrent()->useCurrentOnUpdate();
        });

        Schema::enableForeignKeyConstraints();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
