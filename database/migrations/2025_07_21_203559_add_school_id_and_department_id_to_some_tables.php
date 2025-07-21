<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected array $schoolIdTables = [
        'academic_years',
        'expected_payment_percentages',
        'expense_types',
        'fee_types',
        'roles',
        'semesters',
        'settings',
        'shifts',
    ];

    protected array $schoolAndDepartmentIdTables = [
        'school_classes',
        'sections',
        'subjects',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->schoolIdTables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->unsignedBigInteger('school_id')->nullable()->index();
            });
        }

        foreach ($this->schoolAndDepartmentIdTables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->unsignedBigInteger('school_id')->nullable()->index();
                $table->unsignedBigInteger('department_id')->nullable()->index();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->schoolIdTables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('school_id');
            });
        }

        foreach ($this->schoolAndDepartmentIdTables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn(['school_id', 'department_id']);
            });
        }
    }
};
