<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Status;
use App\Models\Department;
use App\Enums\StaffTypeEnum;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Staff>
 */
class StaffFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            //'user_id' => User::inRandomOrder()->value('id') ?? User::factory(),
            'user_id' => User::factory(),
            'department_id' => Department::inRandomOrder()->value('id') ?? Department::factory(),
            'full_name' => $this->faker->name(),
            'gender' => $this->faker->randomElement(['Male', 'Female']),
            'start_date' => $this->faker->date('Y-m-d', '-2 years'),
            'birth_date' => $this->faker->date('Y-m-d', '-25 years'),
            'address' => $this->faker->address(),
            'marital_status' => $this->faker->randomElement(['Single', 'Married', 'Divorced']),
            'status_id' => Status::inRandomOrder()->value('id'),
            'salary' => $this->faker->randomFloat(2, 100000, 3000000),
            'type' => $this->faker->randomElement(StaffTypeEnum::values()),
            'employment_type' => $this->faker->optional()->randomElement(['full-time', 'part-time', 'contract']),
            'certificate' => $this->faker->optional()->word(),
            'specialty' => $this->faker->optional()->word(),
            'nationality' => $this->faker->country(),
            'blood_group' => $this->faker->randomElement(['A+', 'A-', 'B+', 'B-', 'O+', 'O-', 'AB+', 'AB-']),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
