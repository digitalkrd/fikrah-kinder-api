<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\School;
use App\Models\Student;
use App\Models\Subject;
use App\Enums\StatusEnum;
use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\StudentAssessment>
 */
class StudentAssessmentFactory extends Factory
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
            'department_id' => Department::inRandomOrder()->value('id') ?? Department::factory(),
            'student_id' => Student::inRandomOrder()->value('id') ?? Student::factory(),
            'subject_id' => Subject::inRandomOrder()->value('id') ?? Subject::factory(),
            'status' => $this->faker->randomElement(['good', 'satisfactory', 'failed']),
            'date' => $this->faker->date(),
            'note' => $this->faker->optional()->sentence,
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
