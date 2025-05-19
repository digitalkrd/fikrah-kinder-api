<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Section;
use App\Models\Subject;
use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\StaffClassSubject>
 */
class StaffClassSubjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'staff_id' => User::inRandomOrder()->value('id') ?? User::factory(),
            'school_class_id' => SchoolClass::inRandomOrder()->value('id') ?? SchoolClass::factory(),
            'section_id' => Section::inRandomOrder()->value('id') ?? Section::factory(),
            'subject_id' => Subject::inRandomOrder()->value('id') ?? Subject::factory(),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
