<?php

namespace Database\Factories;

use App\Models\AssessmentBundle;
use App\Models\QuestionTopic;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentBundle>
 */
class AssessmentBundleFactory extends Factory
{
    protected $model = AssessmentBundle::class;

    public function definition(): array
    {
        return [
            'topic_id' => QuestionTopic::factory()->assessment(),
            'catalog_key' => 'ielts.reading.multiple_choice',
            'exam' => 'ielts',
            'section' => 'reading',
            'title' => fake()->sentence(3),
            'instructions' => '<p>Choose the correct letter, A, B, C or D.</p>',
            'stimulus_type' => AssessmentBundle::STIMULUS_PASSAGE,
            'passage' => '<p>'.fake()->paragraph().'</p>',
            'settings' => [],
        ];
    }

    public function listening(): static
    {
        return $this->state(fn () => [
            'catalog_key' => 'ielts.listening.form_completion',
            'section' => 'listening',
            'stimulus_type' => AssessmentBundle::STIMULUS_AUDIO,
            'passage' => null,
            'audio_path' => 'assessment-audio/sample.mp3',
            'audio_duration_sec' => 300,
        ]);
    }
}
