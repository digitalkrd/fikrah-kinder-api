<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Status;
use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Semester>
 */
class SemesterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Semester ' . $this->faker->unique()->numberBetween(1, 8),
            'department_id' => Department::inRandomOrder()->value('id') ?? Department::factory(),
            'status_id' => Status::inRandomOrder()->value('id'),
            'sort' => $this->faker->numberBetween(1, 100),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
