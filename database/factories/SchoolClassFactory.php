<?php

namespace Database\Factories;

use App\Models\Status;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\SchoolClass>
 */
class SchoolClassFactory extends Factory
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
            'sort' => $this->faker->numberBetween(1, 100),
            'status_id' => Status::inRandomOrder()->value('id'),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
