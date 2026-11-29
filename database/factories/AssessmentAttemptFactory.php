<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentAttempt>
 */
class AssessmentAttemptFactory extends Factory
{
    protected $model = AssessmentAttempt::class;

    public function definition(): array
    {
        return [
            'assessment_id' => Assessment::factory(),
            'student_id' => User::factory(),
            'status' => AssessmentAttempt::STATUS_IN_PROGRESS,
            'started_at' => now(),
            'writing_status' => AssessmentAttempt::WRITING_NONE,
            'tab_violations' => 0,
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn () => [
            'status' => AssessmentAttempt::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'submitted_by' => AssessmentAttempt::SUBMITTED_BY_STUDENT,
        ]);
    }
}
