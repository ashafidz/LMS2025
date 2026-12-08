<?php

namespace Tests\Feature\Assessment;

use App\Jobs\EvaluateUserBadges;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentBundle;
use App\Models\CourseUser;
use App\Models\Lesson;
use App\Models\PointHistory;
use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Run 9a: lesson selesai + poin saat kirim, deteksi pindah tab, clone kursus.
 */
class IntegrationTest extends TestCase
{
    use AttemptFixtures;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lesson(): Lesson
    {
        return $this->assessment->lesson;
    }

    private function submit(AssessmentAttempt $attempt): void
    {
        $this->asStudent()->postJson(route('student.assessment.submit', $attempt))->assertOk();
    }

    private function pointRows(): int
    {
        return PointHistory::where('user_id', $this->student->id)->where('lesson_id', $this->lesson()->id)->count();
    }

    private function courseTotal(): ?int
    {
        return CourseUser::where('user_id', $this->student->id)
            ->where('course_id', $this->lesson()->module->course_id)
            ->value('points_earned');
    }

    public function test_submit_completes_lesson_and_gives_points_once_even_on_second_attempt(): void
    {
        SiteSetting::create(['site_name' => 'ruangstudi.id', 'points_for_assessment' => 15]);
        Bus::fake([EvaluateUserBadges::class]);
        $this->makeAssessment(['max_attempts' => 3]);

        $first = $this->beginAttempt();
        $this->submit($first);
        // Kirim ulang attempt yang sama: idempoten, tanpa poin kedua.
        $this->submit($first);

        $this->assertTrue($this->student->completedLessons()->whereKey($this->lesson()->id)->exists());
        $this->assertSame(1, $this->pointRows());
        $this->assertSame(15, (int) PointHistory::where('user_id', $this->student->id)->value('points'));
        $this->assertStringContainsString($this->assessment->title, (string) PointHistory::where('user_id', $this->student->id)->value('description'));
        $this->assertSame(15, $this->courseTotal());
        Bus::assertDispatched(EvaluateUserBadges::class, fn ($job) => $job->userId === $this->student->id);

        $second = $this->beginAttempt();
        $this->assertNotSame($first->id, $second->id);
        $this->submit($second);

        $this->assertSame(1, $this->pointRows());
        $this->assertSame(15, $this->courseTotal());
        $this->assertSame(1, $this->student->completedLessons()->whereKey($this->lesson()->id)->count());
    }

    public function test_timer_submit_also_completes_lesson_and_gives_points_once(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        SiteSetting::create(['site_name' => 'ruangstudi.id', 'points_for_assessment' => 10]);
        Bus::fake([EvaluateUserBadges::class]);
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');

        // Ujian ditinggal: listening 30 + reading 60 menit, ditutup timer setelah 11:30 + toleransi.
        Carbon::setTestNow('2026-12-01 11:31:00');
        $this->artisan('assessments:close-expired')->expectsOutput('Attempt ditutup: 1')->assertSuccessful();

        $this->assertSame(AssessmentAttempt::SUBMITTED_BY_TIMER, $attempt->fresh()->submitted_by);
        $this->assertTrue($this->student->completedLessons()->whereKey($this->lesson()->id)->exists());
        $this->assertSame(1, $this->pointRows());
        $this->assertSame(10, $this->courseTotal());
        Bus::assertDispatched(EvaluateUserBadges::class);

        // Siswa kembali dan menekan kirim, juga close-expired berikutnya: tidak ada poin kedua.
        $this->submit($attempt);
        $this->artisan('assessments:close-expired')->expectsOutput('Attempt ditutup: 0')->assertSuccessful();
        $this->assertSame(1, $this->pointRows());
        $this->assertSame(10, $this->courseTotal());
    }

    public function test_zero_point_setting_still_completes_lesson_without_point_row(): void
    {
        SiteSetting::create(['site_name' => 'ruangstudi.id', 'points_for_assessment' => 0]);
        $this->makeAssessment();
        $this->submit($this->beginAttempt());

        $this->assertTrue($this->student->completedLessons()->whereKey($this->lesson()->id)->exists());
        $this->assertSame(0, $this->pointRows());
    }

    public function test_tab_switch_is_recorded_for_own_running_attempt(): void
    {
        $this->makeAssessment(['tab_detection' => true]);
        $attempt = $this->beginAttempt();
        $url = route('student.assessment.tab_violation', $attempt);

        $this->asStudent()->get(route('student.assessment.take', $attempt))->assertOk()
            ->assertSee(json_encode($url), false);
        $this->asStudent()->get(route('student.assessment.start', $this->assessment))->assertOk()
            ->assertSee('perpindahan itu dicatat');

        $this->asStudent()->postJson($url)->assertOk()->assertJsonPath('tab_violations', 1);
        // Bentuk sendBeacon: form dengan _token.
        $this->asStudent()->post($url, ['_token' => 'x'])->assertOk()->assertJsonPath('tab_violations', 2);
        $this->assertSame(2, $attempt->fresh()->tab_violations);

        // Siswa lain tidak bisa menambah.
        $other = $this->makeStudent();
        $this->enroll($other, $this->lesson()->module->course);
        $this->asStudent($other)->postJson($url)->assertForbidden();

        // Setelah dikirim tidak berubah lagi.
        $this->submit($attempt);
        $this->asStudent()->postJson($url)->assertStatus(409);
        $this->assertSame(2, $attempt->fresh()->tab_violations);

        $route = Route::getRoutes()->getByName('student.assessment.tab_violation');
        $this->assertContains('throttle:30,1,assessment-tab', $route->gatherMiddleware());
    }

    public function test_tab_switch_is_ignored_when_detection_is_off(): void
    {
        $this->makeAssessment(['tab_detection' => false]);
        $attempt = $this->beginAttempt();

        $this->asStudent()->get(route('student.assessment.take', $attempt))->assertOk()
            ->assertSee('"tab_violation_url":null', false)
            ->assertDontSee('tab-violation', false);
        $this->asStudent()->get(route('student.assessment.start', $this->assessment))->assertOk()
            ->assertDontSee('perpindahan itu dicatat');

        $this->asStudent()->postJson(route('student.assessment.tab_violation', $attempt))->assertForbidden();
        $this->assertSame(0, $attempt->fresh()->tab_violations);
    }

    public function test_course_clone_copies_parts_bundles_and_conversion_without_attempts(): void
    {
        $conversion = ['listening' => [['min' => 0, 'max' => 2, 'value' => '6.0']]];
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM, 'conversion' => $conversion, 'tab_detection' => true]);
        $this->submit($this->beginAttempt());

        // Bundle kedua di reading lalu dihapus (soft delete): tidak ikut.
        $trashed = AssessmentBundle::factory()->create(['topic_id' => $this->bundles['reading']->topic_id]);
        $this->parts['reading']->bundles()->attach($trashed->id, ['position' => 2]);
        $trashed->delete();

        $course = $this->lesson()->module->course;
        $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor'])
            ->post(route('instructor.courses.clone', $course))
            ->assertSessionHas('success');

        $copy = Assessment::whereKeyNot($this->assessment->id)->sole();
        $this->assertSame($course->title.' (Salinan)', $copy->lesson->module->course->title);
        $this->assertSame($this->assessment->profile_key, $copy->profile_key);
        $this->assertSame(Assessment::KIND_EXAM, $copy->kind);
        $this->assertTrue($copy->tab_detection);
        $this->assertSame($conversion, $copy->conversion);
        $this->assertSame(0, $copy->attempts()->count());

        $parts = $copy->parts()->orderBy('position')->with('bundles')->get();
        $this->assertSame(
            [['listening', 'Listening', 1, 30], ['reading', 'Reading', 2, 60]],
            $parts->map(fn ($p) => [$p->section, $p->title, $p->position, $p->time_limit_minutes])->all()
        );
        $this->assertNotContains($this->parts['listening']->id, $parts->pluck('id'));

        // Bundle yang sama (bukan salinan), posisi pivot ikut.
        $this->assertSame([[$this->bundles['listening']->id, 1]], $parts[0]->bundles->map(fn ($b) => [$b->id, $b->pivot->position])->all());
        $this->assertSame([[$this->bundles['reading']->id, 1]], $parts[1]->bundles->map(fn ($b) => [$b->id, $b->pivot->position])->all());
        $this->assertSame(3, AssessmentBundle::withTrashed()->count());

        // Sumber tidak berubah.
        $this->assertSame(1, $this->assessment->attempts()->count());
        $this->assertSame(2, $this->parts['reading']->bundles()->withTrashed()->count());
    }
}
