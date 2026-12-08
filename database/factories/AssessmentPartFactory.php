<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\AssessmentPart;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentPart>
 */
class AssessmentPartFactory extends Factory
{
    protected $model = AssessmentPart::class;

    public function definition(): array
    {
        return [
            'assessment_id' => Assessment::factory(),
            'section' => 'listening',
            'title' => 'Listening',
            'position' => 1,
            'time_limit_minutes' => 30,
        ];
    }
}
