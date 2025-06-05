<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Shift;
use App\Models\School;
use App\Models\Status;
use App\Models\Section;
use App\Models\Guardian;
use App\Models\Religion;
use App\Models\Department;
use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Student>
 */
class StudentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'full_name' => [
                'en' => $this->faker->name(),
                'ar' => $this->faker->name(),
                'ckb' => $this->faker->name(),
            ],
            'record_page_number' => $this->faker->unique()->numerify('PG###'),
            'student_code' => $this->faker->unique()->numerify('STU#####'),
            'school_id' => School::inRandomOrder()->value('id') ?? School::factory(),
            'department_id' => Department::inRandomOrder()->value('id') ?? Department::factory(),
            'current_school_class_id' => SchoolClass::inRandomOrder()->value('id') ?? SchoolClass::factory(),
            'current_section_id' => Section::inRandomOrder()->value('id') ?? Section::factory(),
            'shift_id' => Shift::inRandomOrder()->value('id') ?? Shift::factory(),
            'birth_date' => $this->faker->date('Y-m-d', '-10 years'),
            'religion_id' => Religion::inRandomOrder()->value('id') ?? Religion::factory(),
            'gender' => $this->faker->randomElement(['Male', 'Female']),
            'blood_group' => $this->faker->randomElement(['A+', 'B+', 'AB+', 'O+', 'A-', 'B-', 'AB-', 'O-']),
            'admission_date' => $this->faker->date(),
            'guardian_id' => Guardian::inRandomOrder()->value('id') ?? Guardian::factory(),
            'birth_place' => $this->faker->city(),
            'nationality' => $this->faker->country(),
            'address' => $this->faker->address(),
            'status_id' => Status::inRandomOrder()->value('id'),
            'national_card_number' => $this->faker->optional()->numerify('#############'),
            'average_mark' => $this->faker->optional()->randomFloat(2, 50, 100),
            'parwarda_student_code' => $this->faker->optional()->numerify('PWD#####'),
            'mother_full_name' => $this->faker->optional()->name('female'),
            'uniform_size' => $this->faker->optional()->randomElement(['S', 'M', 'L', 'XL']),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
