<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentBundle;
use App\Models\AssessmentPart;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\QuestionTopic;
use App\Models\User;
use App\Services\Assessment\ImageUploads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MatchingAndMapDesignTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private QuestionTopic $topic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = $this->makeInstructor();
        $this->student = $this->makeStudent();
        $this->topic = QuestionTopic::factory()->assessment()->create(['instructor_id' => $this->instructor->id]);
    }

    private function asInstructor(): static
    {
        return $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor']);
    }

    private function asStudent(): static
    {
        return $this->actingAs($this->student)->withSession(['active_role' => 'student']);
    }

    private function attachToEnrolledAssessment(AssessmentBundle $bundle): Assessment
    {
        $course = Course::factory()->create(['instructor_id' => $this->instructor->id]);
        $course->students()->attach($this->student->id);
        $module = Module::factory()->create(['course_id' => $course->id]);
        $assessment = Assessment::factory()->create([
            'title' => 'Assessment '.$bundle->title,
            'kind' => Assessment::KIND_PRACTICE,
            'reveal_answers' => true,
        ]);
        Lesson::factory()->create([
            'module_id' => $module->id,
            'title' => $assessment->title,
            'lessonable_id' => $assessment->id,
            'lessonable_type' => Assessment::class,
        ]);
        $part = AssessmentPart::factory()->create([
            'assessment_id' => $assessment->id,
            'section' => $bundle->section,
            'title' => ucfirst($bundle->section),
            'position' => 1,
            'time_limit_minutes' => 30,
        ]);
        $part->bundles()->attach($bundle->id, ['position' => 1]);

        return $assessment;
    }

    public function test_listening_matching_supports_optional_staged_image_and_letters_mode(): void
    {
        Storage::fake(ImageUploads::DISK);
        Storage::fake(ImageUploads::PUBLIC_DISK);

        $staged = $this->asInstructor()
            ->postJson(route('instructor.assessment-images.uploads.store'), [
                'image' => UploadedFile::fake()->image('matching-map.png', 500, 350),
            ])
            ->assertOk();
        $token = $staged->json('path_token');

        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'listening',
                'catalog_key' => 'ielts.listening.matching',
                'title' => 'Matching with Map',
                'image_token' => $token,
                'pool_count' => 8,
                'settings' => [
                    'pool_mode' => 'letters',
                    'options_reusable' => '1',
                ],
                'items' => [
                    ['prompt' => 'Bird hide', 'correct' => 'B'],
                    ['prompt' => 'Pye-dog zone', 'correct' => 'G'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $bundle = AssessmentBundle::with('items')->sole();
        $this->assertSame(AssessmentBundle::STIMULUS_AUDIO_IMAGE, $bundle->stimulus_type);
        $this->assertNotNull($bundle->image_path);
        Storage::disk(ImageUploads::PUBLIC_DISK)->assertExists($bundle->image_path);
        $this->assertSame('letters', $bundle->settings['pool_mode']);
        $this->assertCount(8, $bundle->pool);
        $this->assertSame('', $bundle->pool[0]['text']);

        // Also allowed without image (optional)
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'listening',
                'catalog_key' => 'ielts.listening.matching',
                'title' => 'Matching without Map',
                'pool' => ['Museum', 'Library'],
                'settings' => ['pool_mode' => 'text'],
                'items' => [
                    ['prompt' => 'Monday morning', 'correct' => 'A'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $noImage = AssessmentBundle::where('title', 'Matching without Map')->firstOrFail();
        $this->assertNull($noImage->image_path);
    }

    public function test_reading_matching_unified_type_supports_split_screen_paragraph_letters_and_custom_pool_label(): void
    {
        // Mode 1: letters-only A-G ("Which paragraph contains...")
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'reading',
                'catalog_key' => 'ielts.reading.matching',
                'title' => 'Paragraph Matching A-G',
                'passage' => '<p><strong>A</strong> First paragraph.</p><p><strong>G</strong> Last paragraph.</p>',
                'pool_count' => 7,
                'settings' => [
                    'pool_mode' => 'letters',
                    'options_reusable' => '1',
                ],
                'items' => [
                    ['prompt' => 'Locations where training is available', 'correct' => 'A'],
                    ['prompt' => 'Applying for funding', 'correct' => 'G'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $lettersBundle = AssessmentBundle::with('items')->sole();
        $assessment = $this->attachToEnrolledAssessment($lettersBundle);
        $this->asStudent()->post(route('student.assessment.begin', $assessment))->assertRedirect();
        $attempt = AssessmentAttempt::sole();
        $part = $assessment->parts()->first();

        $this->asStudent()
            ->get(route('student.assessment.take', $attempt))
            ->assertOk()
            ->assertSee('rs-at__bundle--split', false)
            ->assertSee('First paragraph.')
            ->assertDontSee('<div class="rs-at__pool">', false)
            ->assertDontSee('List of Terms')
            ->assertSee('<option value="G">G</option>', false)
            ->assertSee('Satu huruf boleh dipakai lebih dari sekali.');

        $this->asStudent()->postJson(route('student.assessment.part.enter', [$attempt, $part]))->assertOk();
        $this->asStudent()->patchJson(route('student.assessment.answers', $attempt), [
            'answers' => [
                $lettersBundle->items[0]->id => 'A',
                $lettersBundle->items[1]->id => 'G',
            ],
        ])->assertOk();
        $this->asStudent()->postJson(route('student.assessment.submit', $attempt))->assertOk();
        $this->assertSame('2.00', $attempt->refresh()->total_points);

        // Mode 2: text pool defaults to "List of Terms" and supports custom label
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'reading',
                'catalog_key' => 'ielts.reading.matching',
                'title' => 'Matching Default Label',
                'passage' => '<p>Passage text.</p>',
                'pool' => ['Term One', 'Term Two'],
                'settings' => ['pool_mode' => 'text'],
                'items' => [
                    ['prompt' => 'Statement 1', 'correct' => 'A'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $defaultLabelBundle = AssessmentBundle::where('title', 'Matching Default Label')->firstOrFail();
        $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $defaultLabelBundle))
            ->assertOk()
            ->assertSee('List of Terms')
            ->assertDontSee('Pilihan:');

        // Custom label
        $this->asInstructor()
            ->put(route('instructor.assessment-bank.bundles.update', $defaultLabelBundle), [
                'title' => 'Matching Custom Label',
                'passage' => '<p>Passage text.</p>',
                'pool' => ['Heading One', 'Heading Two'],
                'settings' => [
                    'pool_mode' => 'text',
                    'pool_label' => 'List of Headings',
                ],
                'items' => [
                    ['prompt' => 'Paragraph A', 'correct' => 'B'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $defaultLabelBundle))
            ->assertOk()
            ->assertSee('List of Headings')
            ->assertDontSee('List of Terms');
    }

    public function test_letters_mode_validation_rejects_invalid_count_and_out_of_range_answer(): void
    {
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'reading',
                'catalog_key' => 'ielts.reading.matching',
                'title' => 'Invalid Count',
                'passage' => '<p>Passage</p>',
                'pool_count' => 1,
                'settings' => ['pool_mode' => 'letters'],
                'items' => [['prompt' => 'Q1', 'correct' => 'A']],
            ])
            ->assertSessionHasErrors('pool_count');

        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'reading',
                'catalog_key' => 'ielts.reading.matching',
                'title' => 'Out of Range Letter',
                'passage' => '<p>Passage</p>',
                'pool_count' => 5,
                'settings' => ['pool_mode' => 'letters'],
                'items' => [['prompt' => 'Q1', 'correct' => 'G']],
            ])
            ->assertSessionHasErrors('items.0.correct');
    }
}
