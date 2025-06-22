<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\AcademicContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Discount>
 */
class DiscountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => $this->faker->sentence(3),
            'academic_context_id' => AcademicContext::inRandomOrder()->value('id') ?? AcademicContext::factory(),
            'amount' => $this->faker->randomFloat(2, 5, 1000),
            'type' => $this->faker->randomElement(['fixed', 'percentage']),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
