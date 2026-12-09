<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\QuestionTopic;
use App\Models\User;
use App\Services\Assessment\AttemptService;
use App\Services\Assessment\BundleView;
use App\Services\Writing\PromptBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ToeflBundleTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private QuestionTopic $topic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = $this->makeInstructor();
        $this->topic = QuestionTopic::factory()->assessment()->create([
            'instructor_id' => $this->instructor->id,
        ]);
    }

    private function asInstructor(): static
    {
        return $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor']);
    }

    public function test_creating_toefl_ibt_and_itp_assessments_creates_expected_parts(): void
    {
        $course = Course::factory()->create(['instructor_id' => $this->instructor->id]);
        $module = Module::factory()->create(['course_id' => $course->id]);

        $cases = [
            'toefl_ibt' => [
                ['reading', 'Reading', 1, 30],
                ['listening', 'Listening', 2, 29],
                ['writing', 'Writing', 3, 23],
            ],
            'toefl_itp_l1' => [
                ['listening', 'Listening Comprehension', 1, 35],
                ['structure', 'Structure and Written Expression', 2, 25],
                ['reading', 'Reading Comprehension', 3, 55],
            ],
            'toefl_itp_l2' => [
                ['listening', 'Listening Comprehension', 1, 22],
                ['structure', 'Structure and Written Expression', 2, 17],
                ['reading', 'Reading and Vocabulary', 3, 31],
            ],
        ];

        foreach ($cases as $profileKey => $expectedParts) {
            $this->asInstructor()
                ->post(route('instructor.modules.lessons.store', $module), [
                    'lesson_type' => 'assessment',
                    'title' => 'Test '.$profileKey,
                    'description' => 'Latihan '.$profileKey,
                    'profile_key' => $profileKey,
                    'kind' => 'practice',
                    'reveal_answers' => '0',
                    'tab_detection' => '0',
                ])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('instructor.modules.lessons.index', $module));

            $lesson = Lesson::where('lessonable_type', Assessment::class)->latest('id')->firstOrFail();
            /** @var Assessment $assessment */
            $assessment = $lesson->lessonable;

            $this->assertSame($profileKey, $assessment->profile_key);
            $this->assertSame(
                $expectedParts,
                $assessment->parts()->get()->map(fn ($p) => [$p->section, $p->title, $p->position, $p->time_limit_minutes])->all(),
            );
        }
    }

    public function test_complete_the_words_letters_bundle_crud_and_bundle_view(): void
    {
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'toefl_ibt',
                'section' => 'reading',
                'catalog_key' => 'toefl_ibt.reading.complete_the_words',
                'title' => 'Complete the Words Set 1',
                'instructions' => 'Complete each word.',
                'passage' => '<p>Protecting the environment requires cooperation.</p>',
                'items' => [
                    [
                        'prompt' => '',
                        'word' => 'environment',
                        'prefix_length' => 4,
                        'explanation' => 'Kata benda lingkungan.',
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        $bundle = AssessmentBundle::where('catalog_key', 'toefl_ibt.reading.complete_the_words')->firstOrFail();
        $item = $bundle->items()->firstOrFail();

        $this->assertSame(AssessmentItem::MECHANISM_LETTERS, $item->mechanism);
        $this->assertSame(['word' => 'environment', 'shown_prefix' => 'envi'], $item->answer);
        $this->assertSame('environment', BundleView::keyText('letters', $item->answer));

        $view = BundleView::bundle($bundle, [$item], [$item->id => [1, 1]]);
        $viewItem = $view['items'][0];
        $this->assertSame('envi', $viewItem['shown_prefix']);
        $this->assertSame(7, $viewItem['missing_count']);
        $this->assertArrayNotHasKey('word', $viewItem);

        // prefix_length must be strictly less than word length
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'toefl_ibt',
                'section' => 'reading',
                'catalog_key' => 'toefl_ibt.reading.complete_the_words',
                'title' => 'Invalid Prefix',
                'passage' => '<p>Sample passage text.</p>',
                'items' => [
                    ['prompt' => '', 'word' => 'cat', 'prefix_length' => 3],
                ],
            ])
            ->assertSessionHasErrors('items.0.prefix_length');
    }

    public function test_build_a_sentence_order_bundle_crud_and_form_state(): void
    {
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'toefl_ibt',
                'section' => 'writing',
                'catalog_key' => 'toefl_ibt.writing.build_a_sentence',
                'title' => 'Build a Sentence Set 1',
                'instructions' => 'Order the chunks.',
                'items' => [
                    [
                        'prompt' => 'Why did you miss the meeting?',
                        'sequence' => ['I', 'had to', 'visit', 'the doctor'],
                        'distractors' => ['was'],
                        'explanation' => 'Past obligation uses had to.',
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        $bundle = AssessmentBundle::where('catalog_key', 'toefl_ibt.writing.build_a_sentence')->firstOrFail();
        $item = $bundle->items()->firstOrFail();

        $this->assertSame(AssessmentItem::MECHANISM_ORDER, $item->mechanism);
        $this->assertSame(['sequence' => ['I', 'had to', 'visit', 'the doctor']], $item->answer);
        $this->assertEqualsCanonicalizing(['I', 'had to', 'visit', 'the doctor', 'was'], $item->options);
        $this->assertSame('I had to visit the doctor', BundleView::keyText('order', $item->answer));

        $view = BundleView::bundle($bundle, [$item], [$item->id => [1, 1]]);
        $viewItem = $view['items'][0];
        $this->assertEqualsCanonicalizing(['I', 'had to', 'visit', 'the doctor', 'was'], $viewItem['options']);
        $this->assertSame(4, $viewItem['sequence_length']);
        $this->assertArrayNotHasKey('sequence', $viewItem);

        // Edit page loads cleanly and reconstructs sequence + distractors in formState
        $response = $this->asInstructor()
            ->get(route('instructor.assessment-bank.bundles.edit', $bundle))
            ->assertOk();

        $formState = $response->viewData('formState');
        $this->assertSame(['I', 'had to', 'visit', 'the doctor'], $formState['items'][0]['sequence']);
        $this->assertSame(['was'], $formState['items'][0]['distractors']);
    }

    public function test_listen_and_choose_a_response_allows_blank_prompt(): void
    {
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'toefl_ibt',
                'section' => 'listening',
                'catalog_key' => 'toefl_ibt.listening.choose_response',
                'title' => 'Choose a Response 1',
                'items' => [
                    [
                        'prompt' => '',
                        'options' => ['Sure, I can help.', 'At three o clock.', 'In the library.', 'Yesterday morning.'],
                        'correct' => 'A',
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        $bundle = AssessmentBundle::where('catalog_key', 'toefl_ibt.listening.choose_response')->firstOrFail();
        $item = $bundle->items()->firstOrFail();
        $this->assertNull($item->prompt);
        $this->assertCount(4, $item->options);
    }

    public function test_itp_written_expression_highlights_segments_and_warns_when_options_not_four(): void
    {
        // 3 options -> allowed, but flashes warning
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'toefl_itp',
                'section' => 'structure',
                'catalog_key' => 'toefl_itp.structure.written_expression',
                'title' => 'Written Expression Warning Test',
                'items' => [
                    [
                        'prompt' => 'The students [A] very [B] about [C] trip.',
                        'options' => ['was', 'excited', 'their'],
                        'correct' => 'A',
                    ],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning');

        // 4 options -> no warning
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'toefl_itp',
                'section' => 'structure',
                'catalog_key' => 'toefl_itp.structure.written_expression',
                'title' => 'Written Expression 4 Options',
                'items' => [
                    [
                        'prompt' => 'The students [A] very [B] about [C] upcoming [D].',
                        'options' => ['was', 'excited', 'their', 'trip'],
                        'correct' => 'A',
                    ],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('warning');

        $bundle = AssessmentBundle::where('title', 'Written Expression 4 Options')->firstOrFail();
        $item = $bundle->items()->firstOrFail();
        $this->assertTrue($bundle->settings['highlight_segments'] ?? false);

        $html = BundleView::formatHighlightedPrompt($item->prompt, $item->options);
        $this->assertStringContainsString('<u class="rs-at__segment-text">was</u>', $html);
        $this->assertStringContainsString('(A)', $html);
        $this->assertStringContainsString('(D)', $html);
    }

    public function test_toefl_email_required_points_appear_in_bundle_view_and_ai_prompt(): void
    {
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'toefl_ibt',
                'section' => 'writing',
                'catalog_key' => 'toefl_ibt.writing.email',
                'title' => 'Email to Professor',
                'items' => [
                    [
                        'prompt' => '<p>Write an email to your professor about missing class.</p>',
                    ],
                ],
                'settings' => [
                    'required_points_text' => "Explain why you missed class\nAsk for the lecture notes\nRequest office hours",
                ],
            ])
            ->assertSessionHasNoErrors();

        $bundle = AssessmentBundle::where('catalog_key', 'toefl_ibt.writing.email')->firstOrFail();
        $item = $bundle->items()->firstOrFail();

        $this->assertSame(
            ['Explain why you missed class', 'Ask for the lecture notes', 'Request office hours'],
            $bundle->settings['required_points'],
        );

        $view = BundleView::bundle($bundle, [$item], [$item->id => [1, 1]]);
        $this->assertSame(
            ['Explain why you missed class', 'Ask for the lecture notes', 'Request office hours'],
            $view['settings']['required_points'],
        );

        $built = PromptBuilder::build($item, $bundle, 'Dear Professor, I missed class because I was ill.', 10);
        $this->assertSame('toefl_email', $built['rubric_key']);
        $this->assertStringContainsString('- Explain why you missed class', $built['messages'][1]['content']);
        $this->assertStringContainsString('- Ask for the lecture notes', $built['messages'][1]['content']);
        $this->assertStringContainsString('- Request office hours', $built['messages'][1]['content']);
    }

    public function test_student_can_submit_and_grade_letters_and_order_items(): void
    {
        $student = $this->makeStudent();
        $assessment = Assessment::factory()->create(['profile_key' => 'toefl_ibt', 'kind' => Assessment::KIND_PRACTICE]);
        $part = $assessment->parts()->create(['section' => 'reading', 'title' => 'Reading', 'position' => 1, 'time_limit_minutes' => 30]);

        $lettersBundle = AssessmentBundle::factory()->create([
            'topic_id' => $this->topic->id,
            'catalog_key' => 'toefl_ibt.reading.complete_the_words',
            'exam' => 'toefl_ibt',
            'section' => 'reading',
            'stimulus_type' => AssessmentBundle::STIMULUS_PASSAGE,
            'passage' => '<p>Text</p>',
        ]);
        $lettersItem = AssessmentItem::factory()->create([
            'bundle_id' => $lettersBundle->id,
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_LETTERS,
            'prompt' => null,
            'answer' => ['word' => 'environment', 'shown_prefix' => 'envi'],
            'points' => 1,
        ]);

        $orderBundle = AssessmentBundle::factory()->create([
            'topic_id' => $this->topic->id,
            'catalog_key' => 'toefl_ibt.writing.build_a_sentence',
            'exam' => 'toefl_ibt',
            'section' => 'writing',
            'stimulus_type' => AssessmentBundle::STIMULUS_NONE,
        ]);
        $orderItem = AssessmentItem::factory()->create([
            'bundle_id' => $orderBundle->id,
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_ORDER,
            'prompt' => 'Build the reply.',
            'options' => ['I', 'had to', 'the doctor', 'visit', 'was'],
            'answer' => ['sequence' => ['I', 'had to', 'visit', 'the doctor']],
            'points' => 1,
        ]);

        $part->bundles()->attach($lettersBundle->id, ['position' => 1]);
        $part->bundles()->attach($orderBundle->id, ['position' => 2]);

        $attempt = AttemptService::begin($assessment, $student);
        AttemptService::enterPart($attempt, $part);
        AttemptService::saveAnswers($attempt, [
            $lettersItem->id => 'ENVIRONMENT',
            $orderItem->id => ['I', 'had to', 'visit', 'the doctor'],
        ]);

        [$submitted] = AttemptService::submit($attempt, 'student');

        $this->assertSame(2.0, (float) $submitted->total_points);
        $this->assertSame(2.0, (float) $submitted->max_points);
    }

    public function test_bundle_preview_renders_letters_order_segments_and_required_points(): void
    {
        $lettersBundle = AssessmentBundle::factory()->create([
            'topic_id' => $this->topic->id,
            'catalog_key' => 'toefl_ibt.reading.complete_the_words',
            'exam' => 'toefl_ibt',
            'section' => 'reading',
            'stimulus_type' => AssessmentBundle::STIMULUS_PASSAGE,
            'passage' => '<p>Paragraph text.</p>',
        ]);
        AssessmentItem::factory()->create([
            'bundle_id' => $lettersBundle->id,
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_LETTERS,
            'prompt' => null,
            'answer' => ['word' => 'environment', 'shown_prefix' => 'envi'],
        ]);

        $lettersHtml = (string) $this->asInstructor()
            ->get(route('instructor.assessment-bank.bundles.preview.show', $lettersBundle))
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('data-letters-prefix="envi"', $lettersHtml);
        $this->assertStringContainsString('data-letters-missing="7"', $lettersHtml);
        $this->assertStringNotContainsString('maxlength="1"', $lettersHtml);

        $orderBundle = AssessmentBundle::factory()->create([
            'topic_id' => $this->topic->id,
            'catalog_key' => 'toefl_ibt.writing.build_a_sentence',
            'exam' => 'toefl_ibt',
            'section' => 'writing',
            'stimulus_type' => AssessmentBundle::STIMULUS_NONE,
        ]);
        AssessmentItem::factory()->create([
            'bundle_id' => $orderBundle->id,
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_ORDER,
            'prompt' => 'Build the reply.',
            'options' => ['I', 'had to', 'the doctor', 'visit', 'was'],
            'answer' => ['sequence' => ['I', 'had to', 'visit', 'the doctor']],
        ]);

        $orderHtml = (string) $this->asInstructor()
            ->get(route('instructor.assessment-bank.bundles.preview.show', $orderBundle))
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('data-order-target', $orderHtml);
        $this->assertStringContainsString('data-answer data-chunk="had to"', $orderHtml);

        $emailBundle = AssessmentBundle::factory()->create([
            'topic_id' => $this->topic->id,
            'catalog_key' => 'toefl_ibt.writing.email',
            'exam' => 'toefl_ibt',
            'section' => 'writing',
            'stimulus_type' => AssessmentBundle::STIMULUS_NONE,
            'settings' => [
                'task_kind' => 'toefl_email',
                'required_points' => ['Point One', 'Point Two', 'Point Three'],
            ],
        ]);
        AssessmentItem::factory()->create([
            'bundle_id' => $emailBundle->id,
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_WRITING,
            'prompt' => '<p>Write an email.</p>',
            'answer' => [],
            'points' => 0,
        ]);

        $emailHtml = (string) $this->asInstructor()
            ->get(route('instructor.assessment-bank.bundles.preview.show', $emailBundle))
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('Poin yang harus dibahas:', $emailHtml);
        $this->assertStringContainsString('Point One', $emailHtml);
        $this->assertStringContainsString('Point Three', $emailHtml);
    }

    public function test_itp_level_1_conversion_enforces_reading_max_67_and_listening_max_68(): void
    {
        $course = Course::factory()->create(['instructor_id' => $this->instructor->id]);
        $module = Module::factory()->create(['course_id' => $course->id]);
        $assessment = Assessment::factory()->create(['profile_key' => 'toefl_itp_l1']);
        Lesson::factory()->create([
            'module_id' => $module->id,
            'lessonable_id' => $assessment->id,
            'lessonable_type' => Assessment::class,
        ]);

        $listeningPart = $assessment->parts()->create(['section' => 'listening', 'title' => 'Listening', 'position' => 1, 'time_limit_minutes' => 35]);
        $readingPart = $assessment->parts()->create(['section' => 'reading', 'title' => 'Reading', 'position' => 2, 'time_limit_minutes' => 55]);

        foreach ([[$listeningPart, 'listening', 'toefl_itp.listening.part_a'], [$readingPart, 'reading', 'toefl_itp.reading.reading']] as [$part, $sec, $key]) {
            $bundle = AssessmentBundle::factory()->create([
                'topic_id' => $this->topic->id,
                'catalog_key' => $key,
                'exam' => 'toefl_itp',
                'section' => $sec,
            ]);
            AssessmentItem::factory()->count(5)->create(['bundle_id' => $bundle->id, 'points' => 1]);
            $part->bundles()->attach($bundle->id, ['position' => 1]);
        }

        // Manage UI renders per-section max (67 for ITP L1 Reading, 68 for Listening)
        $manageHtml = $this->asInstructor()
            ->get(route('instructor.assessments.manage', $assessment))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('nilai 31-67', $manageHtml);
        $this->assertMatchesRegularExpression('/max="67"[^>]*name="conversion\[reading\]\[0\]\[value\]"/', $manageHtml);
        $this->assertMatchesRegularExpression('/max="68"[^>]*name="conversion\[listening\]\[0\]\[value\]"/', $manageHtml);

        // Reading 68 rejected (max 67 for ITP L1 Reading)
        $this->asInstructor()
            ->put(route('instructor.assessments.conversion.update', $assessment), [
                'conversion' => [
                    'listening' => [['min' => 0, 'max' => 5, 'value' => 68]],
                    'reading' => [['min' => 0, 'max' => 5, 'value' => 68]],
                ],
            ])
            ->assertSessionHasErrors('conversion.reading');

        // Listening 68 + Reading 67 accepted
        $this->asInstructor()
            ->put(route('instructor.assessments.conversion.update', $assessment), [
                'conversion' => [
                    'listening' => [['min' => 0, 'max' => 5, 'value' => 68]],
                    'reading' => [['min' => 0, 'max' => 5, 'value' => 67]],
                ],
            ])
            ->assertSessionHasNoErrors();
    }
}
