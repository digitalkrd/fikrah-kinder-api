<?php

namespace Database\Factories;

use App\Models\StudentAssessment;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\AssessmentDetail>
 */
class AssessmentDetailFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_assessment_id' => StudentAssessment::inRandomOrder()->value('id') ?? StudentAssessment::factory(),
            'subject_id' => Subject::inRandomOrder()->value('id') ?? Subject::factory(),
            'status' => $this->faker->randomElement(['good', 'satisfactory', 'failed']),
            'note' => $this->faker->optional()->sentence,
        ];
    }
}
