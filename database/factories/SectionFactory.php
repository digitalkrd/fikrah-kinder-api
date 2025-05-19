<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Status;
use App\Models\Language;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Section>
 */
class SectionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->name(),
            'status_id' => Status::inRandomOrder()->value('id'),
            'sort' => $this->faker->numberBetween(1, 10),
            'language_id' => Language::inRandomOrder()->value('id') ?? Language::factory(),
            'added_by' => User::inRandomOrder()->value('id') ?? User::factory(),
        ];
    }
}
