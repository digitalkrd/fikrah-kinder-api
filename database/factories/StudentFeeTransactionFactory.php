<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\FeeType;
use App\Models\Student;
use App\Models\Discount;
use App\Models\AcademicContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\StudentFeeTransaction>
 */
class StudentFeeTransactionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::inRandomOrder()->value('id') ?? Student::factory(),
            'academic_context_id' => AcademicContext::inRandomOrder()->value('id') ?? AcademicContext::factory(),
            'fee_type_id' => FeeType::inRandomOrder()->value('id') ?? FeeType::factory(),
            'discount_id' => Discount::inRandomOrder()->value('id') ?? Discount::factory(),
            'date' => $this->faker->dateTimeThisYear(),
            'note' => $this->faker->optional()->sentence(),
            'debt_amount' => $this->faker->randomFloat(2, 10000, 500000),
            'credit_amount' => $this->faker->randomFloat(2, 10000, 500000),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
