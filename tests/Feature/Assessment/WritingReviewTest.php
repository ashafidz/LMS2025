<?php

namespace Tests\Feature\Assessment;

use App\Jobs\EvaluateWriting;
use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\AssessmentPart;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\QuestionTopic;
use App\Models\User;
use App\Models\WritingEvaluation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WritingReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $otherInstructor;

    private User $student;

    private Course $course;

    private Assessment $assessment;

    private AssessmentItem $task1Item;

    private AssessmentItem $task2Item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->instructor = User::factory()->create();
        $this->instructor->assignRole('instructor');

        $this->otherInstructor = User::factory()->create();
        $this->otherInstructor->assignRole('instructor');

        $this->student = User::factory()->create();
        $this->student->assignRole('student');

        $this->course = Course::factory()->create(['instructor_id' => $this->instructor->id, 'status' => 'published']);
        $this->course->students()->attach($this->student->id, ['enrolled_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $assessmentOverrides
     */
    private function createAssessmentWithWriting(array $assessmentOverrides = [], bool $twoTasks = false): Assessment
    {
        $module = Module::factory()->create(['course_id' => $this->course->id]);
        $this->assessment = Assessment::factory()->create(array_merge([
            'title' => 'IELTS Writing Review Test',
            'profile_key' => 'ielts_academic',
            'kind' => Assessment::KIND_PRACTICE,
            'writing_visibility' => Assessment::WRITING_IMMEDIATE,
            'conversion' => [
                'listening' => [['min' => 0, 'max' => 10, 'value' => '6.0']],
                'reading' => [['min' => 0, 'max' => 10, 'value' => '7.0']],
            ],
        ], $assessmentOverrides));

        Lesson::factory()->create([
            'module_id' => $module->id,
            'title' => $this->assessment->title,
            'lessonable_type' => Assessment::class,
            'lessonable_id' => $this->assessment->id,
        ]);

        $topic = QuestionTopic::factory()->assessment()->create(['instructor_id' => $this->instructor->id]);
        $writingPart = AssessmentPart::create([
            'assessment_id' => $this->assessment->id,
            'section' => 'writing',
            'title' => 'Writing',
            'position' => 1,
            'time_limit_minutes' => 60,
        ]);

        $t1Bundle = AssessmentBundle::factory()->create([
            'topic_id' => $topic->id,
            'catalog_key' => 'ielts.writing.task1_academic',
            'exam' => 'ielts',
            'section' => 'writing',
            'title' => 'Writing Task 1',
            'stimulus_type' => 'none',
            'settings' => ['task_kind' => 'task1_academic', 'min_words' => 150],
        ]);
        $this->task1Item = AssessmentItem::factory()->create([
            'bundle_id' => $t1Bundle->id,
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_WRITING,
            'prompt' => '<p>Summarize the chart data.</p>',
            'answer' => [],
            'points' => 0,
        ]);
        $writingPart->bundles()->attach($t1Bundle->id, ['position' => 1]);

        if ($twoTasks) {
            $t2Bundle = AssessmentBundle::factory()->create([
                'topic_id' => $topic->id,
                'catalog_key' => 'ielts.writing.task2',
                'exam' => 'ielts',
                'section' => 'writing',
                'title' => 'Writing Task 2',
                'stimulus_type' => 'none',
                'settings' => ['task_kind' => 'task2', 'min_words' => 250],
            ]);
            $this->task2Item = AssessmentItem::factory()->create([
                'bundle_id' => $t2Bundle->id,
                'position' => 1,
                'mechanism' => AssessmentItem::MECHANISM_WRITING,
                'prompt' => '<p>Discuss both views on remote work.</p>',
                'answer' => [],
                'points' => 0,
            ]);
            $writingPart->bundles()->attach($t2Bundle->id, ['position' => 2]);
        }

        return $this->assessment;
    }

    /**
     * @return array{0: AssessmentAttempt, 1: AssessmentAnswer}
     */
    private function createSubmittedAnswer(
        ?User $student = null,
        ?AssessmentItem $item = null,
        string $essay = 'Nowadays, peoples believe that technology have changed education in many positive ways.',
        string $writingStatus = AssessmentAttempt::WRITING_AI_DONE,
    ): array {
        $student ??= $this->student;
        $item ??= $this->task1Item;

        $attempt = AssessmentAttempt::create([
            'assessment_id' => $this->assessment->id,
            'student_id' => $student->id,
            'status' => AssessmentAttempt::STATUS_SUBMITTED,
            'started_at' => now()->subHour(),
            'submitted_at' => now()->subMinutes(10),
            'submitted_by' => AssessmentAttempt::SUBMITTED_BY_STUDENT,
            'raw_scores' => [
                'listening' => ['points' => 8, 'max' => 10],
                'reading' => ['points' => 9, 'max' => 10],
            ],
            'estimated' => [
                'listening' => '6.0',
                'reading' => '7.0',
                'writing' => $writingStatus === AssessmentAttempt::WRITING_AI_DONE ? '5.5' : null,
                'overall' => $writingStatus === AssessmentAttempt::WRITING_AI_DONE ? '6.0' : null,
            ],
            'total_points' => 17,
            'max_points' => 20,
            'writing_status' => $writingStatus,
        ]);

        $answer = AssessmentAnswer::create([
            'attempt_id' => $attempt->id,
            'item_id' => $item->id,
            'response' => $essay,
            'points_awarded' => null,
            'max_points' => 0,
            'is_correct' => null,
        ]);

        return [$attempt, $answer];
    }

    public function test_other_instructor_gets_403_on_index_show_approve_and_retry_ai(): void
    {
        $this->createAssessmentWithWriting();
        [, $answer] = $this->createSubmittedAnswer();

        $this->actingAs($this->otherInstructor)
            ->get(route('instructor.assessments.writing.index', $this->assessment))
            ->assertForbidden();

        $this->actingAs($this->otherInstructor)
            ->get(route('instructor.assessments.writing.show', [$this->assessment, $answer]))
            ->assertForbidden();

        $this->actingAs($this->otherInstructor)
            ->post(route('instructor.assessments.writing.approve', [$this->assessment, $answer]), [
                'criteria' => ['TA' => 6, 'CC' => 6, 'LR' => 6, 'GRA' => 6],
                'feedback' => 'Nice',
            ])
            ->assertForbidden();

        $this->actingAs($this->otherInstructor)
            ->post(route('instructor.assessments.writing.retry_ai', [$this->assessment, $answer]))
            ->assertForbidden();
    }

    public function test_index_filters_answers_by_status_pending_ready_failed_and_approved(): void
    {
        $this->createAssessmentWithWriting();

        $sPending = User::factory()->create(['name' => 'Siswa Pending']);
        $sReady = User::factory()->create(['name' => 'Siswa Ready']);
        $sFailed = User::factory()->create(['name' => 'Siswa Failed']);
        $sApproved = User::factory()->create(['name' => 'Siswa Approved']);

        [, $aPending] = $this->createSubmittedAnswer($sPending, writingStatus: AssessmentAttempt::WRITING_PENDING);
        WritingEvaluation::create([
            'answer_id' => $aPending->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'status' => WritingEvaluation::STATUS_QUEUED,
            'word_count' => 160,
        ]);

        [, $aReady] = $this->createSubmittedAnswer($sReady, writingStatus: AssessmentAttempt::WRITING_AI_DONE);
        WritingEvaluation::create([
            'answer_id' => $aReady->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'status' => WritingEvaluation::STATUS_DONE,
            'criteria' => ['TA' => 6, 'CC' => 6, 'LR' => 5, 'GRA' => 5],
            'task_score' => 5.5,
            'word_count' => 170,
        ]);

        [, $aFailed] = $this->createSubmittedAnswer($sFailed, writingStatus: AssessmentAttempt::WRITING_FAILED);
        WritingEvaluation::create([
            'answer_id' => $aFailed->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'status' => WritingEvaluation::STATUS_FAILED,
            'error' => 'Provider timeout',
            'word_count' => 180,
        ]);

        [, $aApproved] = $this->createSubmittedAnswer($sApproved, writingStatus: AssessmentAttempt::WRITING_REVIEWED);
        WritingEvaluation::create([
            'answer_id' => $aApproved->id,
            'source' => WritingEvaluation::SOURCE_INSTRUCTOR,
            'status' => WritingEvaluation::STATUS_DONE,
            'criteria' => ['TA' => 7, 'CC' => 7, 'LR' => 7, 'GRA' => 7],
            'task_score' => 7.0,
            'word_count' => 190,
            'approved_by' => $this->instructor->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($this->instructor)
            ->get(route('instructor.assessments.writing.index', ['assessment' => $this->assessment, 'status' => 'pending']))
            ->assertOk()
            ->assertSee('Siswa Pending')
            ->assertDontSee('Siswa Ready')
            ->assertDontSee('Siswa Failed')
            ->assertDontSee('Siswa Approved');

        $this->actingAs($this->instructor)
            ->get(route('instructor.assessments.writing.index', ['assessment' => $this->assessment, 'status' => 'ready']))
            ->assertOk()
            ->assertSee('Siswa Ready')
            ->assertDontSee('Siswa Pending');

        $this->actingAs($this->instructor)
            ->get(route('instructor.assessments.writing.index', ['assessment' => $this->assessment, 'status' => 'failed']))
            ->assertOk()
            ->assertSee('Siswa Failed')
            ->assertDontSee('Siswa Ready');

        $this->actingAs($this->instructor)
            ->get(route('instructor.assessments.writing.index', ['assessment' => $this->assessment, 'status' => 'approved']))
            ->assertOk()
            ->assertSee('Siswa Approved')
            ->assertDontSee('Siswa Failed');
    }

    public function test_show_renders_two_column_review_with_highlighted_essay_ai_scores_and_metadata(): void
    {
        $this->createAssessmentWithWriting();
        [, $answer] = $this->createSubmittedAnswer();

        WritingEvaluation::create([
            'answer_id' => $answer->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'status' => WritingEvaluation::STATUS_DONE,
            'provider' => 'nvidia',
            'model' => 'nvidia/nemotron-3-ultra-550b-a55b',
            'rubric_version' => 'v1',
            'prompt_version' => 'v1',
            'criteria' => ['TA' => 6, 'CC' => 6, 'LR' => 5, 'GRA' => 5],
            'task_score' => 5.5,
            'feedback' => 'Paragraf pembuka cukup jelas, perbaiki tata bahasa.',
            'corrections' => [
                ['quote' => 'peoples', 'suggestion' => 'people', 'note' => 'Kata benda jamak tidak perlu s.'],
            ],
            'word_count' => 12,
        ]);

        $this->actingAs($this->instructor)
            ->get(route('instructor.assessments.writing.show', [$this->assessment, $answer]))
            ->assertOk()
            ->assertSee('rs-wr-mark', false)
            ->assertSee('peoples')
            ->assertSee('people')
            ->assertSee('nvidia/nemotron-3-ultra-550b-a55b')
            ->assertSee('rubrik v1')
            ->assertSee('prompt v1')
            ->assertSee('Paragraf pembuka cukup jelas, perbaiki tata bahasa.')
            ->assertSee('kurang dari 150 kata')
            ->assertSee('Nilai ulang AI')
            ->assertSee('Setujui');
    }

    public function test_approve_saves_instructor_evaluation_preserves_ai_and_updates_attempt_status_and_estimated(): void
    {
        $this->createAssessmentWithWriting([], twoTasks: true);
        [$attempt, $answer1] = $this->createSubmittedAnswer(item: $this->task1Item, writingStatus: AssessmentAttempt::WRITING_AI_DONE);

        $answer2 = AssessmentAnswer::create([
            'attempt_id' => $attempt->id,
            'item_id' => $this->task2Item->id,
            'response' => 'Remote work brings flexibility for employees and reduces commuting stress.',
            'points_awarded' => null,
            'max_points' => 0,
            'is_correct' => null,
        ]);

        $ai1 = WritingEvaluation::create([
            'answer_id' => $answer1->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'status' => WritingEvaluation::STATUS_DONE,
            'criteria' => ['TA' => 5, 'CC' => 5, 'LR' => 5, 'GRA' => 5],
            'task_score' => 5.0,
            'feedback' => 'AI feedback task 1',
            'corrections' => [['quote' => 'peoples', 'suggestion' => 'people', 'note' => 'Plural']],
            'word_count' => 160,
        ]);

        $ai2 = WritingEvaluation::create([
            'answer_id' => $answer2->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'status' => WritingEvaluation::STATUS_DONE,
            'criteria' => ['TR' => 6, 'CC' => 6, 'LR' => 6, 'GRA' => 6],
            'task_score' => 6.0,
            'feedback' => 'AI feedback task 2',
            'corrections' => [],
            'word_count' => 260,
        ]);

        // Setujui Task 1 saja -> attempt masih ai_done (belum semua disetujui)
        $this->actingAs($this->instructor)
            ->post(route('instructor.assessments.writing.approve', [$this->assessment, $answer1]), [
                'criteria' => ['TA' => 7, 'CC' => 6, 'LR' => 6, 'GRA' => 6], // avg 6.25 -> 6.5
                'feedback' => 'Instructor feedback task 1',
            ])
            ->assertRedirect(route('instructor.assessments.writing.show', [$this->assessment, $answer1]));

        $attempt->refresh();
        $this->assertSame(AssessmentAttempt::WRITING_AI_DONE, $attempt->writing_status);

        // Nilai AI tetap tersimpan utuh
        $this->assertDatabaseHas('writing_evaluations', [
            'id' => $ai1->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'task_score' => 5.0,
            'feedback' => 'AI feedback task 1',
        ]);

        $inst1 = WritingEvaluation::where('answer_id', $answer1->id)
            ->where('source', WritingEvaluation::SOURCE_INSTRUCTOR)
            ->first();
        $this->assertNotNull($inst1);
        $this->assertSame(6.5, (float) $inst1->task_score);
        $this->assertSame($this->instructor->id, $inst1->approved_by);
        $this->assertNotNull($inst1->approved_at);

        // Setujui Task 2 -> semua writing disetujui -> writing_status = reviewed, estimated dihitung ulang
        // Task 1 = 6.5, Task 2 = 8.0 -> Writing = (6.5 + 2*8.0)/3 = 7.5
        // Overall = avg(6.0, 7.0, 7.5) = 6.833 -> 7.0
        $this->actingAs($this->instructor)
            ->post(route('instructor.assessments.writing.approve', [$this->assessment, $answer2]), [
                'criteria' => ['TR' => 8, 'CC' => 8, 'LR' => 8, 'GRA' => 8],
                'feedback' => 'Instructor feedback task 2',
            ])
            ->assertRedirect(route('instructor.assessments.writing.show', [$this->assessment, $answer2]));

        $attempt->refresh();
        $this->assertSame(AssessmentAttempt::WRITING_REVIEWED, $attempt->writing_status);
        $this->assertSame('7.5', $attempt->estimated['writing']);
        $this->assertSame('7.0', $attempt->estimated['overall']);

        // AI Task 2 tetap tersimpan
        $this->assertDatabaseHas('writing_evaluations', [
            'id' => $ai2->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'task_score' => 6.0,
        ]);
    }

    public function test_manual_grading_works_for_failed_ai_answer_without_ai_scores(): void
    {
        $this->createAssessmentWithWriting();
        [$attempt, $answer] = $this->createSubmittedAnswer(writingStatus: AssessmentAttempt::WRITING_FAILED);

        WritingEvaluation::create([
            'answer_id' => $answer->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'status' => WritingEvaluation::STATUS_FAILED,
            'error' => 'HTTP 503 upstream',
            'tries' => 3,
            'word_count' => 165,
        ]);

        $this->actingAs($this->instructor)
            ->get(route('instructor.assessments.writing.show', [$this->assessment, $answer]))
            ->assertOk()
            ->assertSee('Penilaian AI gagal')
            ->assertDontSee('HTTP 503 upstream');

        $this->actingAs($this->instructor)
            ->post(route('instructor.assessments.writing.approve', [$this->assessment, $answer]), [
                'criteria' => ['TA' => 7, 'CC' => 7, 'LR' => 6, 'GRA' => 6], // 6.5
                'feedback' => 'Dinilai manual oleh instructor.',
            ])
            ->assertRedirect(route('instructor.assessments.writing.show', [$this->assessment, $answer]));

        $attempt->refresh();
        $this->assertSame(AssessmentAttempt::WRITING_REVIEWED, $attempt->writing_status);
        $this->assertSame('6.5', $attempt->estimated['writing']);
        $this->assertSame('6.5', $attempt->estimated['overall']);

        $this->assertDatabaseHas('writing_evaluations', [
            'answer_id' => $answer->id,
            'source' => WritingEvaluation::SOURCE_INSTRUCTOR,
            'status' => WritingEvaluation::STATUS_DONE,
            'task_score' => 6.5,
            'approved_by' => $this->instructor->id,
        ]);
    }

    public function test_retry_ai_requeues_job_and_is_throttled(): void
    {
        Queue::fake([EvaluateWriting::class]);

        $this->createAssessmentWithWriting();
        [$attempt, $answer] = $this->createSubmittedAnswer(writingStatus: AssessmentAttempt::WRITING_FAILED);

        WritingEvaluation::create([
            'answer_id' => $answer->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'status' => WritingEvaluation::STATUS_FAILED,
            'tries' => 3,
            'error' => 'Timeout',
            'word_count' => 160,
        ]);

        $this->actingAs($this->instructor)
            ->post(route('instructor.assessments.writing.retry_ai', [$this->assessment, $answer]))
            ->assertRedirect(route('instructor.assessments.writing.show', [$this->assessment, $answer]));

        Queue::assertPushedOn('ai', EvaluateWriting::class, fn (EvaluateWriting $job) => $job->answerId === $answer->id);
        $this->assertSame(AssessmentAttempt::WRITING_PENDING, $attempt->fresh()->writing_status);
        $this->assertDatabaseHas('writing_evaluations', [
            'answer_id' => $answer->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'status' => WritingEvaluation::STATUS_QUEUED,
            'tries' => 0,
            'error' => null,
        ]);

        // Throttle: 15 requests/minute; 1 already sent, send 14 more then 16th should be 429
        for ($i = 0; $i < 14; $i++) {
            $this->actingAs($this->instructor)
                ->post(route('instructor.assessments.writing.retry_ai', [$this->assessment, $answer]))
                ->assertRedirect();
        }

        $this->actingAs($this->instructor)
            ->post(route('instructor.assessments.writing.retry_ai', [$this->assessment, $answer]))
            ->assertStatus(429);
    }

    public function test_student_result_with_immediate_visibility_shows_ai_draft_then_instructor_score(): void
    {
        $this->createAssessmentWithWriting([
            'kind' => Assessment::KIND_PRACTICE,
            'writing_visibility' => Assessment::WRITING_IMMEDIATE,
        ]);
        [$attempt, $answer] = $this->createSubmittedAnswer(writingStatus: AssessmentAttempt::WRITING_AI_DONE);

        WritingEvaluation::create([
            'answer_id' => $answer->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'status' => WritingEvaluation::STATUS_DONE,
            'criteria' => ['TA' => 6, 'CC' => 6, 'LR' => 5, 'GRA' => 5],
            'task_score' => 5.5,
            'feedback' => 'Draf umpan balik AI untuk siswa.',
            'corrections' => [
                ['quote' => 'peoples', 'suggestion' => 'people', 'note' => 'Plural tidak perlu s'],
            ],
            'word_count' => 160,
        ]);

        // Sebelum disetujui: tampil nilai AI berlabel "Draf AI, belum dicek instructor"
        $this->actingAs($this->student)
            ->get(route('student.assessment.result', $attempt))
            ->assertOk()
            ->assertSee('Draf AI, belum dicek instructor')
            ->assertSee('Draf umpan balik AI untuk siswa.')
            ->assertSee('Task Achievement (TA)')
            ->assertSee('peoples')
            ->assertSee('people')
            ->assertSee('5.5');

        // Setelah disetujui instructor: berganti nilai instructor tanpa label draf AI
        $this->actingAs($this->instructor)
            ->post(route('instructor.assessments.writing.approve', [$this->assessment, $answer]), [
                'criteria' => ['TA' => 7, 'CC' => 7, 'LR' => 7, 'GRA' => 7],
                'feedback' => 'Umpan balik final dari instructor.',
            ])
            ->assertRedirect();

        $this->actingAs($this->student)
            ->get(route('student.assessment.result', $attempt))
            ->assertOk()
            ->assertSee('Disetujui instructor')
            ->assertSee('Umpan balik final dari instructor.')
            ->assertSee('7.0')
            ->assertDontSee('Draf AI, belum dicek instructor')
            ->assertDontSee('Draf umpan balik AI untuk siswa.');
    }

    public function test_student_result_with_after_review_visibility_hides_ai_until_approved(): void
    {
        $this->createAssessmentWithWriting([
            'kind' => Assessment::KIND_EXAM,
            'writing_visibility' => Assessment::WRITING_AFTER_REVIEW,
        ]);
        [$attempt, $answer] = $this->createSubmittedAnswer(writingStatus: AssessmentAttempt::WRITING_AI_DONE);

        WritingEvaluation::create([
            'answer_id' => $answer->id,
            'source' => WritingEvaluation::SOURCE_AI,
            'status' => WritingEvaluation::STATUS_DONE,
            'criteria' => ['TA' => 6, 'CC' => 6, 'LR' => 5, 'GRA' => 5],
            'task_score' => 5.5,
            'feedback' => 'Rahasia draf AI belum boleh tampil.',
            'corrections' => [
                ['quote' => 'peoples', 'suggestion' => 'people', 'note' => 'Rahasia koreksi AI'],
            ],
            'word_count' => 160,
        ]);

        // Sebelum disetujui: tampil "Sedang dinilai", sembunyikan nilai/feedback/koreksi AI & estimasi writing/overall
        $resBefore = $this->actingAs($this->student)
            ->get(route('student.assessment.result', $attempt))
            ->assertOk()
            ->assertSee('Sedang dinilai')
            ->assertDontSee('Draf AI, belum dicek instructor')
            ->assertDontSee('Rahasia draf AI belum boleh tampil.')
            ->assertDontSee('Rahasia koreksi AI');

        preg_match('/<script type="application\/json" id="assessment-result-data">(.*?)<\/script>/s', $resBefore->getContent(), $m);
        $this->assertNotEmpty($m[1] ?? '');
        $jsonBefore = json_decode($m[1], true);
        $this->assertSame(AssessmentAttempt::WRITING_PENDING, $jsonBefore['writing_status']);
        $this->assertNull($jsonBefore['estimated']['writing']);
        $this->assertNull($jsonBefore['estimated']['overall']);

        // Setelah disetujui instructor: tampil nilai instructor, feedback, dan koreksi
        $this->actingAs($this->instructor)
            ->post(route('instructor.assessments.writing.approve', [$this->assessment, $answer]), [
                'criteria' => ['TA' => 7, 'CC' => 7, 'LR' => 6, 'GRA' => 6], // 6.5
                'feedback' => 'Umpan balik resmi instructor.',
            ])
            ->assertRedirect();

        $this->actingAs($this->student)
            ->get(route('student.assessment.result', $attempt))
            ->assertOk()
            ->assertSee('Disetujui instructor')
            ->assertSee('Umpan balik resmi instructor.')
            ->assertSee('Task Achievement (TA)')
            ->assertSee('6.5')
            ->assertSee('Rahasia koreksi AI');
    }

    public function test_approve_validates_criteria_bounds_and_required_keys(): void
    {
        $this->createAssessmentWithWriting();
        [, $answer] = $this->createSubmittedAnswer();

        $this->actingAs($this->instructor)
            ->post(route('instructor.assessments.writing.approve', [$this->assessment, $answer]), [
                'criteria' => ['TA' => 10, 'CC' => 6, 'LR' => 6], // TA > 9, GRA missing
            ])
            ->assertSessionHasErrors(['criteria.TA', 'criteria.GRA']);
    }
}
