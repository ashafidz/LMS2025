<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentPart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Run 8a: mulai, lanjut attempt yang ada, batas attempt, jadwal, halaman take tanpa kunci, part masuk/selesai.
 */
class AttemptLifecycleTest extends TestCase
{
    use AttemptFixtures;
    use RefreshDatabase;

    public function test_enrolled_student_sees_start_page_and_outsider_is_forbidden(): void
    {
        $this->makeAssessment();

        $this->asStudent()->get(route('student.assessment.start', $this->assessment))
            ->assertOk()->assertSee($this->assessment->title)->assertSee('Mulai');

        $outsider = $this->makeStudent();
        $this->asStudent($outsider)->get(route('student.assessment.start', $this->assessment))->assertForbidden();
        $this->asStudent($outsider)->post(route('student.assessment.begin', $this->assessment))->assertForbidden();
        $this->assertSame(0, AssessmentAttempt::count());
    }

    public function test_begin_creates_attempt_and_second_begin_continues_it(): void
    {
        $this->makeAssessment();

        $attempt = $this->beginAttempt();
        $this->assertSame(AssessmentAttempt::STATUS_IN_PROGRESS, $attempt->status);
        $this->assertNotNull($attempt->started_at);

        $this->asStudent()->post(route('student.assessment.begin', $this->assessment))
            ->assertRedirect(route('student.assessment.take', $attempt));
        $this->assertSame(1, AssessmentAttempt::count());

        $this->asStudent()->get(route('student.assessment.start', $this->assessment))->assertOk()->assertSee('Lanjutkan');
    }

    public function test_attempt_limit_is_enforced(): void
    {
        $this->makeAssessment(['max_attempts' => 1]);
        AssessmentAttempt::factory()->submitted()->create(['assessment_id' => $this->assessment->id, 'student_id' => $this->student->id]);

        $this->asStudent()->post(route('student.assessment.begin', $this->assessment))
            ->assertRedirect(route('student.assessment.start', $this->assessment))
            ->assertSessionHas('error', 'Anda sudah mencapai batas maksimal pengerjaan Assessment ini.');
        $this->assertSame(1, AssessmentAttempt::count());
    }

    public function test_schedule_is_enforced_on_the_server(): void
    {
        $this->makeAssessment(['available_from' => now()->addDay()]);

        $this->asStudent()->post(route('student.assessment.begin', $this->assessment))->assertSessionHas('error');
        $this->assertSame(0, AssessmentAttempt::count());

        $this->assessment->update(['available_from' => now()->subDays(2), 'available_to' => now()->subDay()]);
        $this->asStudent()->post(route('student.assessment.begin', $this->assessment))->assertSessionHas('error');
        $this->assertSame(0, AssessmentAttempt::count());

        $this->assessment->update(['available_to' => now()->addDay()]);
        $this->beginAttempt();
        $this->assertSame(1, AssessmentAttempt::count());
    }

    public function test_assessment_without_questions_cannot_start(): void
    {
        $this->makeAssessment();
        $this->assessment->parts->each(fn (AssessmentPart $p) => $p->bundles()->detach());

        $this->asStudent()->post(route('student.assessment.begin', $this->assessment))
            ->assertSessionHas('error', 'Assessment ini belum punya soal.');
        $this->assertSame(0, AssessmentAttempt::count());
    }

    public function test_take_page_has_data_without_answer_keys(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();

        $response = $this->asStudent()->get(route('student.assessment.take', $attempt))->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        preg_match('#<script type="application/json" id="assessment-data">(.*?)</script>#s', $response->getContent(), $m);
        $payload = json_decode($m[1], true);

        $this->assertSame([$this->parts['listening']->id, $this->parts['reading']->id], array_column($payload['parts'], 'id'));
        $items = collect($payload['parts'])->flatMap(fn ($p) => collect($p['bundles'])->flatMap(fn ($b) => $b['items']));
        $this->assertSame([[1, 1], [2, 2], [3, 3], [4, 5]], $items->pluck('number')->all());
        $this->assertSame(2, $items->firstWhere('id', $this->items['R2']->id)['choose']);
        $this->assertSame(2, $items->firstWhere('id', $this->items['R1']->id)['max_words']);
        foreach ($items as $item) {
            $this->assertArrayNotHasKey('answer', $item);
            $this->assertArrayNotHasKey('explanation', $item);
        }
        // @json meng-escape kutip, jadi periksa data yang sudah didekode.
        $flat = json_encode($payload);
        $this->assertStringNotContainsString('library', $flat);
        $this->assertStringNotContainsString('"correct"', $flat);
        $this->assertStringNotContainsString('library', $response->getContent());
    }

    public function test_other_student_cannot_open_or_act_on_attempt(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $other = $this->makeStudent();

        $this->asStudent($other)->get(route('student.assessment.take', $attempt))->assertForbidden();
        $this->asStudent($other)->postJson(route('student.assessment.part.enter', [$attempt, $this->parts['listening']->id]))->assertForbidden();
        $this->asStudent($other)->postJson(route('student.assessment.part.finish', [$attempt, $this->parts['listening']->id]))->assertForbidden();
        $this->asStudent($other)->postJson(route('student.assessment.submit', $attempt))->assertForbidden();
        $this->asStudent($other)->get(route('student.assessment.result', $attempt))->assertForbidden();
        $this->assertSame(AssessmentAttempt::STATUS_IN_PROGRESS, $attempt->fresh()->status);
    }

    public function test_unenrolled_owner_of_attempt_loses_access(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->student->enrollments()->detach();

        $this->asStudent()->get(route('student.assessment.take', $attempt))->assertForbidden();
        $this->save($attempt, [$this->items['L1']->id => 'B'])->assertForbidden();
    }

    public function test_exam_entering_next_part_locks_previous_parts(): void
    {
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();

        $this->enter($attempt, 'listening')->assertOk()
            ->assertJsonPath('current_part_id', $this->parts['listening']->id)
            ->assertJsonPath('locked_part_ids', []);

        $this->enter($attempt, 'reading')->assertOk()
            ->assertJsonPath('locked_part_ids', [$this->parts['listening']->id]);

        $this->enter($attempt, 'listening')->assertStatus(409)->assertJsonPath('message', 'Part ini sudah ditutup.');
        $this->assertSame($this->parts['reading']->id, $attempt->fresh()->current_part_id);
    }

    public function test_practice_switches_parts_freely(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();

        $this->enter($attempt, 'reading')->assertOk();
        $this->enter($attempt, 'listening')->assertOk()->assertJsonPath('locked_part_ids', []);
        $this->enter($attempt, 'reading')->assertOk()->assertJsonPath('current_part_id', $this->parts['reading']->id);

        $this->asStudent()->postJson(route('student.assessment.part.finish', [$attempt, $this->parts['reading']->id]))
            ->assertOk()->assertJsonPath('locked_part_ids', [])->assertJsonPath('next_part_id', null);
    }

    public function test_exam_finish_part_locks_it_and_points_to_next(): void
    {
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');

        $this->asStudent()->postJson(route('student.assessment.part.finish', [$attempt, $this->parts['listening']->id]))
            ->assertOk()
            ->assertJsonPath('locked_part_ids', [$this->parts['listening']->id])
            ->assertJsonPath('next_part_id', $this->parts['reading']->id);
    }

    public function test_part_of_another_assessment_is_not_found(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $foreign = AssessmentPart::factory()->create();

        $this->asStudent()->postJson(route('student.assessment.part.enter', [$attempt, $foreign->id]))->assertNotFound();
        $this->assertSame([], $attempt->fresh()->part_deadlines);
    }

    public function test_actions_on_submitted_attempt_are_refused(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->asStudent()->postJson(route('student.assessment.submit', $attempt))->assertOk();

        $this->enter($attempt, 'listening')->assertStatus(409)
            ->assertJsonPath('redirect', route('student.assessment.result', $attempt));
        $this->asStudent()->get(route('student.assessment.take', $attempt))
            ->assertRedirect(route('student.assessment.result', $attempt));
    }
}
