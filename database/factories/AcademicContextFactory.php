<?php

namespace Database\Factories;

use App\Models\School;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Semester;
use App\Models\Department;
use App\Models\SchoolClass;
use App\Models\AcademicYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\AcademicContext>
 */
class AcademicContextFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => School::inRandomOrder()->value('id') ?? School::factory(),
            'academic_year_id' => AcademicYear::inRandomOrder()->value('id') ?? AcademicYear::factory(),
            'department_id' => Department::inRandomOrder()->value('id') ?? Department::factory(),
            'semester_id' => Semester::inRandomOrder()->value('id') ?? Semester::factory(),
            'school_class_id' => SchoolClass::inRandomOrder()->value('id') ?? SchoolClass::factory(),
            'section_id' => Section::inRandomOrder()->value('id') ?? Section::factory(),
            'subject_id' => Subject::inRandomOrder()->value('id') ?? Subject::factory(),
        ];
    }
}
