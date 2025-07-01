<?php

namespace Database\Seeders;

use App\Models\Semester;
use Illuminate\Database\Seeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class SemesterSortSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $semesters = Semester::orderBy('id')->get();

        foreach ($semesters as $index => $semester) {
            $semester->sort = $index + 1; // Sort starts at 1
            $semester->save();
        }
    }
}
