<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Status;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Subject>
 */
class SubjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->word(),
            'credit' => $this->faker->optional()->numberBetween(1, 5),
            'status_id' => Status::inRandomOrder()->value('id'),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
