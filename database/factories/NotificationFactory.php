<?php

namespace Database\Factories;

use App\Models\AcademicContext;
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
            'title' => [
                'en' => $this->faker->sentence,
                'ar' => $this->faker->sentence,
                'ckb' => $this->faker->sentence,
            ],
            'body' => [
                'en' => $this->faker->paragraph,
                'ar' => $this->faker->paragraph,
                'ckb' => $this->faker->paragraph,
            ],
            'student_id' => Student::inRandomOrder()->value('id') ?? Student::factory(),
            'academic_context_id' => AcademicContext::inRandomOrder()->value('id') ?? AcademicContext::factory(),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
