<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Department;
use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Notification>
 */
class NotificationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => ['en' => $this->faker->sentence, 'fr' => $this->faker->sentence],
            'body' => ['en' => $this->faker->paragraph, 'fr' => $this->faker->paragraph],
            'school_id' => School::inRandomOrder()->value('id') ?? School::factory(),
            'department_id' => Department::inRandomOrder()->value('id') ?? Department::factory(),
            'subject_id' => Subject::inRandomOrder()->value('id') ?? Subject::factory(),
            'section_id' => Section::inRandomOrder()->value('id') ?? Section::factory(),
            'school_class_id' => SchoolClass::inRandomOrder()->value('id') ?? SchoolClass::factory(),
            'student_id' => Student::inRandomOrder()->value('id') ?? Student::factory(),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
