<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Guardian>
 */
class GuardianFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id'   => User::inRandomOrder()->value('id') ?? User::factory(),
            'full_name' => $this->faker->name(),
            'address'   => $this->faker->address(),
            'job'       => $this->faker->jobTitle(),
            'kinship'   => $this->faker->randomElement(['Father', 'Mother', 'Uncle', 'Aunt', 'Brother', 'Sister']),
            'added_by'  => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
