<?php

namespace Database\Factories;

use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentAnswer>
 */
class AssessmentAnswerFactory extends Factory
{
    protected $model = AssessmentAnswer::class;

    public function definition(): array
    {
        return [
            'attempt_id' => AssessmentAttempt::factory(),
            'item_id' => AssessmentItem::factory(),
            'response' => ['value' => 'B'],
            'points_awarded' => null,
            'max_points' => 1,
            'is_correct' => null,
        ];
    }
}
