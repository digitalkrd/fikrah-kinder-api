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
        $tables = [
            'academic_years',
            'action_logs',
            'assessment_details',
            'attendances',
            'class_sections',
            'departments',
            'discounts',
            'expenses',
            'expense_types',
            'fee_types',
            'guardians',
            'homeworks',
            'languages',
            'notifications',
            'profit_fee_transactions',
            'religions',
            'roles',
            'schools',
            'school_classes',
            'school_types',
            'sections',
            'semesters',
            'settings',
            'shifts',
            'staffs',
            'staff_attendances',
            'staff_class_subjects',
            'statuses',
            'students',
            'student_activities',
            'student_assessments',
            'student_class_subjects',
            'student_fee_transactions',
            'subjects',
            'timetables',
            'users',
        ];

        foreach ($tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
         $tables = [
            'academic_years',
            'action_logs',
            'activities',
            'assessment_details',
            'attendances',
            'class_sections',
            'departments',
            'discounts',
            'expenses',
            'expense_types',
            'fee_types',
            'guardians',
            'homeworks',
            'languages',
            'notifications',
            'profit_fee_transactions',
            'religions',
            'roles',
            'schools',
            'school_classes',
            'school_types',
            'sections',
            'semesters',
            'settings',
            'shifts',
            'staffs',
            'staff_attendances',
            'staff_class_subjects',
            'statuses',
            'students',
            'student_activities',
            'student_assessments',
            'student_class_subjects',
            'student_fee_transactions',
            'subjects',
            'timetables',
            'users',
        ];

        foreach ($tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};
