<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\DepartmentSchoolClassPrice>
 */
class DepartmentSchoolClassPriceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department_id' => Department::inRandomOrder()->value('id') ?? Department::factory(),
            'school_class_id' => SchoolClass::inRandomOrder()->value('id') ?? SchoolClass::factory(),
            'price' => $this->faker->randomFloat(2, 1000000, 3000000),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
