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
        Schema::table('student_activities', function (Blueprint $table) {
            $table->after('activity_id', function ($table) {
                $table->unsignedBigInteger('subject_id')->nullable()->index();
                $table->unsignedBigInteger('school_class_id')->nullable()->index();
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_activities', function (Blueprint $table) {
            $table->dropColumn(['subject_id', 'school_class_id']);
        });
    }
};
