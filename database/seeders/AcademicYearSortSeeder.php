<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class AcademicYearSortSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $semesters = AcademicYear::orderBy('id')->get();

        foreach ($semesters as $index => $semester) {
            $semester->sort = $index + 1; // Sort starts at 1
            $semester->save();
        }
    }
}
