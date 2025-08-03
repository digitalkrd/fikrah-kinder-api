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
            if (!Schema::hasColumn('student_activities', 'subject_id') && !Schema::hasColumn('student_activities', 'school_class_id')) {
                $table->after('activity_id', function ($table) {
                    $table->unsignedBigInteger('subject_id')->nullable()->index();
                    $table->unsignedBigInteger('school_class_id')->nullable()->index();
                });
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_activities', function (Blueprint $table) {
            if (Schema::hasColumn('student_activities', 'subject_id')) {
                $table->dropColumn('subject_id');
            }

            if (Schema::hasColumn('student_activities', 'school_class_id')) {
                $table->dropColumn('school_class_id');
            }
        });
    }
};