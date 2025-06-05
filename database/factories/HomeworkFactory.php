<?php

namespace Database\Factories;

use App\Models\AcademicContext;
use App\Models\User;
use App\Models\Section;
use App\Models\Subject;
use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Homework>
 */
class HomeworkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => $this->faker->sentence,
            'academic_context_id' => AcademicContext::inRandomOrder()->value('id') ?? AcademicContext::factory(),
            'start_date' => $this->faker->date(),
            'end_date' => $this->faker->optional()->date(),
            'mark' => $this->faker->randomFloat(2, 1, 100),
            'description' => $this->faker->optional()->paragraph(),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
