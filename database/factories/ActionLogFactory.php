<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ActionLog>
 */
class ActionLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::inRandomOrder()->value('id') ?? User::factory(),
            'student_id' => Student::inRandomOrder()->value('id') ?? Student::factory(),
            'old_data' => ['name' => $this->faker->name, 'value' => $this->faker->numberBetween(10, 100)],
            'new_data' => ['name' => $this->faker->name, 'value' => $this->faker->numberBetween(10, 100)],
            'action' => $this->faker->randomElement(['create', 'update', 'delete']),
            'note' => $this->faker->optional()->sentence,
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
