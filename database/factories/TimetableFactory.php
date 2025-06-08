<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\AcademicContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Timetable>
 */
class TimetableFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => $this->faker->unique()->sentence(3),
            'sort' => $this->faker->unique()->numberBetween(1, 50),
            'academic_context_id' => AcademicContext::inRandomOrder()->value('id') ?? AcademicContext::factory(),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
