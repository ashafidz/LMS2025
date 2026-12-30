<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\AssessmentPart;
use App\Models\AssessmentPartAudioPlay;
use App\Services\Assessment\AudioUploads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Tahap 3 Bagian 3 (Poin 2): Listening 1 audio untuk multi-tipe soal (shared audio di level AssessmentPart).
 */
class SharedPartAudioTest extends TestCase
{
    use AttemptFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::disk('local')->put('assessment-audio/shared-part.mp3', str_repeat('0123456789', 100));
        Storage::disk('local')->put('assessment-audio/test.mp3', str_repeat('abcdefghij', 50));
    }

    private function asInstructor($user = null): static
    {
        return $this->actingAs($user ?? $this->instructor)->withSession(['active_role' => 'instructor']);
    }

    private function attachSecondListeningBundle(AssessmentPart $part, ?string $audioPath = null): AssessmentBundle
    {
        $second = AssessmentBundle::factory()->create([
            'topic_id' => $this->bundles['listening']->topic_id,
            'exam' => 'ielts',
            'section' => 'listening',
            'catalog_key' => 'ielts.listening.sentence_completion',
            'title' => 'Sentence Completion Q18-20',
            'audio_path' => $audioPath,
            'audio_duration_sec' => $audioPath ? 180 : null,
        ]);
        AssessmentItem::factory()->create([
            'bundle_id' => $second->id,
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_FILL,
            'prompt' => 'Complete the sentence: ___',
            'answer' => ['accepted' => ['library']],
        ]);
        $part->bundles()->attach($second->id, ['position' => 2]);

        return $second;
    }

    public function test_instructor_can_attach_stream_and_remove_shared_part_audio(): void
    {
        $this->makeAssessment();
        $part = $this->parts['listening'];
        $otherInstructor = $this->makeInstructor();

        // Token milik user lain ditolak validasi.
        $foreignToken = AudioUploads::issueToken($otherInstructor->id, 'assessment-audio/shared-part.mp3', 'shared.mp3');
        $this->asInstructor()
            ->put(route('instructor.assessments.parts.update', [$this->assessment, $part]), [
                'time_limit_minutes' => 30,
                'audio_token' => $foreignToken,
            ])
            ->assertSessionHasErrors('audio_token');
        $this->assertNull($part->fresh()->audio_path);

        // Token milik instructor sendiri tersimpan.
        $token = AudioUploads::issueToken($this->instructor->id, 'assessment-audio/shared-part.mp3', 'shared.mp3');
        $this->asInstructor()
            ->put(route('instructor.assessments.parts.update', [$this->assessment, $part]), [
                'time_limit_minutes' => 30,
                'audio_token' => $token,
                'audio_duration_sec' => 240,
            ])
            ->assertRedirect();

        $part->refresh();
        $this->assertSame('assessment-audio/shared-part.mp3', $part->audio_path);
        $this->assertSame(240, $part->audio_duration_sec);

        // Halaman manage menampilkan penanda Audio bersama & pemutar audio part.
        $this->asInstructor()
            ->get(route('instructor.assessments.manage', $this->assessment))
            ->assertOk()
            ->assertSee('Audio bersama')
            ->assertSee(route('instructor.assessments.parts.audio', [$this->assessment, $part]), false);

        // Pemilik kursus bisa memutar audio part; instructor lain ditolak 403.
        $this->asInstructor()
            ->get(route('instructor.assessments.parts.audio', [$this->assessment, $part]))
            ->assertOk()
            ->assertHeader('Content-Type', 'audio/mpeg');
        $this->asInstructor($otherInstructor)
            ->get(route('instructor.assessments.parts.audio', [$this->assessment, $part]))
            ->assertForbidden();

        // Instructor dapat menghapus audio bersama.
        $this->asInstructor()
            ->put(route('instructor.assessments.parts.update', [$this->assessment, $part]), [
                'time_limit_minutes' => 30,
                'remove_audio' => '1',
            ])
            ->assertRedirect();
        $this->assertNull($part->fresh()->audio_path);
        $this->assertNull($part->fresh()->audio_duration_sec);
    }

    public function test_preview_shows_shared_part_audio_and_hides_bundle_audio(): void
    {
        $this->makeAssessment();
        $part = $this->parts['listening'];
        $this->attachSecondListeningBundle($part, 'assessment-audio/test.mp3');
        $part->update([
            'audio_path' => 'assessment-audio/shared-part.mp3',
            'audio_duration_sec' => 240,
        ]);

        $response = $this->asInstructor()
            ->get(route('instructor.assessments.preview', $this->assessment))
            ->assertOk();

        $html = $response->getContent();
        $this->assertStringContainsString('data-part-preview-audio', $html);
        $this->assertStringContainsString(route('instructor.assessments.parts.audio', [$this->assessment, $part]), $html);
        $this->assertStringContainsString('data-preview-mode="exam"', $html);
        // Audio per-bundle tidak dirender ketika part memakai audio bersama.
        $this->assertStringNotContainsString(route('instructor.assessment-bank.bundles.audio', $this->bundles['listening']), $html);
    }

    public function test_exam_shared_part_audio_plays_once_across_multiple_bundles_and_blocks_bundle_bypass(): void
    {
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $part = $this->parts['listening'];
        $this->attachSecondListeningBundle($part, null);
        $part->update([
            'audio_path' => 'assessment-audio/shared-part.mp3',
            'audio_duration_sec' => 240,
        ]);

        $attempt = $this->beginAttempt();

        // Sebelum masuk part: ditolak 409.
        $this->asStudent()
            ->postJson(route('student.assessment.part.audio.start', [$attempt, $part]))
            ->assertStatus(409);

        $this->enter($attempt, 'listening');

        // Halaman take merender 1 player audio part dan menyembunyikan audio per-bundle.
        $takeHtml = $this->asStudent()
            ->get(route('student.assessment.take', $attempt))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-audio-part="'.$part->id.'"', $takeHtml);
        $this->assertStringNotContainsString('data-audio-bundle="'.$this->bundles['listening']->id.'"', $takeHtml);

        // Putaran pertama berhasil; putaran kedua ditolak 409.
        $first = $this->asStudent()
            ->postJson(route('student.assessment.part.audio.start', [$attempt, $part]))
            ->assertOk()
            ->assertJsonStructure(['url', 'expires_at']);
        $this->asStudent()
            ->postJson(route('student.assessment.part.audio.start', [$attempt, $part]))
            ->assertStatus(409)
            ->assertJsonPath('message', 'Audio sudah diputar.');

        $this->assertSame(1, AssessmentPartAudioPlay::where('attempt_id', $attempt->id)->count());

        // Refresh: payload menandai audio part sudah diputar.
        $reloaded = $this->asStudent()->get(route('student.assessment.take', $attempt))->assertOk()->getContent();
        preg_match('#id="assessment-data">(.*?)</script>#s', $reloaded, $m);
        $payload = json_decode($m[1], true);
        $this->assertTrue($payload['parts'][0]['has_audio']);
        $this->assertTrue($payload['parts'][0]['audio_played']);
        $this->assertFalse($payload['parts'][0]['bundles'][0]['has_audio']);

        // Endpoint audio bundle tidak bisa dipakai untuk memotong aturan 1x putar saat part punya audio bersama.
        $this->asStudent()
            ->postJson(route('student.assessment.audio.start', [$attempt, $this->bundles['listening']]))
            ->assertNotFound();

        // Signed URL melayani file dengan Range, tanpa cache publik, dan ditolak untuk siswa lain.
        $url = $first->json('url');
        $full = $this->asStudent()->get($url)->assertOk();
        $this->assertSame('audio/mpeg', $full->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $full->headers->get('Cache-Control'));

        $this->asStudent()->get($url, ['Range' => 'bytes=0-9'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-9/1000');

        $this->asStudent($this->makeStudent())->get($url)->assertForbidden();
        $this->asStudent()->get(route('student.assessment.part.audio.play', [$attempt, $part]))->assertForbidden();

        // Setelah part ditutup, start ditolak 409.
        $this->enter($attempt, 'reading');
        $this->asStudent()
            ->postJson(route('student.assessment.part.audio.start', [$attempt, $part]))
            ->assertStatus(409)
            ->assertJsonPath('message', 'Part ini sudah ditutup.');
    }

    public function test_practice_shared_part_audio_allows_replays_without_lock_row(): void
    {
        $this->freezeSecond();
        $this->makeAssessment(['kind' => Assessment::KIND_PRACTICE]);
        $part = $this->parts['listening'];
        $part->update([
            'audio_path' => 'assessment-audio/shared-part.mp3',
            'audio_duration_sec' => 120,
        ]);

        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'listening');

        $url = $this->asStudent()
            ->postJson(route('student.assessment.part.audio.start', [$attempt, $part]))
            ->assertOk()
            ->json('url');
        $this->asStudent()
            ->postJson(route('student.assessment.part.audio.start', [$attempt, $part]))
            ->assertOk();
        $this->assertSame(0, AssessmentPartAudioPlay::count());

        // URL kedaluwarsa setelah durasi (120s) + EXTRA_SECONDS (120s).
        $this->travel(241)->seconds();
        $this->asStudent()->get($url)->assertForbidden();
    }

    public function test_prune_media_preserves_audio_referenced_by_assessment_part(): void
    {
        $this->makeAssessment();
        $this->parts['listening']->update([
            'audio_path' => 'assessment-audio/shared-part.mp3',
            'audio_duration_sec' => 240,
        ]);
        Storage::disk('local')->put('assessment-audio/orphan.mp3', 'old');
        // Set mtime kedua file ke 2 hari lalu agar melewati grace period 24 jam.
        $old = time() - 172800;
        touch(Storage::disk('local')->path('assessment-audio/shared-part.mp3'), $old);
        touch(Storage::disk('local')->path('assessment-audio/orphan.mp3'), $old);

        $this->artisan('files:prune-course-media')->assertSuccessful();

        $this->assertTrue(Storage::disk('local')->exists('assessment-audio/shared-part.mp3'));
        $this->assertFalse(Storage::disk('local')->exists('assessment-audio/orphan.mp3'));
    }
}
