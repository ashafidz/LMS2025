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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Run 9e (K-19): stimulus passage_image dan builder diagram_pins untuk
 * ielts.reading.diagram_label_completion (fill) serta ielts.listening.plan_map_diagram_labelling (match).
 */
class DiagramPinsBuilderTest extends TestCase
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

    private function readingDiagramPayload(array $extra = []): array
    {
        return array_merge([
            'exam' => 'ielts',
            'section' => 'reading',
            'catalog_key' => 'ielts.reading.diagram_label_completion',
            'title' => 'Water Turbine Diagram',
            'instructions' => 'Label the diagram below.',
            'passage' => '<p>Water enters through the intake valve and spins the steel rotor to generate power.</p>',
            'image' => UploadedFile::fake()->image('turbine.png', 600, 400),
            'settings' => ['max_words' => 2, 'answer_format' => 'NO MORE THAN TWO WORDS'],
            'layout' => [
                'type' => 'diagram_pins',
                'pins' => [
                    ['x' => 22.345, 'y' => 41.678],
                    ['x' => 76.1, 'y' => 58.999],
                ],
            ],
            'items' => [
                ['prompt' => 'Top pipe', 'keys' => "intake valve\nvalve", 'explanation' => 'Saluran masuk air.'],
                ['prompt' => '', 'keys' => 'steel rotor', 'explanation' => null],
            ],
        ], $extra);
    }

    private function listeningLabellingPayload(array $extra = []): array
    {
        return array_merge([
            'exam' => 'ielts',
            'section' => 'listening',
            'catalog_key' => 'ielts.listening.plan_map_diagram_labelling',
            'title' => 'Community Park Map',
            'instructions' => 'Label the map below. Choose the correct letter, A-H.',
            'image' => UploadedFile::fake()->image('park-map.png', 600, 400),
            'pool_count' => 8,
            'settings' => ['options_reusable' => false, 'pool_mode' => 'letters'],
            'items' => [
                ['prompt' => 'Bird hide', 'correct' => 'A', 'explanation' => 'Dekat pintu selatan.'],
                ['prompt' => 'Rest area', 'correct' => 'H', 'explanation' => null],
            ],
        ], $extra);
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

    public function test_reading_diagram_label_completion_stores_passage_image_pins_renders_split_and_grades(): void
    {
        Storage::fake('public');

        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->readingDiagramPayload())
            ->assertSessionHasNoErrors();

        $bundle = AssessmentBundle::with('items')->sole();
        $this->assertSame(AssessmentBundle::STIMULUS_PASSAGE_IMAGE, $bundle->stimulus_type);
        $this->assertNotNull($bundle->image_path);
        Storage::disk('public')->assertExists($bundle->image_path);
        $this->assertStringContainsString('intake valve', (string) $bundle->passage);
        $this->assertEquals([
            'type' => 'diagram_pins',
            'pins' => [
                ['x' => 22.35, 'y' => 41.68],
                ['x' => 76.1, 'y' => 59],
            ],
        ], $bundle->layout);
        $this->assertSame(2, $bundle->items->count());
        $this->assertSame('Top pipe', $bundle->items[0]->prompt);
        $this->assertNull($bundle->items[1]->prompt);

        // Editor form memuat Jodit bacaan, upload gambar, dan kanvas pin.
        $this->asInstructor()
            ->get(route('instructor.assessment-bank.bundles.edit', $bundle))
            ->assertOk()
            ->assertSee('data-assessment-rich="passage"', false)
            ->assertSee('bundle-diagram-pins-card', false)
            ->assertSee('rs-pin-editor', false);

        // Pengerjaan siswa: split-screen aktif, pin tampil, Grader menilai benar/salah.
        $assessment = $this->attachToEnrolledAssessment($bundle);
        $this->asStudent()->post(route('student.assessment.begin', $assessment))->assertRedirect();
        $attempt = AssessmentAttempt::sole();
        $part = $assessment->parts()->first();

        $this->asStudent()
            ->get(route('student.assessment.take', $attempt))
            ->assertOk()
            ->assertSee('rs-at__bundle--split', false)
            ->assertSee('rs-at__diagram', false)
            ->assertSee('data-diagram-img', false)
            ->assertSee('data-pin-for="'.$bundle->items[0]->id.'"', false)
            ->assertSee('left: 22.35%; top: 41.68%', false)
            ->assertSee('data-pin-for="'.$bundle->items[1]->id.'"', false)
            ->assertSee('left: 76.1%; top: 59%', false)
            ->assertSee('rs-at__fill', false);

        $this->asStudent()
            ->postJson(route('student.assessment.part.enter', [$attempt, $part]))
            ->assertOk();

        $this->asStudent()
            ->patchJson(route('student.assessment.answers', $attempt), [
                'answers' => [
                    $bundle->items[0]->id => 'Intake Valve',
                    $bundle->items[1]->id => 'plastic pipe',
                ],
            ])
            ->assertOk();

        $this->asStudent()
            ->postJson(route('student.assessment.submit', $attempt))
            ->assertOk();

        $attempt->refresh();
        $this->assertSame('1.00', $attempt->total_points);
        $this->assertSame('2.00', $attempt->max_points);
    }

    public function test_listening_plan_map_diagram_labelling_works_without_pins_in_letters_mode_and_grades(): void
    {
        Storage::fake('public');

        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->listeningLabellingPayload())
            ->assertSessionHasNoErrors();

        $bundle = AssessmentBundle::with('items')->sole();
        $this->assertSame(AssessmentBundle::STIMULUS_AUDIO_IMAGE, $bundle->stimulus_type);
        $this->assertNull($bundle->passage);
        $this->assertNotNull($bundle->image_path);
        $this->assertCount(8, $bundle->pool);
        $this->assertSame('letters', $bundle->settings['pool_mode']);
        $this->assertNull($bundle->layout);

        $assessment = $this->attachToEnrolledAssessment($bundle);
        $this->asStudent()->post(route('student.assessment.begin', $assessment))->assertRedirect();
        $attempt = AssessmentAttempt::sole();
        $part = $assessment->parts()->first();

        $this->asStudent()
            ->get(route('student.assessment.take', $attempt))
            ->assertOk()
            ->assertDontSee('class="card rs-at__bundle rs-at__bundle--split"', false)
            ->assertDontSee('data-diagram-img', false)
            ->assertDontSee('<div class="rs-at__pool">', false)
            ->assertSee('rs-at__select', false)
            ->assertSee('<option value="H">H</option>', false);

        $this->asStudent()
            ->postJson(route('student.assessment.part.enter', [$attempt, $part]))
            ->assertOk();

        $this->asStudent()
            ->patchJson(route('student.assessment.answers', $attempt), [
                'answers' => [
                    $bundle->items[0]->id => 'A',
                    $bundle->items[1]->id => 'H',
                ],
            ])
            ->assertOk();

        $this->asStudent()
            ->postJson(route('student.assessment.submit', $attempt))
            ->assertOk();

        $attempt->refresh();
        $this->assertSame('2.00', $attempt->total_points);
        $this->assertSame('2.00', $attempt->max_points);
    }

    public function test_legacy_listening_plan_map_with_diagram_pins_in_database_still_renders_pins(): void
    {
        Storage::fake('public');

        $bundle = AssessmentBundle::factory()->create([
            'topic_id' => $this->topic->id,
            'exam' => 'ielts',
            'section' => 'listening',
            'catalog_key' => 'ielts.listening.plan_map_diagram_labelling',
            'title' => 'Legacy Pin Map',
            'stimulus_type' => AssessmentBundle::STIMULUS_AUDIO_IMAGE,
            'image_path' => 'assessment-images/legacy.png',
            'pool' => [
                ['letter' => 'A', 'text' => 'Car Park'],
                ['letter' => 'B', 'text' => 'Cafe'],
            ],
            'layout' => [
                'type' => 'diagram_pins',
                'pins' => [
                    ['x' => 15.25, 'y' => 80.5],
                ],
            ],
            'settings' => ['options_reusable' => false],
        ]);
        $item = $bundle->items()->create([
            'position' => 1,
            'mechanism' => 'match',
            'prompt' => 'South gate area',
            'answer' => ['correct' => 'A'],
            'points' => 1,
        ]);

        $assessment = $this->attachToEnrolledAssessment($bundle);
        $this->asStudent()->post(route('student.assessment.begin', $assessment))->assertRedirect();
        $attempt = AssessmentAttempt::sole();

        $this->asStudent()
            ->get(route('student.assessment.take', $attempt))
            ->assertOk()
            ->assertSee('rs-at__diagram', false)
            ->assertSee('data-pin-for="'.$item->id.'"', false)
            ->assertSee('List of Terms');
    }

    public function test_validation_rejects_missing_image_or_passage_and_remove_image_without_replacement(): void
    {
        Storage::fake('public');

        // Missing image on store (reading diagram_label_completion)
        $noImage = $this->readingDiagramPayload();
        unset($noImage['image']);
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $noImage)
            ->assertSessionHasErrors('image');

        // Missing passage on store (reading diagram_label_completion)
        $noPassage = $this->readingDiagramPayload(['passage' => '']);
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $noPassage)
            ->assertSessionHasErrors('passage');

        // Store valid bundle, then test update rules
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->readingDiagramPayload())
            ->assertSessionHasNoErrors();
        $bundle = AssessmentBundle::sole();

        // Update with remove_image=1 and no replacement -> rejected
        $updatePayload = $this->readingDiagramPayload(['remove_image' => '1']);
        unset($updatePayload['image'], $updatePayload['exam'], $updatePayload['section'], $updatePayload['catalog_key']);
        $this->asInstructor()
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), $updatePayload)
            ->assertSessionHasErrors('image');

        // Update without new image (keeping existing image_path) -> accepted
        $keepPayload = $this->readingDiagramPayload(['title' => 'Updated Turbine']);
        unset($keepPayload['image'], $keepPayload['exam'], $keepPayload['section'], $keepPayload['catalog_key']);
        $this->asInstructor()
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), $keepPayload)
            ->assertSessionHasNoErrors();
        $this->assertSame('Updated Turbine', $bundle->refresh()->title);
    }

    public function test_validation_rejects_out_of_range_coordinates_and_mismatched_pin_count(): void
    {
        Storage::fake('public');

        // Coordinate out of 0..100
        $badCoords = $this->readingDiagramPayload([
            'layout' => [
                'type' => 'diagram_pins',
                'pins' => [
                    ['x' => -5, 'y' => 50],
                    ['x' => 50, 'y' => 101.5],
                ],
            ],
        ]);
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $badCoords)
            ->assertSessionHasErrors(['layout.pins.0.x', 'layout.pins.1.y']);

        // Pin count != items count
        $mismatch = $this->readingDiagramPayload([
            'layout' => [
                'type' => 'diagram_pins',
                'pins' => [
                    ['x' => 30, 'y' => 40],
                ],
            ],
        ]);
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $mismatch)
            ->assertSessionHasErrors('layout.pins');
    }

    public function test_draft_preview_accepts_image_selected_flag_and_pick_page_shows_svg_sample(): void
    {
        // Draft preview with image_selected=1 (file belum diunggah ke server)
        $draft = $this->readingDiagramPayload(['image_selected' => '1']);
        unset($draft['image']);

        $this->asInstructor()
            ->postJson(route('instructor.assessment-bank.bundles.preview', $this->topic), $draft)
            ->assertOk()
            ->assertJsonStructure(['html'])
            ->assertSee('data-diagram-img', false)
            ->assertSee('data-pin-for=', false);

        // Halaman pemilih tipe menampilkan contoh SVG + pin untuk diagram_pins
        $this->asInstructor()
            ->get(route('instructor.assessment-bank.bundles.create', [
                'topic' => $this->topic,
                'exam' => 'ielts',
                'section' => 'reading',
            ]))
            ->assertOk()
            ->assertSee('data:image/svg+xml', false)
            ->assertSee('rs-at__pin', false);
    }
}
