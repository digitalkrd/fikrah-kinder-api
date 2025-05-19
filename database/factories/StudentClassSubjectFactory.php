<?php

namespace Database\Factories;

use App\Models\SchoolClass;
use App\Models\User;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\StudentClassSubject>
 */
class StudentClassSubjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::inRandomOrder()->value('id') ?? Student::factory(),
            'school_class_id' => SchoolClass::inRandomOrder()->value('id') ?? SchoolClass::factory(),
            'subject_id' => Subject::inRandomOrder()->value('id') ?? Subject::factory(),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
