<?php

namespace Tests\Feature\Assessment;

use App\Jobs\EvaluateWriting;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Services\Assessment\AttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Run 8a: kirim dan nilai. Idempoten, aman untuk kirim bersamaan, raw_scores per section, perkiraan dari tabel.
 */
class SubmitTest extends TestCase
{
    use AttemptFixtures;
    use RefreshDatabase;

    private function answerAll(AssessmentAttempt $attempt): void
    {
        $this->enter($attempt, 'listening');
        $this->save($attempt, [
            $this->items['L1']->id => 'B',     // benar
            $this->items['L2']->id => 'A',     // salah
        ])->assertOk();
        $this->enter($attempt, 'reading');
        $this->save($attempt, [
            $this->items['R1']->id => 'LIBRARY',   // benar setelah normalisasi huruf
            $this->items['R2']->id => ['C', 'A'],    // 2 dari 2
        ])->assertOk();
    }

    private function submit(AssessmentAttempt $attempt)
    {
        return $this->asStudent()->postJson(route('student.assessment.submit', $attempt));
    }

    public function test_submit_grades_and_stores_raw_scores(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->answerAll($attempt);

        $this->submit($attempt)->assertOk()
            ->assertJson(['status' => 'submitted', 'submitted_by' => 'student', 'redirect' => route('student.assessment.result', $attempt)]);

        $attempt->refresh();
        $this->assertSame(AssessmentAttempt::STATUS_SUBMITTED, $attempt->status);
        $this->assertNotNull($attempt->submitted_at);
        $this->assertEquals(['listening' => ['points' => 1, 'max' => 2], 'reading' => ['points' => 3, 'max' => 3]], $attempt->raw_scores);
        $this->assertEquals(4, $attempt->total_points);
        $this->assertEquals(5, $attempt->max_points);
        $this->assertSame(AssessmentAttempt::WRITING_NONE, $attempt->writing_status);

        $rows = AssessmentAnswer::where('attempt_id', $attempt->id)->get()->keyBy('item_id');
        $this->assertTrue($rows[$this->items['L1']->id]->is_correct);
        $this->assertFalse($rows[$this->items['L2']->id]->is_correct);
        $this->assertEquals(2, $rows[$this->items['R2']->id]->points_awarded);
        $this->assertSame('LIBRARY', $rows[$this->items['R1']->id]->response, 'response asli tidak ditimpa');
    }

    public function test_unanswered_items_score_zero(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();

        $this->submit($attempt)->assertOk();

        $attempt->refresh();
        $this->assertEquals(0, $attempt->total_points);
        $this->assertEquals(5, $attempt->max_points);
        $this->assertSame(4, AssessmentAnswer::where('attempt_id', $attempt->id)->where('is_correct', false)->count());
    }

    public function test_submit_is_idempotent(): void
    {
        $this->freezeSecond();
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->answerAll($attempt);
        $this->submit($attempt)->assertOk();
        $submittedAt = $attempt->fresh()->getRawOriginal('submitted_at');

        // Ubah response langsung di DB: kirim ulang tidak boleh menilai lagi.
        AssessmentAnswer::where('attempt_id', $attempt->id)->where('item_id', $this->items['L2']->id)->update(['response' => json_encode('C')]);
        $this->travel(5)->minutes();

        $this->submit($attempt)->assertOk()->assertJsonPath('status', 'submitted');
        $this->asStudent()->post(route('student.assessment.submit', $attempt))->assertRedirect(route('student.assessment.result', $attempt));

        $attempt->refresh();
        $this->assertSame($submittedAt, $attempt->getRawOriginal('submitted_at'));
        $this->assertEquals(4, $attempt->total_points);
        $this->assertFalse(AssessmentAnswer::where('attempt_id', $attempt->id)->where('item_id', $this->items['L2']->id)->value('is_correct'));
    }

    public function test_concurrent_submit_grades_only_once(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->answerAll($attempt);

        // Dua request membaca attempt saat masih in_progress; yang kedua masuk kunci setelah yang pertama selesai.
        $first = AssessmentAttempt::find($attempt->id);
        $second = AssessmentAttempt::find($attempt->id);

        [, $gradedFirst] = AttemptService::submit($first, AssessmentAttempt::SUBMITTED_BY_STUDENT);
        AssessmentAnswer::where('attempt_id', $attempt->id)->update(['points_awarded' => 99]);
        [$result, $gradedSecond] = AttemptService::submit($second, AssessmentAttempt::SUBMITTED_BY_TIMER);

        $this->assertTrue($gradedFirst);
        $this->assertFalse($gradedSecond, 'status dicek ulang di dalam kunci');
        $this->assertSame(AssessmentAttempt::SUBMITTED_BY_STUDENT, $result->submitted_by);
        $this->assertSame(4, AssessmentAnswer::where('attempt_id', $attempt->id)->where('points_awarded', 99)->count());
    }

    public function test_estimated_is_null_without_conversion_table(): void
    {
        $this->makeAssessment(['conversion' => null]);
        $attempt = $this->beginAttempt();
        $this->answerAll($attempt);
        $this->submit($attempt)->assertOk();

        $this->assertNull($attempt->fresh()->estimated);
    }

    public function test_estimated_uses_conversion_table(): void
    {
        $this->makeAssessment(['conversion' => [
            'listening' => [['min' => 2, 'max' => 2, 'value' => '9.0'], ['min' => 0, 'max' => 1, 'value' => '5.0']],
            'reading' => [['min' => 3, 'max' => 3, 'value' => '9.0'], ['min' => 0, 'max' => 2, 'value' => '4.0']],
        ]]);
        $attempt = $this->beginAttempt();
        $this->answerAll($attempt);
        $this->submit($attempt)->assertOk();

        $this->assertSame(['listening' => '5.0', 'reading' => '9.0', 'overall' => '7.0'], $attempt->fresh()->estimated);
    }

    public function test_writing_marks_pending_and_keeps_overall_empty(): void
    {
        Queue::fake([EvaluateWriting::class]);

        $this->makeAssessment(['conversion' => [
            'listening' => [['min' => 0, 'max' => 2, 'value' => '6.0']],
            'reading' => [['min' => 0, 'max' => 3, 'value' => '6.0']],
        ]], withWriting: true);
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'writing');
        $this->save($attempt, [$this->items['W1']->id => 'My essay text.'])->assertOk();
        $this->submit($attempt)->assertOk();

        $attempt->refresh();
        $this->assertSame(AssessmentAttempt::WRITING_PENDING, $attempt->writing_status);
        $this->assertArrayNotHasKey('writing', $attempt->raw_scores);
        $this->assertSame(['listening' => '6.0', 'reading' => '6.0', 'writing' => null, 'overall' => null], $attempt->estimated);
        $writing = AssessmentAnswer::where('attempt_id', $attempt->id)->where('item_id', $this->items['W1']->id)->first();
        $this->assertNull($writing->points_awarded);
        $this->assertSame('My essay text.', $writing->response);
        Queue::assertPushedOn('ai', EvaluateWriting::class, fn (EvaluateWriting $job) => $job->answerId === $writing->id);
    }

    public function test_result_hides_keys_unless_reveal_answers(): void
    {
        $this->makeAssessment(['reveal_answers' => false]);
        $attempt = $this->beginAttempt();

        $this->asStudent()->get(route('student.assessment.result', $attempt))
            ->assertRedirect(route('student.assessment.take', $attempt));

        $this->answerAll($attempt);
        $this->submit($attempt)->assertOk();

        $data = $this->resultData($attempt);
        $this->assertEquals(4, $data['total_points']);
        $this->assertSame([1, 1], $data['items'][0]['number']);
        $this->assertTrue($data['items'][0]['is_correct']);
        $this->assertArrayNotHasKey('answer', $data['items'][0]);
        $this->assertStringNotContainsString('library', json_encode($data));

        $this->assessment->update(['reveal_answers' => true]);
        $data = $this->resultData($attempt);
        $this->assertSame(['correct' => 'B'], $data['items'][0]['answer']);
        $this->assertSame(['library'], $data['items'][2]['answer']['keys']);
    }

    public function test_other_student_cannot_submit_or_see_result(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $other = $this->makeStudent();

        $this->asStudent($other)->postJson(route('student.assessment.submit', $attempt))->assertForbidden();
        $this->submit($attempt)->assertOk();
        $this->asStudent($other)->get(route('student.assessment.result', $attempt))->assertForbidden();
    }

    private function resultData(AssessmentAttempt $attempt): array
    {
        $page = $this->asStudent()->get(route('student.assessment.result', $attempt))->assertOk()->getContent();
        preg_match('#id="assessment-result-data">(.*?)</script>#s', $page, $m);

        return json_decode($m[1], true);
    }
}
