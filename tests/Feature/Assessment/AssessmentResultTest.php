<?php

namespace Tests\Feature\Assessment;

use App\Exports\AssessmentResultsExport;
use App\Jobs\RegradeAssessmentAttempts;
use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Services\Assessment\AttemptScoreRecalculator;
use App\Services\Assessment\AttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class AssessmentResultTest extends TestCase
{
    use AttemptFixtures;
    use RefreshDatabase;

    private function asInstructor(?\App\Models\User $user = null): static
    {
        return $this->actingAs($user ?? $this->instructor)->withSession(['active_role' => 'instructor']);
    }

    private function submitWithAnswers(\App\Models\User $student, array $answers, array $parts = ['listening', 'reading']): AssessmentAttempt
    {
        $attempt = $this->beginAttempt($student);
        foreach ($parts as $partKey) {
            $this->asStudent($student)
                ->post(route('student.assessment.part.enter', [$attempt, $this->parts[$partKey]]))
                ->assertOk();
        }
        AttemptService::saveAnswers($attempt->fresh(), $answers);
        [$submitted] = AttemptService::submit($attempt->fresh(), AssessmentAttempt::SUBMITTED_BY_STUDENT);

        return $submitted;
    }

    public function test_recalculate_attempt_uses_override_points_and_updates_estimated(): void
    {
        $this->makeAssessment([
            'conversion' => [
                'listening' => [['min' => 0, 'max' => 1, 'value' => '4.0'], ['min' => 2, 'max' => 2, 'value' => '7.0']],
                'reading' => [['min' => 0, 'max' => 0, 'value' => '4.0'], ['min' => 1, 'max' => 2, 'value' => '6.0'], ['min' => 3, 'max' => 3, 'value' => '8.0']],
            ],
        ]);

        $attempt = $this->submitWithAnswers($this->student, [
            $this->items['L1']->id => 'B',
            $this->items['L2']->id => 'C',
            $this->items['R1']->id => 'bookshop',
            $this->items['R2']->id => ['A', 'C'],
        ]);

        $this->assertEquals(2.0, $attempt->raw_scores['reading']['points']);
        $this->assertSame('6.0', $attempt->estimated['reading']);

        $fillAnswer = $attempt->answers()->where('item_id', $this->items['R1']->id)->firstOrFail();
        $fillAnswer->update([
            'override_points' => 1.0,
            'override_by' => $this->instructor->id,
            'override_note' => 'Sinonim diterima',
        ]);

        $updated = AttemptScoreRecalculator::recalculateAttempt($attempt);

        $this->assertEquals(3.0, $updated->raw_scores['reading']['points']);
        $this->assertEquals(5.0, (float) $updated->total_points);
        $this->assertSame('8.0', $updated->estimated['reading']);
        $this->assertSame('7.5', $updated->estimated['overall']);
        $this->assertEquals(1.0, $fillAnswer->fresh()->effectivePoints());
        $this->assertTrue($fillAnswer->fresh()->effectiveIsCorrect());
    }

    public function test_regrade_job_regrades_all_submitted_attempts_in_chunks(): void
    {
        $this->makeAssessment([
            'conversion' => [
                'listening' => [['min' => 0, 'max' => 2, 'value' => '4.0']],
                'reading' => [['min' => 0, 'max' => 0, 'value' => '4.0'], ['min' => 1, 'max' => 3, 'value' => '7.0']],
            ],
        ]);

        $student2 = $this->makeStudent();
        $this->enroll($student2, $this->assessment->lesson->module->course);

        $attempt1 = $this->submitWithAnswers($this->student, [$this->items['R1']->id => 'bookshop'], ['reading']);
        $attempt2 = $this->submitWithAnswers($student2, [$this->items['R1']->id => 'Bookshop!'], ['reading']);

        $this->assertEquals(0.0, $attempt1->raw_scores['reading']['points']);
        $this->assertEquals(0.0, $attempt2->raw_scores['reading']['points']);

        $answer = $this->items['R1']->answer;
        $answer['keys'][] = 'bookshop';
        $this->items['R1']->update(['answer' => $answer]);

        RegradeAssessmentAttempts::dispatchSync($this->assessment->id, $this->items['R1']->id);

        $attempt1->refresh();
        $attempt2->refresh();

        $this->assertEquals(1.0, $attempt1->raw_scores['reading']['points']);
        $this->assertSame('7.0', $attempt1->estimated['reading']);
        $this->assertEquals(1.0, $attempt2->raw_scores['reading']['points']);
        $this->assertSame('7.0', $attempt2->estimated['reading']);

        $ans1 = AssessmentAnswer::where('attempt_id', $attempt1->id)->where('item_id', $this->items['R1']->id)->firstOrFail();
        $this->assertTrue($ans1->is_correct);
        $this->assertEquals(1.0, (float) $ans1->points_awarded);
    }

    public function test_recap_lists_only_submitted_students_of_this_assessment_and_switches_best_vs_latest(): void
    {
        $this->makeAssessment([
            'max_attempts' => null,
            'conversion' => [
                'listening' => [['min' => 0, 'max' => 0, 'value' => '3.0'], ['min' => 2, 'max' => 2, 'value' => '7.0']],
                'reading' => [['min' => 0, 'max' => 0, 'value' => '3.0'], ['min' => 3, 'max' => 3, 'value' => '8.0']],
            ],
        ]);

        // Attempt 1 (high score: 5/5)
        $first = $this->submitWithAnswers($this->student, [
            $this->items['L1']->id => 'B',
            $this->items['L2']->id => 'C',
            $this->items['R1']->id => 'library',
            $this->items['R2']->id => ['A', 'C'],
        ]);
        $first->update(['submitted_at' => now()->subHour()]);

        // Attempt 2 (low score: 0/5, later)
        $second = $this->submitWithAnswers($this->student, [
            $this->items['L1']->id => 'A',
        ]);
        $second->update(['submitted_at' => now()->subMinutes(5)]);

        // In-progress attempt from another student should NOT appear
        $inProgressStudent = $this->makeStudent(['name' => 'Belum Kirim Siswa']);
        $this->enroll($inProgressStudent, $this->assessment->lesson->module->course);
        $this->beginAttempt($inProgressStudent);

        // Submitted attempt on ANOTHER assessment should NOT appear
        $otherCourse = Course::factory()->create(['instructor_id' => $this->instructor->id]);
        $otherModule = Module::factory()->create(['course_id' => $otherCourse->id, 'points_required' => 0]);
        $otherAssessment = Assessment::factory()->create();
        Lesson::factory()->create([
            'module_id' => $otherModule->id,
            'lessonable_id' => $otherAssessment->id,
            'lessonable_type' => Assessment::class,
        ]);
        $otherStudent = $this->makeStudent(['name' => 'Siswa Assessment Lain']);
        AssessmentAttempt::factory()->create([
            'assessment_id' => $otherAssessment->id,
            'student_id' => $otherStudent->id,
            'status' => AssessmentAttempt::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        // Mode best (default): shows 5/5 attempt (overall 7.5)
        $bestResponse = $this->asInstructor()
            ->get(route('instructor.assessments.results.index', $this->assessment))
            ->assertOk();

        $bestResponse->assertSee($this->student->name);
        $bestResponse->assertSee('7.5');
        $bestResponse->assertDontSee('Belum Kirim Siswa');
        $bestResponse->assertDontSee('Siswa Assessment Lain');

        // Mode latest: shows 0/5 attempt (overall 3.0)
        $latestResponse = $this->asInstructor()
            ->get(route('instructor.assessments.results.index', ['assessment' => $this->assessment, 'mode' => 'latest']))
            ->assertOk();

        $latestResponse->assertSee($this->student->name);
        $latestResponse->assertSee('3.0');
    }

    public function test_results_routes_enforce_course_ownership(): void
    {
        $this->makeAssessment();
        $attempt = $this->submitWithAnswers($this->student, [$this->items['R1']->id => 'bookshop'], ['reading']);
        $answer = $attempt->answers()->where('item_id', $this->items['R1']->id)->firstOrFail();

        $otherInstructor = $this->makeInstructor();

        $this->asInstructor($otherInstructor)
            ->get(route('instructor.assessments.results.index', $this->assessment))
            ->assertForbidden();

        $this->asInstructor($otherInstructor)
            ->get(route('instructor.assessments.results.show', [$this->assessment, $attempt]))
            ->assertForbidden();

        $this->asInstructor($otherInstructor)
            ->post(route('instructor.assessments.results.accept_fill', [$this->assessment, $attempt, $answer]), [
                'scope' => 'student',
            ])
            ->assertForbidden();

        $this->asInstructor($otherInstructor)
            ->get(route('instructor.assessments.results.export', $this->assessment))
            ->assertForbidden();
    }

    public function test_accept_fill_answer_for_student_only_overrides_single_attempt_without_changing_keys(): void
    {
        $this->makeAssessment([
            'conversion' => [
                'listening' => [['min' => 0, 'max' => 2, 'value' => '4.0']],
                'reading' => [['min' => 0, 'max' => 0, 'value' => '4.0'], ['min' => 1, 'max' => 3, 'value' => '6.5']],
            ],
        ]);

        $student2 = $this->makeStudent();
        $this->enroll($student2, $this->assessment->lesson->module->course);

        $attempt1 = $this->submitWithAnswers($this->student, [$this->items['R1']->id => 'bookshop'], ['reading']);
        $attempt2 = $this->submitWithAnswers($student2, [$this->items['R1']->id => 'bookshop'], ['reading']);
        $answer1 = $attempt1->answers()->where('item_id', $this->items['R1']->id)->firstOrFail();

        $this->asInstructor()
            ->post(route('instructor.assessments.results.accept_fill', [$this->assessment, $attempt1, $answer1]), [
                'scope' => 'student',
                'note' => 'Diterima khusus siswa ini',
            ])
            ->assertRedirect(route('instructor.assessments.results.show', [$this->assessment, $attempt1]))
            ->assertSessionHas('success');

        $answer1->refresh();
        $attempt1->refresh();
        $attempt2->refresh();

        $this->assertEquals(1.0, (float) $answer1->override_points);
        $this->assertSame($this->instructor->id, $answer1->override_by);
        $this->assertSame('Diterima khusus siswa ini', $answer1->override_note);
        $this->assertEquals(1.0, $attempt1->raw_scores['reading']['points']);
        $this->assertSame('6.5', $attempt1->estimated['reading']);

        // Other student's attempt is untouched and item keys are untouched
        $this->assertEquals(0.0, $attempt2->raw_scores['reading']['points']);
        $this->assertSame(['library'], $this->items['R1']->fresh()->answer['keys']);

        // Student's own result page reflects the override
        $this->asStudent($this->student)
            ->get(route('student.assessment.result', $attempt1))
            ->assertOk()
            ->assertSee('6.5')
            ->assertSee('Benar');
    }

    public function test_accept_fill_answer_as_new_key_updates_locked_bundle_and_regrades_all_attempts(): void
    {
        $this->makeAssessment([
            'conversion' => [
                'listening' => [['min' => 0, 'max' => 2, 'value' => '4.0']],
                'reading' => [['min' => 0, 'max' => 0, 'value' => '4.0'], ['min' => 1, 'max' => 3, 'value' => '7.0']],
            ],
        ]);

        // Confirm bundle is locked (attached to active assessment)
        $this->assertTrue($this->bundles['reading']->isLocked());

        $student2 = $this->makeStudent();
        $this->enroll($student2, $this->assessment->lesson->module->course);

        $attempt1 = $this->submitWithAnswers($this->student, [$this->items['R1']->id => 'bookshop'], ['reading']);
        $attempt2 = $this->submitWithAnswers($student2, [$this->items['R1']->id => 'Bookshop'], ['reading']);
        $answer1 = $attempt1->answers()->where('item_id', $this->items['R1']->id)->firstOrFail();

        $this->asInstructor()
            ->post(route('instructor.assessments.results.accept_fill', [$this->assessment, $attempt1, $answer1]), [
                'scope' => 'key',
            ])
            ->assertRedirect(route('instructor.assessments.results.show', [$this->assessment, $attempt1]))
            ->assertSessionHas('success');

        $this->assertContains('bookshop', $this->items['R1']->fresh()->answer['keys']);

        $attempt1->refresh();
        $attempt2->refresh();

        $this->assertEquals(1.0, $attempt1->raw_scores['reading']['points']);
        $this->assertSame('7.0', $attempt1->estimated['reading']);
        $this->assertEquals(1.0, $attempt2->raw_scores['reading']['points']);
        $this->assertSame('7.0', $attempt2->estimated['reading']);
    }

    public function test_export_downloads_excel_with_expected_columns_and_rows(): void
    {
        Excel::fake();

        $this->makeAssessment([
            'conversion' => [
                'listening' => [['min' => 0, 'max' => 1, 'value' => '4.0'], ['min' => 2, 'max' => 2, 'value' => '7.0']],
                'reading' => [['min' => 0, 'max' => 0, 'value' => '4.0'], ['min' => 1, 'max' => 3, 'value' => '8.0']],
            ],
        ], withWriting: true);

        $this->submitWithAnswers($this->student, [
            $this->items['L1']->id => 'B',
            $this->items['L2']->id => 'C',
            $this->items['R1']->id => 'library',
            $this->items['R2']->id => ['A', 'C'],
            $this->items['W1']->id => 'Sample essay for export test.',
        ], ['listening', 'reading', 'writing']);

        $this->asInstructor()
            ->get(route('instructor.assessments.results.export', ['assessment' => $this->assessment, 'mode' => 'best']))
            ->assertOk();

        Excel::assertDownloaded(
            'hasil-assessment-'.$this->assessment->getRouteKey().'.xlsx',
            function (AssessmentResultsExport $export) {
                $headings = $export->headings();
                $rows = $export->array();

                $this->assertSame('Nama', $headings[0]);
                $this->assertSame('Email', $headings[1]);
                $this->assertSame('Attempt', $headings[2]);
                $this->assertSame('Waktu Kirim', $headings[3]);
                $this->assertContains('Listening (Mentah)', $headings);
                $this->assertContains('Listening (Perkiraan)', $headings);
                $this->assertContains('Reading (Mentah)', $headings);
                $this->assertContains('Reading (Perkiraan)', $headings);
                $this->assertContains('Writing (Mentah)', $headings);
                $this->assertContains('Writing (Perkiraan)', $headings);
                $this->assertContains('Overall', $headings);
                $this->assertContains('Status Writing', $headings);

                $this->assertCount(1, $rows);
                $row = $rows[0];
                $this->assertSame($this->student->name, $row[0]);
                $this->assertSame($this->student->email, $row[1]);
                $this->assertSame('1', $row[2]);
                $this->assertContains('2 / 2', $row);
                $this->assertContains('7.0', $row);
                $this->assertContains('3 / 3', $row);
                $this->assertContains('8.0', $row);

                return true;
            }
        );
    }

    public function test_detail_view_and_accept_fill_validation_guards(): void
    {
        $this->makeAssessment();

        $attempt = $this->submitWithAnswers($this->student, [
            $this->items['L1']->id => 'A',
            $this->items['R1']->id => 'too many words here', // exceeds max_words = 2
        ]);

        $this->asInstructor()
            ->get(route('instructor.assessments.results.show', [$this->assessment, $attempt]))
            ->assertOk()
            ->assertSee($this->student->name)
            ->assertSee('Terima jawaban ini');

        $fillAnswer = $attempt->answers()->where('item_id', $this->items['R1']->id)->firstOrFail();
        $this->asInstructor()
            ->post(route('instructor.assessments.results.accept_fill', [$this->assessment, $attempt, $fillAnswer]), [
                'scope' => 'key',
            ])
            ->assertRedirect(route('instructor.assessments.results.show', [$this->assessment, $attempt]))
            ->assertSessionHasErrors('scope');

        // Non-fill item cannot use accept_fill
        $choiceAnswer = $attempt->answers()->where('item_id', $this->items['L1']->id)->firstOrFail();
        $this->asInstructor()
            ->post(route('instructor.assessments.results.accept_fill', [$this->assessment, $attempt, $choiceAnswer]), [
                'scope' => 'student',
            ])
            ->assertNotFound();
    }

    public function test_recap_best_mode_ranks_writing_only_attempts_by_estimated_overall(): void
    {
        $this->makeAssessment(['max_attempts' => null], withWriting: true);
        $this->parts['listening']->delete();
        $this->parts['reading']->delete();

        // Older attempt with higher Writing band (7.5)
        $higher = AssessmentAttempt::factory()->create([
            'assessment_id' => $this->assessment->id,
            'student_id' => $this->student->id,
            'status' => AssessmentAttempt::STATUS_SUBMITTED,
            'submitted_at' => now()->subHour(),
            'total_points' => null,
            'max_points' => null,
            'estimated' => ['writing' => '7.5', 'overall' => '7.5'],
            'writing_status' => AssessmentAttempt::WRITING_REVIEWED,
        ]);

        // Newer attempt with lower Writing band (5.0)
        $lower = AssessmentAttempt::factory()->create([
            'assessment_id' => $this->assessment->id,
            'student_id' => $this->student->id,
            'status' => AssessmentAttempt::STATUS_SUBMITTED,
            'submitted_at' => now()->subMinutes(5),
            'total_points' => null,
            'max_points' => null,
            'estimated' => ['writing' => '5.0', 'overall' => '5.0'],
            'writing_status' => AssessmentAttempt::WRITING_REVIEWED,
        ]);

        $this->asInstructor()
            ->get(route('instructor.assessments.results.index', ['assessment' => $this->assessment, 'mode' => 'best']))
            ->assertOk()
            ->assertSee('7.5')
            ->assertSee(route('instructor.assessments.results.show', [$this->assessment, $higher]), false)
            ->assertDontSee(route('instructor.assessments.results.show', [$this->assessment, $lower]), false);
    }

    public function test_overridden_fill_answer_can_still_be_promoted_to_global_key(): void
    {
        $this->makeAssessment();

        $student2 = $this->makeStudent();
        $this->enroll($student2, $this->assessment->lesson->module->course);

        $attempt1 = $this->submitWithAnswers($this->student, [$this->items['R1']->id => 'bookshop'], ['reading']);
        $attempt2 = $this->submitWithAnswers($student2, [$this->items['R1']->id => 'bookshop'], ['reading']);
        $answer1 = $attempt1->answers()->where('item_id', $this->items['R1']->id)->firstOrFail();

        // Step (a): accept for student 1 only
        $this->asInstructor()
            ->post(route('instructor.assessments.results.accept_fill', [$this->assessment, $attempt1, $answer1]), [
                'scope' => 'student',
                'note' => 'Ejaan alternatif',
            ])
            ->assertRedirect(route('instructor.assessments.results.show', [$this->assessment, $attempt1]));

        // Row should still allow promoting to global key
        $this->asInstructor()
            ->get(route('instructor.assessments.results.show', [$this->assessment, $attempt1]))
            ->assertOk()
            ->assertSee('Jadikan kunci baru')
            ->assertSee('Override: Ejaan alternatif');

        // Step (b): promote to global key from the same row
        $this->asInstructor()
            ->post(route('instructor.assessments.results.accept_fill', [$this->assessment, $attempt1, $answer1]), [
                'scope' => 'key',
            ])
            ->assertRedirect(route('instructor.assessments.results.show', [$this->assessment, $attempt1]))
            ->assertSessionHas('success');

        $this->assertContains('bookshop', $this->items['R1']->fresh()->answer['keys']);
        $this->assertEquals(1.0, $attempt2->fresh()->raw_scores['reading']['points']);

        // Once in global keys, promote button is no longer shown
        $this->asInstructor()
            ->get(route('instructor.assessments.results.show', [$this->assessment, $attempt1]))
            ->assertOk()
            ->assertDontSee('Jadikan kunci baru')
            ->assertDontSee('Terima jawaban ini');
    }
}
