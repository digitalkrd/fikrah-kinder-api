<?php

namespace Database\Factories;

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
            'school_class_id' => SchoolClass::inRandomOrder()->value('id') ?? SchoolClass::factory(),
            'section_id' => Section::inRandomOrder()->value('id') ?? Section::factory(),
            'subject_id' => Subject::inRandomOrder()->value('id') ?? Subject::factory(),
            'start_date' => $this->faker->date(),
            'end_date' => $this->faker->optional()->date(),
            'mark' => $this->faker->randomFloat(2, 1, 100),
            'description' => $this->faker->optional()->paragraph(),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
