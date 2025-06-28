<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ExpectedPaymentPercentage>
 */
class ExpectedPaymentPercentageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => $this->faker->date('Y-m-d', '-1 year'),
            'percentage' => $this->faker->randomFloat(2, 5, 100),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
