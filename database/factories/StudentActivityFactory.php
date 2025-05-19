<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Student;
use App\Models\Activity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\StudentActivity>
 */
class StudentActivityFactory extends Factory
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
            'activity_id' => Activity::inRandomOrder()->value('id') ?? Activity::factory(),
            'mark' => $this->faker->randomFloat(2, 1, 100),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
