<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class FillSchoolAndDepartmentIdSeeder extends Seeder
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

    public function run(): void
    {
        foreach ($this->schoolIdTables as $table) {
            DB::table($table)->update(['school_id' => 1]);
        }

        foreach ($this->schoolAndDepartmentIdTables as $table) {

            $records = DB::table($table)->get(['id']);

            foreach ($records as $record) {

                DB::table($table)
                    ->where('id', $record->id)
                    ->update([
                        'school_id' => 1,
                        'department_id' => rand(1, 6),
                    ]);
            }
        }
    }
}
