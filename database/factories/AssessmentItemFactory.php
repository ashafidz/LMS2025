<?php

namespace Database\Factories;

use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentItem>
 */
class AssessmentItemFactory extends Factory
{
    protected $model = AssessmentItem::class;

    public function definition(): array
    {
        return [
            'bundle_id' => AssessmentBundle::factory(),
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_CHOICE,
            'prompt' => '<p>'.fake()->sentence().'</p>',
            'options' => [
                ['letter' => 'A', 'text' => 'Option A'],
                ['letter' => 'B', 'text' => 'Option B'],
                ['letter' => 'C', 'text' => 'Option C'],
                ['letter' => 'D', 'text' => 'Option D'],
            ],
            'answer' => ['correct' => 'B'],
            'points' => 1,
        ];
    }

    public function fill(array $keys = ['library'], int $maxWords = 2): static
    {
        return $this->state(fn () => [
            'mechanism' => AssessmentItem::MECHANISM_FILL,
            'options' => null,
            'answer' => ['keys' => $keys, 'max_words' => $maxWords],
        ]);
    }

    public function writing(): static
    {
        return $this->state(fn () => [
            'mechanism' => AssessmentItem::MECHANISM_WRITING,
            'options' => null,
            'answer' => [],
            'points' => 0,
        ]);
    }
}
