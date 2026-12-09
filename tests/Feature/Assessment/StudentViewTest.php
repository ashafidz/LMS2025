<?php

namespace Tests\Feature\Assessment;

use App\Jobs\EvaluateWriting;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Run 8b: tampilan siswa. Kartu lesson, halaman persiapan + tes suara, halaman take tanpa kunci, hasil "perkiraan".
 */
class StudentViewTest extends TestCase
{
    use AttemptFixtures;
    use RefreshDatabase;

    private function lessonCard(): string
    {
        return $this->asStudent()
            ->getJson(route('student.lessons.content', $this->assessment->lesson))
            ->assertOk()
            ->json('html');
    }

    public function test_lesson_card_shows_summary_and_start_then_continue(): void
    {
        $this->makeAssessment(['max_attempts' => 3, 'kind' => Assessment::KIND_EXAM]);

        $html = $this->lessonCard();
        $this->assertStringContainsString(e($this->assessment->title), $html);
        $this->assertStringContainsString('Part 1: Listening', $html);
        $this->assertStringContainsString('30 menit', $html);
        $this->assertStringContainsString('Part 2: Reading', $html);
        $this->assertStringContainsString('60 menit', $html);
        $this->assertStringContainsString('Ujian', $html);
        $this->assertStringContainsString('3 dari 3', $html);
        $this->assertStringContainsString(route('student.assessment.start', $this->assessment), $html);
        $this->assertStringNotContainsString('Riwayat Pengerjaan', $html);

        $attempt = $this->beginAttempt();
        $html = $this->lessonCard();
        $this->assertStringContainsString('Lanjutkan', $html);
        $this->assertStringContainsString(route('student.assessment.take', $attempt), $html);
        $this->assertStringContainsString('2 dari 3', $html);
        $this->assertStringContainsString('Riwayat Pengerjaan', $html);

        $this->asStudent()->postJson(route('student.assessment.submit', $attempt))->assertOk();
        $html = $this->lessonCard();
        $this->assertStringContainsString('Coba Lagi', $html);
        $this->assertStringContainsString(route('student.assessment.result', $attempt), $html);
    }

    public function test_lesson_card_shows_closed_schedule_and_used_attempts(): void
    {
        $this->makeAssessment(['available_from' => now()->addDay()]);
        $this->assertStringContainsString('tidak tersedia saat ini', $this->lessonCard());

        $this->assessment->update(['available_from' => null, 'max_attempts' => 1]);
        AssessmentAttempt::factory()->submitted()->create(['assessment_id' => $this->assessment->id, 'student_id' => $this->student->id]);
        $this->assertStringContainsString('batas maksimal pengerjaan', $this->lessonCard());
    }

    public function test_start_page_has_rules_and_sound_test_for_listening(): void
    {
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);

        $this->asStudent()->get(route('student.assessment.start', $this->assessment))->assertOk()
            ->assertSee('Tes Suara')
            ->assertSee(asset('audio/test-tone.mp3'), false)
            ->assertSee('Saya mendengar suara tes dengan jelas.')
            ->assertSee('data-needs-sound-test="1"', false)
            ->assertSee('hanya bisa diputar satu kali')
            ->assertSee('js/assessment-start.js', false);

        $this->assertFileExists(public_path('audio/test-tone.mp3'));
        $this->assertFileExists(public_path('js/assessment-start.js'));
    }

    public function test_start_page_without_listening_has_no_sound_test(): void
    {
        $this->makeAssessment();
        $this->parts['listening']->delete();

        $this->asStudent()->get(route('student.assessment.start', $this->assessment))->assertOk()
            ->assertDontSee('Tes Suara')
            ->assertDontSee('data-needs-sound-test', false)
            ->assertSee('bisa dijeda dan diputar ulang');
    }

    public function test_take_page_renders_inputs_without_answer_keys(): void
    {
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM, 'reveal_answers' => true]);
        $attempt = $this->beginAttempt();

        $html = $this->asStudent()->get(route('student.assessment.take', $attempt))->assertOk()
            ->assertSee('js/assessment-take.js', false)
            ->assertSee('id="rs-at-timer"', false)
            ->assertSee('data-audio-bundle="'.$this->bundles['listening']->id.'"', false)
            ->assertSee('Audio hanya bisa diputar satu kali')
            ->assertSee('Pilih 2 jawaban.')
            ->assertSee('0/2 kata')
            ->getContent();

        foreach ($this->items as $item) {
            $this->assertStringContainsString('data-item-id="'.$item->id.'"', $html);
        }
        $this->assertStringContainsString('type="radio" name="rs-at-'.$this->items['L1']->id.'"', $html);
        $this->assertStringContainsString('type="checkbox" name="rs-at-'.$this->items['R2']->id.'"', $html);
        $this->assertMatchesRegularExpression('#data-item-id="'.$this->items['R1']->id.'"[^>]*data-max-words="2"#', $html);

        // Kunci tidak ada di HTML maupun data JSON, juga bila reveal_answers aktif.
        $this->assertStringNotContainsString('library', $html);
        $this->assertStringNotContainsString('"correct"', $html);
        $this->assertStringNotContainsString('&quot;correct&quot;', $html);
        $this->assertStringNotContainsString('"keys"', $html);
        $this->assertStringNotContainsString('explanation', $html);
    }

    public function test_take_page_has_mobile_reading_tabs_bottom_nav_drawer_and_no_audio_autoplay(): void
    {
        $this->makeAssessment(['kind' => Assessment::KIND_EXAM]);
        $attempt = $this->beginAttempt();

        $html = $this->asStudent()->get(route('student.assessment.take', $attempt))->assertOk()
            ->assertSee('class="rs-at__mobile-tabs"', false)
            ->assertSee('data-split-tab="passage"', false)
            ->assertSee('data-split-tab="questions"', false)
            ->assertSee('Bacaan')
            ->assertSee('Soal')
            ->assertSee('id="rs-at-nav-mobile-bar"', false)
            ->assertSee('id="rs-at-nav-toggle"', false)
            ->assertSee('id="rs-at-nav-close"', false)
            ->assertSee('id="rs-at-nav-backdrop"', false)
            ->assertSee('id="rs-at-timer"', false)
            ->assertSee('playsinline', false)
            ->getContent();

        $this->assertStringNotContainsString('autoplay', strtolower($html));
    }

    public function test_result_labels_estimate_and_hides_keys_without_reveal(): void
    {
        Queue::fake([EvaluateWriting::class]);

        $this->makeAssessment(['reveal_answers' => false, 'conversion' => [
            'listening' => [['min' => 0, 'max' => 2, 'value' => '6.0']],
            'reading' => [['min' => 0, 'max' => 3, 'value' => '6.5']],
        ]], withWriting: true);
        $attempt = $this->beginAttempt();
        $this->enter($attempt, 'reading');
        $this->save($attempt, [$this->items['R1']->id => 'library'])->assertOk();
        $this->asStudent()->postJson(route('student.assessment.submit', $attempt))->assertOk();

        $html = $this->asStudent()->get(route('student.assessment.result', $attempt))->assertOk()
            ->assertSee('Perkiraan')
            ->assertSee('hanya perkiraan, bukan skor resmi')
            ->assertSee('6.5')
            ->assertSee('Writing sedang dinilai')
            ->assertSee('Sedang dinilai')
            ->assertSee('Menunggu Writing')
            ->assertSee('Benar')
            ->assertSee('Tidak dijawab')
            ->assertDontSee('<th>Kunci</th>', false)
            ->getContent();
        $this->assertStringContainsString('library', $html, 'jawaban siswa sendiri tetap tampil');

        $this->assessment->update(['reveal_answers' => true]);
        $this->asStudent()->get(route('student.assessment.result', $attempt))->assertOk()
            ->assertSee('<th>Kunci</th>', false)
            ->assertSee('A, C');
    }
}
