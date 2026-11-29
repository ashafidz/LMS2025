<?php

namespace Database\Factories;

use App\Models\AssessmentAttempt;
use App\Models\AssessmentAudioPlay;
use App\Models\AssessmentBundle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentAudioPlay>
 */
class AssessmentAudioPlayFactory extends Factory
{
    protected $model = AssessmentAudioPlay::class;

    public function definition(): array
    {
        return [
            'attempt_id' => AssessmentAttempt::factory(),
            'bundle_id' => AssessmentBundle::factory()->listening(),
            'started_at' => now(),
        ];
    }
}
