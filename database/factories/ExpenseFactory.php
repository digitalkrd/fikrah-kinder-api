<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\AcademicContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Expense>
 */
class ExpenseFactory extends Factory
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
            'amount' => $this->faker->numberBetween(10000, 100000),
            'note' => $this->faker->paragraph(),
            'academic_context_id' => AcademicContext::inRandomOrder()->value('id') ?? AcademicContext::factory(),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
