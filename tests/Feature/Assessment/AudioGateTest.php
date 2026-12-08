<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAudioPlay;
use App\Models\AssessmentBundle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Run 8a: izin putar audio. Ujian sekali per bundle (juga setelah refresh), latihan selalu boleh,
 * file hanya lewat URL bertanda tangan milik attempt sendiri, dengan dukungan Range.
 */
class AudioGateTest extends TestCase
{
    use AttemptFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::disk('local')->put('assessment-audio/test.mp3', str_repeat('0123456789', 100));
    }

    private function startAudio($attempt, ?AssessmentBundle $bundle = null, $user = null)
    {
        return $this->asStudent($user)->postJson(route('student.assessment.audio.start', [$attempt, $bundle ?? $this->bundles['listening']]));
    }

    public function test_exam_audio_plays_once_even_after_refresh(): void
    {
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');

        $this->startAudio($attempt)->assertOk()->assertJsonStructure(['url', 'expires_at']);
        $this->startAudio($attempt)->assertStatus(409)->assertJsonPath('message', 'Audio sudah diputar.');

        // "Refresh": halaman take dimuat ulang, data menandai audio sudah diputar, dan server tetap menolak.
        $page = $this->asStudent()->get(route('student.assessment.take', $attempt))->assertOk()->getContent();
        preg_match('#id="assessment-data">(.*?)</script>#s', $page, $m);
        $this->assertTrue(json_decode($m[1], true)['parts'][0]['bundles'][0]['audio_played']);
        $this->startAudio($attempt)->assertStatus(409);

        $this->assertSame(1, AssessmentAudioPlay::where('attempt_id', $attempt->id)->count());
    }

    public function test_exam_second_play_is_blocked_by_unique_row(): void
    {
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');

        // Baris dari request lain yang datang bersamaan sudah tersimpan: insert kedua kena unique, bukan 500.
        AssessmentAudioPlay::create(['attempt_id' => $attempt->id, 'bundle_id' => $this->bundles['listening']->id, 'started_at' => now()]);

        $this->startAudio($attempt)->assertStatus(409)->assertJsonPath('message', 'Audio sudah diputar.');
    }

    public function test_practice_audio_is_always_allowed(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');

        $this->startAudio($attempt)->assertOk();
        $this->startAudio($attempt)->assertOk();
        $this->assertSame(0, AssessmentAudioPlay::count());
    }

    public function test_signed_url_serves_file_with_range_and_expires(): void
    {
        $this->freezeSecond();
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');
        $url = $this->startAudio($attempt)->json('url');

        $full = $this->asStudent()->get($url)->assertOk();
        $this->assertSame('audio/mpeg', $full->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $full->headers->get('Cache-Control'));

        $this->asStudent()->get($url, ['Range' => 'bytes=0-9'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-9/1000')
            ->assertHeader('Content-Length', '10');

        // Berlaku durasi (300 detik) + 120 detik.
        $this->travel(421)->seconds();
        $this->asStudent()->get($url)->assertForbidden();
    }

    public function test_unsigned_or_foreign_url_is_forbidden(): void
    {
        $this->makeAssessment();
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');
        $url = $this->startAudio($attempt)->json('url');

        $this->asStudent()->get(route('student.assessment.audio.play', [$attempt, $this->bundles['listening']]))->assertForbidden();
        $this->asStudent()->get($url.'x')->assertForbidden();

        // URL yang bocor tidak bisa dipakai siswa lain.
        $this->asStudent($this->makeStudent())->get($url)->assertForbidden();
    }

    public function test_audio_requires_entered_open_part_and_bundle_of_this_assessment(): void
    {
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();

        $this->startAudio($attempt)->assertStatus(409);

        $this->enter($attempt, 'listening');
        $foreign = AssessmentBundle::factory()->listening()->create();
        $this->startAudio($attempt, $foreign)->assertNotFound();
        $this->startAudio($attempt, $this->bundles['reading'])->assertNotFound();

        $this->enter($attempt, 'reading');
        $this->startAudio($attempt)->assertStatus(409)->assertJsonPath('message', 'Part ini sudah ditutup.');
        $this->assertSame(0, AssessmentAudioPlay::count());
    }

    public function test_other_student_cannot_start_audio(): void
    {
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');

        $this->startAudio($attempt, null, $this->makeStudent())->assertForbidden();
        $this->assertSame(0, AssessmentAudioPlay::count());
    }
}
