<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Run 8a: deadline part dari server dan `assessments:close-expired`.
 */
class TimerTest extends TestCase
{
    use AttemptFixtures;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_deadline_comes_from_server_and_is_set_once(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->makeAssessment();
        $attempt = $this->beginAttempt();

        $this->enter($attempt, 'listening')->assertOk()
            ->assertJsonPath('deadline', '2026-12-01T10:30:00+00:00')
            ->assertJsonPath('server_now', '2026-12-01T10:00:00+00:00')
            ->assertJsonPath('server_now_ms', Carbon::parse('2026-12-01 10:00:00')->getTimestampMs());

        // Masuk lagi tidak mengulang timer.
        Carbon::setTestNow('2026-12-01 10:10:00');
        $this->enter($attempt, 'reading')->assertOk();
        $this->enter($attempt, 'listening')->assertOk()->assertJsonPath('deadline', '2026-12-01T10:30:00+00:00');

        $this->assertSame([
            $this->parts['listening']->id => '2026-12-01T10:30:00+00:00',
            $this->parts['reading']->id => '2026-12-01T11:10:00+00:00',
        ], $attempt->fresh()->part_deadlines);
    }

    public function test_part_without_minutes_has_no_deadline(): void
    {
        $this->makeAssessment();
        $this->parts['reading']->update(['time_limit_minutes' => null]);
        $attempt = $this->beginAttempt();

        $this->enter($attempt, 'reading')->assertOk()->assertJsonPath('deadline', null);
        $this->assertSame([$this->parts['reading']->id => null], $attempt->fresh()->part_deadlines);
    }

    public function test_close_expired_submits_attempt_when_last_part_deadline_passed(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');
        $this->save($attempt, [$this->items['L1']->id => 'B'])->assertOk();
        $this->enter($attempt, 'reading');

        // Reading berakhir 11:00; dalam toleransi 30 detik belum ditutup.
        Carbon::setTestNow('2026-12-01 11:00:30');
        $this->artisan('assessments:close-expired')->assertSuccessful();
        $this->assertSame(AssessmentAttempt::STATUS_IN_PROGRESS, $attempt->fresh()->status);

        Carbon::setTestNow('2026-12-01 11:00:31');
        $this->artisan('assessments:close-expired')->expectsOutput('Attempt ditutup: 1')->assertSuccessful();

        $attempt->refresh();
        $this->assertSame(AssessmentAttempt::STATUS_SUBMITTED, $attempt->status);
        $this->assertSame(AssessmentAttempt::SUBMITTED_BY_TIMER, $attempt->submitted_by);
        $this->assertEquals(1.0, $attempt->total_points);
    }

    public function test_close_expired_leaves_running_and_untimed_attempts(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->makeAssessment();

        // Baru dimulai, belum masuk part: tanpa deadline.
        $idle = $this->beginAttempt();

        // Latihan: part terakhir (reading) dimasuki duluan dan habis 11:00, tapi listening masih berjalan sampai 11:15.
        $mixed = $this->beginAttempt($this->makeStudentIn());
        $this->asStudent($mixed->student)->postJson(route('student.assessment.part.enter', [$mixed, $this->parts['reading']->id]))->assertOk();

        Carbon::setTestNow('2026-12-01 10:45:00');
        $this->asStudent($mixed->student)->postJson(route('student.assessment.part.enter', [$mixed, $this->parts['listening']->id]))->assertOk();

        // Part terakhir belum habis (berakhir 11:45).
        $running = $this->beginAttempt($this->makeStudentIn());
        $this->asStudent($running->student)->postJson(route('student.assessment.part.enter', [$running, $this->parts['reading']->id]))->assertOk();

        Carbon::setTestNow('2026-12-01 11:05:00');
        $this->artisan('assessments:close-expired')->expectsOutput('Attempt ditutup: 0')->assertSuccessful();

        foreach ([$idle, $mixed, $running] as $attempt) {
            $this->assertSame(AssessmentAttempt::STATUS_IN_PROGRESS, $attempt->fresh()->status);
        }

        // Setelah listening habis, attempt latihan itu ditutup.
        Carbon::setTestNow('2026-12-01 11:15:31');
        $this->artisan('assessments:close-expired')->expectsOutput('Attempt ditutup: 1')->assertSuccessful();
        $this->assertSame(AssessmentAttempt::STATUS_SUBMITTED, $mixed->fresh()->status);
    }

    public function test_abandoned_exam_is_closed_after_total_minutes_of_all_parts(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening')
            ->assertJsonPath('effective_deadlines.'.$this->parts['reading']->id, '2026-12-01T11:30:00+00:00');
        $this->save($attempt, [$this->items['L1']->id => 'B'])->assertOk();

        // Ditinggal setelah part 1. Reading dianggap mulai 10:30 (tanpa jeda), berakhir 11:30.
        Carbon::setTestNow('2026-12-01 11:30:30');
        $this->artisan('assessments:close-expired')->expectsOutput('Attempt ditutup: 0')->assertSuccessful();

        Carbon::setTestNow('2026-12-01 11:30:31');
        $this->artisan('assessments:close-expired')->expectsOutput('Attempt ditutup: 1')->assertSuccessful();

        $attempt->refresh();
        $this->assertSame(AssessmentAttempt::SUBMITTED_BY_TIMER, $attempt->submitted_by);
        $this->assertEquals(1.0, $attempt->total_points);
    }

    public function test_abandoned_exam_without_entering_any_part_is_closed_from_started_at(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();

        // Tidak pernah masuk part 1: berantai dari started_at (30 + 60 = 90 menit -> 11:30).
        Carbon::setTestNow('2026-12-01 11:30:30');
        $this->artisan('assessments:close-expired')->expectsOutput('Attempt ditutup: 0')->assertSuccessful();

        Carbon::setTestNow('2026-12-01 11:30:31');
        $this->artisan('assessments:close-expired')->expectsOutput('Attempt ditutup: 1')->assertSuccessful();

        $attempt->refresh();
        $this->assertSame(AssessmentAttempt::STATUS_SUBMITTED, $attempt->status);
        $this->assertSame(AssessmentAttempt::SUBMITTED_BY_TIMER, $attempt->submitted_by);
    }

    public function test_exam_part_entered_late_keeps_its_chained_deadline(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');

        // Kembali 10:50: reading berakhir 11:30 (10:30 + 60), bukan 11:50.
        Carbon::setTestNow('2026-12-01 10:50:00');
        $this->enter($attempt, 'reading')->assertOk()->assertJsonPath('deadline', '2026-12-01T11:30:00+00:00');

        // Selesai listening lebih cepat: reading dihitung dari saat masuk.
        Carbon::setTestNow('2026-12-01 10:00:00');
        $early = $this->beginAttempt($this->makeStudentIn());
        $this->asStudent($early->student)->postJson(route('student.assessment.part.enter', [$early, $this->parts['listening']->id]))->assertOk();
        Carbon::setTestNow('2026-12-01 10:10:00');
        $this->asStudent($early->student)->postJson(route('student.assessment.part.enter', [$early, $this->parts['reading']->id]))
            ->assertOk()->assertJsonPath('deadline', '2026-12-01T11:10:00+00:00');
    }

    public function test_abandoned_practice_is_not_chained(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening')
            ->assertJsonPath('effective_deadlines', [$this->parts['listening']->id => '2026-12-01T10:30:00+00:00']);

        Carbon::setTestNow('2026-12-01 13:00:00');
        $this->artisan('assessments:close-expired')->expectsOutput('Attempt ditutup: 0')->assertSuccessful();
        $this->assertSame(AssessmentAttempt::STATUS_IN_PROGRESS, $attempt->fresh()->status);

        // Latihan: masuk reading kapan pun tetap mendapat menit penuh.
        $this->enter($attempt, 'reading')->assertJsonPath('deadline', '2026-12-01T14:00:00+00:00');
    }

    public function test_close_expired_is_scheduled_every_minute(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'assessments:close-expired'));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    private function makeStudentIn()
    {
        $student = $this->makeStudent();
        $this->enroll($student, $this->assessment->lesson->module->course);

        return $student;
    }
}
