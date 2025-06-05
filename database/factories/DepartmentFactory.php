<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\User;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Department>
 */
class DepartmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->word . ' Department',
            'school_id' => School::inRandomOrder()->value('id') ?? School::factory(),
            'academic_year_id' => AcademicYear::inRandomOrder()->value('id') ?? AcademicYear::factory(),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
