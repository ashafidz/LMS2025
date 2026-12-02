<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Run 8a: simpan otomatis jawaban. Server menolak part terkunci, belum dimasuki, lewat deadline + 30 detik,
 * dan butir dari assessment lain.
 */
class AutosaveTest extends TestCase
{
    use AttemptFixtures;
    use RefreshDatabase;

    public function test_saves_and_overwrites_answers(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'reading');

        $this->save($attempt, [
            $this->items['R1']->id => 'libary',
            $this->items['R2']->id => ['A', 'B'],
        ])->assertOk()->assertJsonPath('saved', [$this->items['R1']->id, $this->items['R2']->id]);

        $this->save($attempt, [$this->items['R1']->id => 'library'])->assertOk();

        $this->assertSame('library', $this->responseOf($attempt, 'R1'));
        $this->assertSame(['A', 'B'], $this->responseOf($attempt, 'R2'));
        $this->assertSame(2, AssessmentAnswer::where('attempt_id', $attempt->id)->count());
        $this->assertNull(AssessmentAnswer::where('attempt_id', $attempt->id)->first()->points_awarded, 'belum dinilai');

        $this->save($attempt, [$this->items['R1']->id => null])->assertOk();
        $this->assertNull($this->responseOf($attempt, 'R1'));
    }

    public function test_rejects_items_in_locked_part(): void
    {
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');
        $this->save($attempt, [$this->items['L1']->id => 'A'])->assertOk();
        $this->enter($attempt, 'reading');

        $this->save($attempt, [
            $this->items['L1']->id => 'B',
            $this->items['R1']->id => 'library',
        ])->assertStatus(409)
            ->assertJsonPath('rejected.'.$this->items['L1']->id, 'locked')
            ->assertJsonPath('saved', [$this->items['R1']->id]);

        $this->assertSame('A', $this->responseOf($attempt, 'L1'));
        $this->assertSame('library', $this->responseOf($attempt, 'R1'));
    }

    public function test_rejects_items_in_part_not_entered(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');

        $this->save($attempt, [$this->items['R1']->id => 'library'])
            ->assertStatus(409)->assertJsonPath('rejected.'.$this->items['R1']->id, 'not_entered');
        $this->assertNull($this->responseOf($attempt, 'R1'));
    }

    public function test_deadline_has_thirty_second_tolerance_then_rejects(): void
    {
        $this->freezeSecond();
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');

        // Deadline listening = +30 menit. 30 detik setelahnya masih diterima.
        $this->travel(30 * 60 + 30)->seconds();
        $this->save($attempt, [$this->items['L1']->id => 'B'])->assertOk();

        $this->travel(1)->seconds();
        $this->save($attempt, [$this->items['L1']->id => 'C'])
            ->assertStatus(409)->assertJsonPath('rejected.'.$this->items['L1']->id, 'expired');
        $this->assertSame('B', $this->responseOf($attempt, 'L1'));
    }

    public function test_item_from_another_assessment_is_rejected_and_nothing_saved(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');
        $foreign = AssessmentItem::factory()->create();

        $this->save($attempt, [
            $this->items['L1']->id => 'B',
            $foreign->id => 'B',
        ])->assertStatus(422)->assertJsonPath('message', 'Ada soal yang bukan bagian dari Assessment ini.');

        $this->assertSame(0, AssessmentAnswer::count());
    }

    public function test_other_student_cannot_save(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');

        $this->save($attempt, [$this->items['L1']->id => 'B'], $this->makeStudent())->assertForbidden();
        $this->assertSame(0, AssessmentAnswer::count());
    }

    public function test_invalid_response_format_is_rejected(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'reading');

        foreach ([['x' => 'A'], [['A']], 12, str_repeat('a', 20001)] as $bad) {
            $this->save($attempt, [$this->items['R2']->id => $bad])->assertStatus(422);
        }
        $this->save($attempt, [])->assertStatus(422);
        $this->assertSame(0, AssessmentAnswer::count());
    }

    public function test_beacon_form_body_with_method_override_is_saved(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'reading');
        $this->save($attempt, [$this->items['R1']->id => 'libary'])->assertOk();

        // Bentuk navigator.sendBeacon dari assessment-take.js: POST form, _method=PATCH, '' = kosongkan.
        $this->asStudent()->post(route('student.assessment.answers', $attempt), [
            '_method' => 'PATCH',
            'answers' => [$this->items['R1']->id => '', $this->items['R2']->id => ['A', 'C']],
        ])->assertOk();

        $this->assertNull($this->responseOf($attempt, 'R1'));
        $this->assertSame(['A', 'C'], $this->responseOf($attempt, 'R2'));
    }

    public function test_saving_after_submit_is_refused(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');
        $this->asStudent()->postJson(route('student.assessment.submit', $attempt))->assertOk();

        $this->save($attempt, [$this->items['L1']->id => 'B'])
            ->assertStatus(409)->assertJsonPath('redirect', route('student.assessment.result', $attempt));
    }
}
