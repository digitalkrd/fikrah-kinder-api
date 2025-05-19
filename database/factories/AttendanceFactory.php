<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Enums\StatusEnum;
use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Attendance>
 */
class AttendanceFactory extends Factory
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
            'section_id' => Section::inRandomOrder()->value('id') ?? Section::factory(),
            'subject_id' => Subject::inRandomOrder()->value('id') ?? Subject::factory(),
            'status_id' => $this->faker->randomElement([
                StatusEnum::PRESENT->value,
                StatusEnum::ABSENT->value,
            ]),
            'date' => $this->faker->date('Y-m-d', '-1 year'),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
