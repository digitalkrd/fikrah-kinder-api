<?php

namespace Database\Factories;

use App\Models\AcademicContext;
use App\Models\User;
use App\Models\Semester;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Activity>
 */
class ActivityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->word,
            'mark' => $this->faker->randomFloat(2, 1, 100),
            'sort' => $this->faker->numberBetween(1, 10),
            'academic_context_id' => AcademicContext::inRandomOrder()->value('id') ?? AcademicContext::factory(),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
