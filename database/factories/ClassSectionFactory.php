<?php

namespace Database\Factories;

use App\Models\SchoolClass;
use App\Models\User;
use App\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ClassSection>
 */
class ClassSectionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_class_id' => SchoolClass::inRandomOrder()->value('id') ?? SchoolClass::factory(),
            'section_id' => Section::inRandomOrder()->value('id') ?? Section::factory(),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
