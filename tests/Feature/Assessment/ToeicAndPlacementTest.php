<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\QuestionTopic;
use App\Models\User;
use App\Services\Assessment\AttemptService;
use App\Services\Assessment\Profiles;
use App\Services\Assessment\ScoreEstimator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ToeicAndPlacementTest extends TestCase
{
    use AttemptFixtures, RefreshDatabase;

    public function test_toeic_profile_creates_two_parts_without_writing_via_lesson_store(): void
    {
        [$instructor, , $course] = $this->setupCourse();
        $module = $course->modules()->create(['title' => 'TOEIC Module', 'order' => 1]);

        $this->actingAs($instructor)
            ->post(route('instructor.modules.lessons.store', $module), [
                'lesson_type' => 'assessment',
                'title' => 'TOEIC Mock Test',
                'profile_key' => 'toeic_lr',
                'kind' => Assessment::KIND_EXAM,
                'reveal_answers' => 1,
                'tab_detection' => 0,
            ])
            ->assertRedirect();

        $assessment = Assessment::firstOrFail();
        $this->assertSame('toeic_lr', $assessment->profile_key);
        $this->assertSame(
            [
                ['listening', 'Listening', 45],
                ['reading', 'Reading', 75],
            ],
            $assessment->parts()->get()->map(fn ($p) => [$p->section, $p->title, $p->time_limit_minutes])->all(),
        );
    }

    public function test_toeic_audio_only_options_hidden_on_take_and_rendered_on_result(): void
    {
        [$instructor, $student, $course] = $this->setupCourse();
        $topic = QuestionTopic::factory()->assessment()->create(['instructor_id' => $instructor->id]);

        // Create Part 1 (4 options) & Part 2 (3 options) via bundle store so options_audio_only is persisted.
        $this->actingAs($instructor)
            ->post(route('instructor.assessment-bank.bundles.store', $topic), [
                'exam' => 'toeic',
                'section' => 'listening',
                'catalog_key' => 'toeic.listening.photographs',
                'title' => 'Part 1 Photo',
                'items' => [[
                    'prompt' => '',
                    'options' => [
                        'SECRET_OPT_A_MAN_WALKING',
                        'SECRET_OPT_B_WOMAN_READING',
                        'SECRET_OPT_C_CAR_PARKED',
                        'SECRET_OPT_D_TRAIN_ARRIVING',
                    ],
                    'correct' => 'B',
                    'explanation' => 'The woman is reading a book.',
                ]],
            ])
            ->assertRedirect();

        $this->actingAs($instructor)
            ->post(route('instructor.assessment-bank.bundles.store', $topic), [
                'exam' => 'toeic',
                'section' => 'listening',
                'catalog_key' => 'toeic.listening.question_response',
                'title' => 'Part 2 Q-R',
                'items' => [[
                    'prompt' => '',
                    'options' => [
                        'SECRET_QR_A_AT_NOON',
                        'SECRET_QR_B_IN_THE_HALL',
                        'SECRET_QR_C_YES_I_DID',
                    ],
                    'correct' => 'A',
                    'explanation' => 'Answers a "When" question.',
                ]],
            ])
            ->assertRedirect();

        $bundles = AssessmentBundle::orderBy('id')->get();
        $this->assertCount(2, $bundles);
        $this->assertTrue((bool) ($bundles[0]->settings['options_audio_only'] ?? false));
        $this->assertTrue((bool) ($bundles[1]->settings['options_audio_only'] ?? false));

        $assessment = $this->createAssessmentInCourse($course, [
            'profile_key' => 'toeic_lr',
            'kind' => Assessment::KIND_PRACTICE,
            'reveal_answers' => true,
        ]);
        $listeningPart = $assessment->parts()->create([
            'section' => 'listening',
            'title' => 'Listening',
            'position' => 1,
            'time_limit_minutes' => 45,
        ]);
        $listeningPart->bundles()->attach([
            $bundles[0]->id => ['position' => 1],
            $bundles[1]->id => ['position' => 2],
        ]);

        $attempt = AttemptService::begin($assessment, $student);
        $takeHtml = $this->actingAs($student)
            ->get(route('student.assessment.take', $attempt))
            ->assertOk()
            ->getContent();

        // Take page must show letter buttons, and MUST NOT leak option text anywhere (HTML or JSON).
        $this->assertStringContainsString('rs-at__audio-choices', $takeHtml);
        $this->assertStringNotContainsString('SECRET_OPT_A_MAN_WALKING', $takeHtml);
        $this->assertStringNotContainsString('SECRET_OPT_B_WOMAN_READING', $takeHtml);
        $this->assertStringNotContainsString('SECRET_QR_A_AT_NOON', $takeHtml);
        $this->assertStringNotContainsString('SECRET_QR_C_YES_I_DID', $takeHtml);

        AttemptService::enterPart($attempt, $listeningPart);
        $item1 = $bundles[0]->items()->firstOrFail();
        $item2 = $bundles[1]->items()->firstOrFail();
        AttemptService::saveAnswers($attempt, [$item1->id => 'B', $item2->id => 'A']);
        AttemptService::submit($attempt, AssessmentAttempt::SUBMITTED_BY_STUDENT);

        // Result page (reveal_answers=true) MUST render the option texts for review.
        $this->actingAs($student)
            ->get(route('student.assessment.result', $attempt))
            ->assertOk()
            ->assertSee('SECRET_OPT_A_MAN_WALKING')
            ->assertSee('SECRET_OPT_B_WOMAN_READING')
            ->assertSee('SECRET_QR_A_AT_NOON')
            ->assertSee('SECRET_QR_C_YES_I_DID')
            ->assertSee('The woman is reading a book.');
    }

    public function test_toeic_sum_overall_score_is_computed_on_submit(): void
    {
        [, $student, $course] = $this->setupCourse();
        $assessment = $this->createAssessmentInCourse($course, [
            'profile_key' => 'toeic_lr',
            'kind' => Assessment::KIND_PRACTICE,
            'conversion' => [
                'listening' => [
                    ['min' => 0, 'max' => 0, 'value' => '100'],
                    ['min' => 1, 'max' => 1, 'value' => '450'],
                ],
                'reading' => [
                    ['min' => 0, 'max' => 0, 'value' => '100'],
                    ['min' => 1, 'max' => 1, 'value' => '420'],
                ],
            ],
        ]);
        $lPart = $assessment->parts()->create(['section' => 'listening', 'title' => 'Listening', 'position' => 1, 'time_limit_minutes' => 45]);
        $rPart = $assessment->parts()->create(['section' => 'reading', 'title' => 'Reading', 'position' => 2, 'time_limit_minutes' => 75]);
        $lItem = $this->attachChoiceItem($lPart, 'toeic', 'listening', 'B');
        $rItem = $this->attachChoiceItem($rPart, 'toeic', 'reading', 'C');

        $attempt = AttemptService::begin($assessment, $student);
        AttemptService::enterPart($attempt, $lPart);
        AttemptService::saveAnswers($attempt, [$lItem->id => 'B']);
        AttemptService::enterPart($attempt, $rPart);
        AttemptService::saveAnswers($attempt, [$rItem->id => 'C']);
        [$submitted] = AttemptService::submit($attempt, AssessmentAttempt::SUBMITTED_BY_STUDENT);

        $this->assertSame('450', $submitted->estimated['listening']);
        $this->assertSame('420', $submitted->estimated['reading']);
        $this->assertSame('870', $submitted->estimated['overall']);
    }

    public function test_placement_lesson_forces_unlimited_attempts_immediate_writing_and_uses_form_minutes(): void
    {
        [$instructor, , $course] = $this->setupCourse();
        $module = $course->modules()->create(['title' => 'Placement Module', 'order' => 1]);

        $this->actingAs($instructor)
            ->post(route('instructor.modules.lessons.store', $module), [
                'lesson_type' => 'assessment',
                'title' => 'TOEIC Tes Awal',
                'profile_key' => 'toeic_lr',
                'kind' => Assessment::KIND_PLACEMENT,
                'max_attempts' => 2,
                'part_minutes' => ['listening' => 10, 'reading' => 15],
                'reveal_answers' => 1,
                'tab_detection' => 0,
            ])
            ->assertRedirect()
            ->assertSessionMissing('warning');

        $assessment = Assessment::firstOrFail();
        $this->assertSame(Assessment::KIND_PLACEMENT, $assessment->kind);
        $this->assertNull($assessment->max_attempts);
        $this->assertSame(Assessment::WRITING_IMMEDIATE, $assessment->writing_visibility);
        // TOEIC placement has no writing part and uses form minutes (10 & 15, not 45 & 75).
        $this->assertSame(
            [
                ['listening', 10],
                ['reading', 15],
            ],
            $assessment->parts()->get()->map(fn ($p) => [$p->section, $p->time_limit_minutes])->all(),
        );
    }

    public function test_placement_ignores_max_attempts_even_if_set_in_database(): void
    {
        [, $student, $course] = $this->setupCourse();
        $assessment = $this->createAssessmentInCourse($course, [
            'profile_key' => 'toeic_lr',
            'kind' => Assessment::KIND_PLACEMENT,
            'max_attempts' => 1,
        ]);
        $part = $assessment->parts()->create(['section' => 'reading', 'title' => 'Reading', 'position' => 1, 'time_limit_minutes' => 15]);
        $this->attachChoiceItem($part, 'toeic', 'reading', 'A');

        $first = AttemptService::begin($assessment, $student);
        AttemptService::submit($first, AssessmentAttempt::SUBMITTED_BY_STUDENT);

        $second = AttemptService::begin($assessment, $student);
        $this->assertNotSame($first->id, $second->id);
    }

    public function test_placement_duration_outside_20_to_30_minutes_warns_without_blocking(): void
    {
        [$instructor, , $course] = $this->setupCourse();
        $module = $course->modules()->create(['title' => 'Placement Warning', 'order' => 1]);

        $this->actingAs($instructor)
            ->post(route('instructor.modules.lessons.store', $module), [
                'lesson_type' => 'assessment',
                'title' => 'IELTS Tes Awal Singkat',
                'profile_key' => 'ielts_academic',
                'kind' => Assessment::KIND_PLACEMENT,
                'part_minutes' => ['listening' => 5, 'reading' => 5, 'writing' => 5],
                'reveal_answers' => 0,
                'tab_detection' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $assessment = Assessment::firstOrFail();
        $this->actingAs($instructor)
            ->get(route('instructor.assessments.manage', $assessment))
            ->assertOk()
            ->assertSee('Total durasi Tes Awal saat ini 15 menit');
    }

    public function test_placement_allows_unlimited_attempts_and_percent_conversion_with_rough_label(): void
    {
        [$instructor, $student, $course] = $this->setupCourse();
        $assessment = $this->createAssessmentInCourse($course, [
            'profile_key' => 'toeic_lr',
            'kind' => Assessment::KIND_PLACEMENT,
            'max_attempts' => null,
            'reveal_answers' => false,
        ]);
        $lPart = $assessment->parts()->create(['section' => 'listening', 'title' => 'Listening', 'position' => 1, 'time_limit_minutes' => 10]);
        $rPart = $assessment->parts()->create(['section' => 'reading', 'title' => 'Reading', 'position' => 2, 'time_limit_minutes' => 15]);
        $lItem1 = $this->attachChoiceItem($lPart, 'toeic', 'listening', 'A');
        $lItem2 = $this->attachChoiceItem($lPart, 'toeic', 'listening', 'B');
        $rItem1 = $this->attachChoiceItem($rPart, 'toeic', 'reading', 'C');
        $rItem2 = $this->attachChoiceItem($rPart, 'toeic', 'reading', 'D');

        // Save percent-mode conversion table via controller (0-100% even though raw max is 2).
        $this->actingAs($instructor)
            ->put(route('instructor.assessments.conversion.update', $assessment), [
                'conversion' => [
                    'listening' => [
                        ['min' => 0, 'max' => 49, 'value' => 150],
                        ['min' => 50, 'max' => 100, 'value' => 400],
                    ],
                    'reading' => [
                        ['min' => 0, 'max' => 49, 'value' => 150],
                        ['min' => 50, 'max' => 100, 'value' => 350],
                    ],
                ],
            ])
            ->assertRedirect();

        $assessment->refresh();
        $this->assertSame(ScoreEstimator::MODE_PERCENT, $assessment->conversion['listening']['mode'] ?? null);
        $this->assertSame(ScoreEstimator::MODE_PERCENT, $assessment->conversion['reading']['mode'] ?? null);

        // Student takes 3 attempts (unlimited).
        $attemptIds = [];
        for ($i = 1; $i <= 3; $i++) {
            $attempt = AttemptService::begin($assessment, $student);
            AttemptService::enterPart($attempt, $lPart);
            AttemptService::saveAnswers($attempt, [
                $lItem1->id => $i === 1 ? 'D' : 'A',
                $lItem2->id => $i >= 3 ? 'B' : 'A',
            ]);
            AttemptService::enterPart($attempt, $rPart);
            AttemptService::saveAnswers($attempt, [
                $rItem1->id => $i >= 2 ? 'C' : 'A',
                $rItem2->id => $i >= 3 ? 'D' : 'A',
            ]);
            [$submitted] = AttemptService::submit($attempt, AssessmentAttempt::SUBMITTED_BY_STUDENT);
            $submitted->update(['submitted_at' => now()->subDays(4 - $i)]);
            $attemptIds[] = $submitted->id;
        }

        $first = AssessmentAttempt::findOrFail($attemptIds[0]);
        $third = AssessmentAttempt::findOrFail($attemptIds[2]);

        // Attempt 1: 0/2 (0%) -> 150, 0/2 (0%) -> 150, overall = 300.
        $this->assertSame('300', $first->estimated['overall']);
        // Attempt 3: 2/2 (100%) -> 400, 2/2 (100%) -> 350, overall = 750.
        $this->assertSame('750', $third->estimated['overall']);

        // Student result page shows rough estimate label, chronological history, and Chart.js 4.6.2.
        $resultResponse = $this->actingAs($student)
            ->get(route('student.assessment.result', $third))
            ->assertOk()
            ->assertSee('Perkiraan kasar (tes awal)')
            ->assertSee('Riwayat Tes Awal')
            ->assertSee('chart.js@4.6.2')
            ->assertSee('assessment-placement-chart.js');

        // Chronological order: 300 appears before 750 in history table.
        $resultResponse->assertSeeInOrder(['id="placement-history"', '300', '750'], false);

        // Instructor recap shows "Skor Awal" (300) and "Skor Terakhir" (750).
        $this->actingAs($instructor)
            ->get(route('instructor.assessments.results.index', $assessment))
            ->assertOk()
            ->assertSee('Skor Awal')
            ->assertSee('Skor Terakhir')
            ->assertSeeInOrder(['300', '750']);
    }

    public function test_switching_kind_to_and_from_placement_clears_conversion_table(): void
    {
        [$instructor, , $course] = $this->setupCourse();
        $assessment = $this->createAssessmentInCourse($course, [
            'profile_key' => 'toeic_lr',
            'kind' => Assessment::KIND_PRACTICE,
            'conversion' => [
                'listening' => [['min' => 0, 'max' => 100, 'value' => '495']],
            ],
        ]);
        Profiles::makeParts($assessment);
        $lesson = $assessment->lesson;

        $this->actingAs($instructor)
            ->put(route('instructor.lessons.update', $lesson), [
                'title' => 'Now Placement',
                'profile_key' => 'toeic_lr',
                'kind' => Assessment::KIND_PLACEMENT,
                'part_minutes' => ['listening' => 10, 'reading' => 15],
                'reveal_answers' => 1,
                'tab_detection' => 0,
            ])
            ->assertRedirect();

        $assessment->refresh();
        $this->assertSame(Assessment::KIND_PLACEMENT, $assessment->kind);
        $this->assertNull($assessment->conversion);

        $assessment->update([
            'conversion' => [
                'listening' => [
                    'mode' => 'percent',
                    'rows' => [['min' => 0, 'max' => 100, 'value' => '495']],
                ],
            ],
        ]);

        $this->actingAs($instructor)
            ->put(route('instructor.lessons.update', $lesson), [
                'title' => 'Back to Practice',
                'profile_key' => 'toeic_lr',
                'kind' => Assessment::KIND_PRACTICE,
                'reveal_answers' => 1,
                'tab_detection' => 0,
            ])
            ->assertRedirect();

        $assessment->refresh();
        $this->assertSame(Assessment::KIND_PRACTICE, $assessment->kind);
        $this->assertNull($assessment->conversion);
    }

    /**
     * @return array{0: User, 1: User, 2: Course}
     */
    private function setupCourse(): array
    {
        $instructor = $this->makeInstructor();
        $student = $this->makeStudent();
        $course = Course::factory()->create(['instructor_id' => $instructor->id]);
        $this->enroll($student, $course);

        return [$instructor, $student, $course];
    }

    private function createAssessmentInCourse(Course $course, array $attributes = []): Assessment
    {
        $module = Module::factory()->create(['course_id' => $course->id, 'points_required' => 0]);
        $assessment = Assessment::factory()->create($attributes);
        Lesson::factory()->create([
            'module_id' => $module->id,
            'lessonable_id' => $assessment->id,
            'lessonable_type' => Assessment::class,
        ]);

        return $assessment;
    }

    private function attachChoiceItem($part, string $exam, string $section, string $correct): AssessmentItem
    {
        $topic = QuestionTopic::factory()->assessment()->create();
        $bundle = AssessmentBundle::create([
            'topic_id' => $topic->id,
            'catalog_key' => $exam === 'toeic' && $section === 'reading'
                ? 'toeic.reading.incomplete_sentences'
                : 'toeic.listening.conversations',
            'exam' => $exam,
            'section' => $section,
            'title' => 'Bundle '.$section.' '.uniqid(),
            'stimulus_type' => AssessmentBundle::STIMULUS_NONE,
            'settings' => [],
        ]);
        $item = $bundle->items()->create([
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_CHOICE,
            'prompt' => '<p>Question?</p>',
            'options' => [
                ['letter' => 'A', 'text' => 'Opt A'],
                ['letter' => 'B', 'text' => 'Opt B'],
                ['letter' => 'C', 'text' => 'Opt C'],
                ['letter' => 'D', 'text' => 'Opt D'],
            ],
            'answer' => ['correct' => $correct],
            'points' => 1,
        ]);
        $position = $part->bundles()->count() + 1;
        $part->bundles()->attach($bundle->id, ['position' => $position]);

        return $item;
    }
}
