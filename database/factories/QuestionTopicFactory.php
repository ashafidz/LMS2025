<?php

namespace Database\Factories;

use App\Models\QuestionTopic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuestionTopic>
 */
class QuestionTopicFactory extends Factory
{
    protected $model = QuestionTopic::class;

    public function definition(): array
    {
        return [
            'instructor_id' => User::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'available_for_all_courses' => true,
            'bank' => QuestionTopic::BANK_QUIZ,
        ];
    }

    public function assessment(): static
    {
        return $this->state(fn () => [
            'bank' => QuestionTopic::BANK_ASSESSMENT,
            'available_for_all_courses' => false,
        ]);
    }
}
