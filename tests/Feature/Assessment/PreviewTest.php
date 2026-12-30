<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentBundle;
use App\Models\QuestionTopic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Run 9b: pratinjau instructor. Satu partial dengan halaman siswa, jawaban coba dinilai Grader, tanpa menulis DB.
 */
class PreviewTest extends TestCase
{
    use AttemptFixtures;
    use RefreshDatabase;

    private const TABLES = ['assessment_bundles', 'assessment_items', 'assessment_parts', 'assessment_part_bundles', 'assessment_attempts', 'assessment_answers', 'assessment_audio_plays', 'assessment_part_audio_plays', 'assessments'];

    private function asInstructor(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->instructor)->withSession(['active_role' => 'instructor']);
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return collect(self::TABLES)->mapWithKeys(fn ($t) => [$t => \DB::table($t)->count()])->all();
    }

    private function assertCountsUnchanged(array $before): void
    {
        foreach ($before as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
    }

    private function draftPayload(array $extra = []): array
    {
        return array_merge([
            'exam' => 'ielts',
            'section' => 'reading',
            'catalog_key' => 'ielts.reading.multiple_choice',
            'title' => 'Draf Bundle',
            'instructions' => '<b>Pilih</b><script>alert(2)</script>',
            'passage' => '<p onclick="x()">Teks bacaan draf</p>',
            'items' => [
                ['prompt' => 'Pertanyaan satu', 'options' => ['alpha', 'beta', 'gamma'], 'correct' => 'B', 'explanation' => 'Karena beta.'],
                ['prompt' => 'Pertanyaan dua', 'options' => ['x', 'y'], 'correct' => 'A'],
            ],
        ], $extra);
    }

    public function test_editor_draft_preview_renders_and_grades_without_writing_database(): void
    {
        $this->makeAssessment();
        $topic = $this->bundles['reading']->topic;
        Storage::fake('public');
        $before = $this->counts();
        $url = route('instructor.assessment-bank.bundles.preview', $topic);

        $html = $this->asInstructor()->postJson($url, $this->draftPayload())->assertOk()->json('html');
        $this->assertStringContainsString('Teks bacaan draf', $html);
        $this->assertStringContainsString('Pertanyaan satu', $html);
        $this->assertStringContainsString('rs-at__bundle--split', $html, 'tampilan siswa yang sama (bacaan di kiri)');
        $this->assertStringContainsString('data-preview-key', $html);
        $this->assertStringContainsString('Karena beta.', $html);
        $this->assertStringContainsString('data-grade-url="'.$url.'"', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('onclick', $html);

        $graded = $this->asInstructor()->postJson($url, $this->draftPayload(['responses' => ['1' => 'B', '2' => 'B']]))->assertOk();
        $graded->assertJsonPath('results.1.is_correct', true)
            ->assertJsonPath('results.2.is_correct', false)
            ->assertJsonPath('score', 1)
            ->assertJsonPath('max', 2);

        $this->assertCountsUnchanged($before);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_editor_draft_preview_uses_bundle_validation(): void
    {
        $this->makeAssessment();
        $topic = $this->bundles['reading']->topic;

        $this->asInstructor()->postJson(route('instructor.assessment-bank.bundles.preview', $topic), $this->draftPayload([
            'items' => [['prompt' => 'Q', 'options' => ['a', 'b'], 'correct' => 'D']],
        ]))->assertStatus(422)->assertJsonValidationErrors('items.0.correct');
    }

    public function test_saved_bundle_preview_shows_keys_only_to_owner_and_grades_without_saving(): void
    {
        $this->makeAssessment();
        $bundle = $this->bundles['listening'];
        $before = $this->counts();

        $res = $this->asInstructor()->getJson(route('instructor.assessment-bank.bundles.preview.show', $bundle))->assertOk();
        $res->assertJsonPath('title', $bundle->title);
        $html = $res->json('html');
        $this->assertStringContainsString(route('instructor.assessment-bank.bundles.audio', $bundle), $html);
        $this->assertStringContainsString('<strong>Kunci:</strong> B', $html);

        $this->asInstructor()->postJson(route('instructor.assessment-bank.bundles.preview.grade', $bundle), [
            'responses' => [$this->items['L1']->id => 'B', $this->items['L2']->id => 'A'],
        ])->assertOk()->assertJsonPath('score', 1)->assertJsonPath('max', 2);

        $this->assertCountsUnchanged($before);
    }

    public function test_other_instructor_gets_403_on_every_preview_endpoint(): void
    {
        $this->makeAssessment();
        $other = $this->makeInstructor();
        $topic = $this->bundles['reading']->topic;
        $bundle = $this->bundles['listening'];

        $this->asInstructor($other)->postJson(route('instructor.assessment-bank.bundles.preview', $topic), $this->draftPayload())->assertForbidden();
        $this->asInstructor($other)->getJson(route('instructor.assessment-bank.bundles.preview.show', $bundle))->assertForbidden();
        $this->asInstructor($other)->postJson(route('instructor.assessment-bank.bundles.preview.grade', $bundle), ['responses' => []])->assertForbidden();
        $this->asInstructor($other)->get(route('instructor.assessment-bank.bundles.audio', $bundle))->assertForbidden();
        $this->asInstructor($other)->get(route('instructor.assessments.preview', $this->assessment))->assertForbidden();
        $this->asInstructor($other)->postJson(route('instructor.assessments.preview.grade', $this->assessment), ['responses' => []])->assertForbidden();

        // Siswa juga tidak bisa.
        $this->actingAs($this->student)->withSession(['active_role' => 'student'])
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $bundle))->assertForbidden();
    }

    public function test_course_owner_can_preview_a_bundle_used_in_their_assessment_from_another_bank(): void
    {
        $this->makeAssessment();
        $bankOwner = $this->makeInstructor();
        $foreign = AssessmentBundle::factory()->create([
            'topic_id' => QuestionTopic::factory()->assessment()->create(['instructor_id' => $bankOwner->id])->id,
        ]);
        $this->parts['reading']->bundles()->attach($foreign->id, ['position' => 2]);

        $this->asInstructor()->getJson(route('instructor.assessment-bank.bundles.preview.show', $foreign))->assertOk();

        // Tidak dipakai kursus mana pun milik instructor ini: ditolak.
        $unused = AssessmentBundle::factory()->create(['topic_id' => $foreign->topic_id]);
        $this->asInstructor()->getJson(route('instructor.assessment-bank.bundles.preview.show', $unused))->assertForbidden();
    }

    public function test_assessment_preview_page_shows_final_numbering_and_grades_without_saving(): void
    {
        $this->makeAssessment(['kind' => \App\Models\Assessment::KIND_EXAM]);
        $before = $this->counts();

        $this->asInstructor()->get(route('instructor.assessments.preview', $this->assessment))->assertOk()
            ->assertSee('Pratinjau Assessment')
            ->assertSee('Part 1: Listening (30 menit)')
            ->assertSee('Part 2: Reading (60 menit)')
            ->assertSee('data-number="3"', false)
            ->assertSee('data-number="4-5"', false)
            ->assertSee('data-mode="exam"', false)
            ->assertSee('<strong>Kunci:</strong> library', false)
            ->assertSee('js/assessment-preview.js', false);

        $this->asInstructor()->postJson(route('instructor.assessments.preview.grade', $this->assessment), [
            'responses' => [
                $this->items['L1']->id => 'B',
                $this->items['R1']->id => 'Library',
                $this->items['R2']->id => ['A', 'B'],
            ],
        ])->assertOk()
            ->assertJsonPath('results.'.$this->items['R2']->id.'.points', 1)
            ->assertJsonPath('score', 3)
            ->assertJsonPath('max', 5);

        $this->assertCountsUnchanged($before);
    }

    public function test_preview_entry_points_are_on_bank_editor_manage_and_type_picker(): void
    {
        $this->makeAssessment();
        $bundle = $this->bundles['reading'];
        $topic = $bundle->topic;

        $this->asInstructor()->get(route('instructor.assessment-bank.bundles.index', $topic))->assertOk()
            ->assertSee('data-preview-open="'.route('instructor.assessment-bank.bundles.preview.show', $bundle).'"', false)
            ->assertSee('js/assessment-preview.js', false);

        $this->asInstructor()->get(route('instructor.assessment-bank.bundles.edit', $bundle))->assertOk()
            ->assertSee('data-editor-tab="preview"', false)
            ->assertSee('data-preview-url="'.route('instructor.assessment-bank.bundles.preview', $topic).'"', false)
            ->assertSee('data-bundle-id="'.$bundle->id.'"', false);

        $this->asInstructor()->get(route('instructor.assessments.manage', $this->assessment))->assertOk()
            ->assertSee(route('instructor.assessments.preview', $this->assessment), false)
            ->assertSee('data-preview-open="'.route('instructor.assessment-bank.bundles.preview.show', $this->bundles['listening']).'"', false);

        $this->asInstructor()->get(route('instructor.assessment-bank.bundles.create', [$topic, 'exam' => 'ielts', 'section' => 'reading']))->assertOk()
            ->assertSee('Lihat contoh tampilan siswa')
            ->assertSee('Contoh: ')
            ->assertSee('data-mechanism="match"', false)
            ->assertDontSee('data-preview-key', false);
    }

    public function test_student_take_page_has_no_preview_keys(): void
    {
        $this->makeAssessment(['reveal_answers' => true]);
        $attempt = $this->beginAttempt();

        $this->asStudent()->get(route('student.assessment.take', $attempt))->assertOk()
            ->assertDontSee('data-preview', false)
            ->assertDontSee('Kunci:')
            ->assertDontSee('assessment-preview.js', false);
    }

    public function test_draft_and_saved_bundle_preview_respect_custom_start_number(): void
    {
        $this->makeAssessment();
        $topic = $this->bundles['reading']->topic;
        $url = route('instructor.assessment-bank.bundles.preview', $topic);

        // Draft preview kartu soal (choice) dengan start_number = 6
        $cardHtml = $this->asInstructor()->postJson($url, $this->draftPayload([
            'settings' => ['start_number' => 6],
        ]))->assertOk()->json('html');
        $this->assertStringContainsString('data-number="6"', $cardHtml);
        $this->assertStringContainsString('data-number="7"', $cardHtml);
        $this->assertStringNotContainsString('data-number="1"', $cardHtml);

        // Draft preview inline_gaps dengan start_number = 6 -> tampil [6] dan [7], bukan [1]
        $inlinePayload = [
            'exam' => 'ielts',
            'section' => 'reading',
            'catalog_key' => 'ielts.reading.summary_completion',
            'title' => 'Draf Inline Gaps',
            'instructions' => 'Complete the summary.',
            'passage' => '<p>The canal opened in 1825 to carry timber.</p>',
            'settings' => ['start_number' => 6, 'max_words' => 2],
            'layout' => [
                'type' => 'inline_gaps',
                'title' => 'Canal History',
                'body' => '<p>Opened in {{0}} to carry {{1}}.</p>',
            ],
            'items' => [
                ['keys' => '1825'],
                ['keys' => 'timber'],
            ],
        ];
        $inlineDraftHtml = $this->asInstructor()->postJson($url, $inlinePayload)->assertOk()->json('html');
        $this->assertStringContainsString('[6]', $inlineDraftHtml);
        $this->assertStringContainsString('[7]', $inlineDraftHtml);
        $this->assertStringNotContainsString('[1]', $inlineDraftHtml);

        // Saved bundle preview (showBundle) juga memakai start_number = 6
        $this->asInstructor()->post(route('instructor.assessment-bank.bundles.store', $topic), $inlinePayload)
            ->assertSessionHasNoErrors();
        $savedInline = AssessmentBundle::where('title', 'Draf Inline Gaps')->firstOrFail();

        $savedInlineHtml = $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $savedInline))
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('[6]', $savedInlineHtml);
        $this->assertStringContainsString('[7]', $savedInlineHtml);
        $this->assertStringNotContainsString('[1]', $savedInlineHtml);

        // Saved bundle kartu soal dengan start_number = 6
        $savedCard = $this->bundles['listening'];
        $savedCard->update(['settings' => array_merge((array) $savedCard->settings, ['start_number' => 6])]);
        $savedCardHtml = $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $savedCard))
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('data-number="6"', $savedCardHtml);
        $this->assertStringContainsString('data-number="7"', $savedCardHtml);
        $this->assertStringNotContainsString('data-number="1"', $savedCardHtml);
    }

    public function test_preview_dialog_styles_hide_closed_dialog_over_bootstrap_reboot(): void
    {
        $this->makeAssessment();
        $topic = $this->bundles['reading']->topic;

        $this->asInstructor()->get(route('instructor.assessment-bank.bundles.index', $topic))
            ->assertOk()
            ->assertSee('.rs-pv-dialog:not([open]) { display: none; }', false)
            ->assertSee('margin: auto;', false);
    }

    public function test_writing_preview_hides_audio_controls_and_auto_grade_buttons(): void
    {
        $this->makeAssessment();
        $topic = $this->bundles['reading']->topic;
        $draftUrl = route('instructor.assessment-bank.bundles.preview', $topic);

        $writingPayload = [
            'exam' => 'ielts',
            'section' => 'writing',
            'catalog_key' => 'ielts.writing.task1_academic',
            'title' => 'IELTS Writing Task 1',
            'instructions' => 'Write at least 150 words.',
            'settings' => [
                'min_words' => 150,
                'key_points' => 'The chart compares water usage across three sectors.',
            ],
            'items' => [
                ['prompt' => '<p>Summarise the information by selecting and reporting the main features.</p>'],
            ],
        ];

        $draftHtml = $this->asInstructor()->postJson($draftUrl, $writingPayload)->assertOk()->json('html');
        $this->assertStringNotContainsString('Mode Latihan:', $draftHtml);
        $this->assertStringNotContainsString('data-preview-mode="exam"', $draftHtml);
        $this->assertStringNotContainsString('data-preview-grade', $draftHtml);
        $this->assertStringNotContainsString('data-preview-keys', $draftHtml);
        $this->assertStringNotContainsString('<strong>Kunci:</strong> -', $draftHtml);
        $this->assertStringContainsString('Soal Writing dinilai oleh instruktur / rubrik AI', $draftHtml);

        $this->asInstructor()->post(route('instructor.assessment-bank.bundles.store', $topic), $writingPayload)
            ->assertSessionHasNoErrors();
        $savedWriting = AssessmentBundle::where('title', 'IELTS Writing Task 1')->firstOrFail();

        $savedHtml = $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $savedWriting))
            ->assertOk()
            ->json('html');
        $this->assertStringNotContainsString('Mode Latihan:', $savedHtml);
        $this->assertStringNotContainsString('data-preview-grade', $savedHtml);
        $this->assertStringNotContainsString('data-preview-keys', $savedHtml);
        $this->assertStringContainsString('Soal Writing dinilai oleh instruktur / rubrik AI', $savedHtml);

        // Reading tanpa audio tetap punya tombol nilai & kunci, tapi tanpa teks audio.
        $readingHtml = $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $this->bundles['reading']))
            ->assertOk()
            ->json('html');
        $this->assertStringNotContainsString('Mode Latihan:', $readingHtml);
        $this->assertStringNotContainsString('data-preview-mode="exam"', $readingHtml);
        $this->assertStringContainsString('data-preview-grade', $readingHtml);
        $this->assertStringContainsString('data-preview-keys', $readingHtml);

        // Listening dengan audio tetap punya switcher Ujian/Latihan + keterangan audio + tombol nilai & kunci.
        $listeningHtml = $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $this->bundles['listening']))
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('data-preview-mode="exam"', $listeningHtml);
        $this->assertStringContainsString('Mode Latihan:', $listeningHtml);
        $this->assertStringContainsString('data-preview-grade', $listeningHtml);
        $this->assertStringContainsString('data-preview-keys', $listeningHtml);
    }
}
