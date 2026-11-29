<?php

namespace Database\Factories;

use App\Models\Assessment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assessment>
 */
class AssessmentFactory extends Factory
{
    protected $model = Assessment::class;

    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'description' => fake()->paragraph(),
            'profile_key' => 'ielts_academic',
            'kind' => Assessment::KIND_PRACTICE,
            'writing_visibility' => Assessment::WRITING_IMMEDIATE,
            'max_attempts' => null,
            'reveal_answers' => false,
            'tab_detection' => false,
        ];
    }

    public function exam(): static
    {
        return $this->state(fn () => [
            'kind' => Assessment::KIND_EXAM,
            'writing_visibility' => Assessment::WRITING_AFTER_REVIEW,
        ]);
    }

    public function placement(): static
    {
        return $this->state(fn () => [
            'kind' => Assessment::KIND_PLACEMENT,
            'writing_visibility' => Assessment::WRITING_IMMEDIATE,
            'max_attempts' => null,
        ]);
    }
}
