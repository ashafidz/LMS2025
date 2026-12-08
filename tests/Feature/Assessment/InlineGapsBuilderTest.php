<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\AssessmentPart;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\QuestionTopic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Run 9c (K-19): builder visual inline_gaps (Form/Note/Summary Completion), validasi token {{i}},
 * render celah inline di halaman siswa & pratinjau, serta kompatibilitas mundur bundle fill lama (layout = null).
 */
class InlineGapsBuilderTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private QuestionTopic $topic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = $this->makeInstructor();
        $this->student = $this->makeStudent();
        $this->topic = QuestionTopic::factory()->assessment()->create(['instructor_id' => $this->instructor->id]);
    }

    private function asInstructor(): static
    {
        return $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor']);
    }

    private function asStudent(): static
    {
        return $this->actingAs($this->student)->withSession(['active_role' => 'student']);
    }

    private function inlinePayload(array $extra = []): array
    {
        return array_merge([
            'exam' => 'ielts',
            'section' => 'reading',
            'catalog_key' => 'ielts.reading.summary_completion',
            'title' => 'Summary Task',
            'instructions' => 'Complete the summary below.',
            'passage' => '<p>The canal opened in 1825 to carry timber and coal.</p>',
            'settings' => ['max_words' => 2, 'answer_format' => 'NO MORE THAN TWO WORDS'],
            'layout' => [
                'type' => 'inline_gaps',
                'title' => 'Canal History',
                'body' => '<p>The canal opened in {{0}} to carry {{1}} and coal.</p>',
            ],
            'items' => [
                ['keys' => "1825\neighteen twenty-five", 'explanation' => 'Tahun pembukaan kanal.'],
                ['keys' => 'timber', 'explanation' => 'Komoditas pertama.'],
            ],
        ], $extra);
    }

    public function test_store_update_and_duplicate_inline_gaps_bundle(): void
    {
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->inlinePayload([
                'layout' => [
                    'type' => 'inline_gaps',
                    'title' => 'Canal History',
                    'body' => '<p onclick="alert(1)">The canal opened in {{0}} to carry {{1}}.</p><script>alert(2)</script>',
                ],
            ]))
            ->assertSessionHasNoErrors();

        $bundle = AssessmentBundle::with('items')->firstOrFail();
        $this->assertSame('inline_gaps', $bundle->layout['type'] ?? null);
        $this->assertSame('Canal History', $bundle->layout['title'] ?? null);
        $this->assertStringContainsString('{{0}}', $bundle->layout['body']);
        $this->assertStringContainsString('{{1}}', $bundle->layout['body']);
        $this->assertStringNotContainsString('<script', $bundle->layout['body']);
        $this->assertStringNotContainsString('onclick', $bundle->layout['body']);

        $this->assertCount(2, $bundle->items);
        $this->assertSame([1, 2], $bundle->items->pluck('position')->all());
        $this->assertSame('The canal opened in ___ to carry ___.', $bundle->items[0]->prompt);
        $this->assertLessThanOrEqual(255, mb_strlen($bundle->items[0]->prompt));
        $this->assertSame(['1825', 'eighteen twenty-five'], $bundle->items[0]->answer['keys']);
        $this->assertSame(2, $bundle->items[0]->answer['max_words']);

        // Update dengan celah disisipkan di tengah (3 item) + uji entitas HTML tidak jadi tag aktif di prompt
        $this->asInstructor()
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), $this->inlinePayload([
                'layout' => [
                    'type' => 'inline_gaps',
                    'title' => 'Updated Box',
                    'body' => '<ul><li>Built in {{0}} &lt;img src=x onerror=alert(1)&gt;</li><li>Carried {{1}} and {{2}}</li></ul>',
                ],
                'items' => [
                    ['keys' => '1825'],
                    ['keys' => 'timber'],
                    ['keys' => 'coal'],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $bundle->refresh()->load('items');
        $this->assertSame('Updated Box', $bundle->layout['title']);
        $this->assertCount(3, $bundle->items);
        $this->assertSame('Built in ___ &lt;img src=x onerror=alert(1)&gt;', $bundle->items[0]->prompt);
        $this->assertStringNotContainsString('<img', $bundle->items[0]->prompt);
        $this->assertSame(['Carried ___ and ___', 'Carried ___ and ___'], $bundle->items->slice(1)->pluck('prompt')->values()->all());

        // Duplicate menyalin layout beserta items
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.duplicate', $bundle))
            ->assertSessionHas('success');

        $copy = AssessmentBundle::where('id', '!=', $bundle->id)->with('items')->firstOrFail();
        $this->assertSame($bundle->layout, $copy->layout);
        $this->assertCount(3, $copy->items);
    }

    public function test_validation_rejects_invalid_tokens_data_images_and_oversized_body(): void
    {
        $url = route('instructor.assessment-bank.bundles.store', $this->topic);

        // Tanpa token celah
        $this->asInstructor()->post($url, $this->inlinePayload([
            'layout' => ['type' => 'inline_gaps', 'title' => null, 'body' => '<p>Tidak ada celah.</p>'],
            'items' => [['keys' => 'satu']],
        ]))->assertSessionHasErrors('layout.body');

        // Token duplikat
        $this->asInstructor()->post($url, $this->inlinePayload([
            'layout' => ['type' => 'inline_gaps', 'title' => null, 'body' => '<p>{{0}} dan {{0}}</p>'],
            'items' => [['keys' => 'a'], ['keys' => 'b']],
        ]))->assertSessionHasErrors('layout.body');

        // Token lompat / urutan salah
        $this->asInstructor()->post($url, $this->inlinePayload([
            'layout' => ['type' => 'inline_gaps', 'title' => null, 'body' => '<p>{{1}} lalu {{0}}</p>'],
        ]))->assertSessionHasErrors('layout.body');

        // Jumlah token tidak sama dengan jumlah items
        $this->asInstructor()->post($url, $this->inlinePayload([
            'layout' => ['type' => 'inline_gaps', 'title' => null, 'body' => '<p>Hanya {{0}}</p>'],
        ]))->assertSessionHasErrors('layout.body');

        // Gambar base64 ditolak
        $this->asInstructor()->post($url, $this->inlinePayload([
            'layout' => ['type' => 'inline_gaps', 'title' => null, 'body' => '<p>{{0}} <img src="data:image/png;base64,AAAA"> {{1}}</p>'],
        ]))->assertSessionHasErrors('layout.body');

        // Body lebih dari 200 KB ditolak
        $this->asInstructor()->post($url, $this->inlinePayload([
            'layout' => ['type' => 'inline_gaps', 'title' => null, 'body' => '<p>{{0}} '.str_repeat('a', 204801).' {{1}}</p>'],
        ]))->assertSessionHasErrors('layout.body');

        $this->assertSame(0, AssessmentBundle::count());
    }

    public function test_editor_loads_builder_and_recovers_old_layout_on_validation_error(): void
    {
        $this->asInstructor()
            ->get(route('instructor.assessment-bank.bundles.create', [
                $this->topic,
                'exam' => 'ielts',
                'section' => 'listening',
                'type' => 'ielts.listening.form_completion',
            ]))
            ->assertOk()
            ->assertSee('jodit.min.js', false)
            ->assertSee('assessment-bundle-builders.js', false)
            ->assertSee('+ Sisip Kotak Kosong');

        // Submit gagal validasi (title kosong): redirect kembali dengan old('layout') terpasang di form
        $formUrl = route('instructor.assessment-bank.bundles.create', [
            $this->topic,
            'exam' => 'ielts',
            'section' => 'listening',
            'type' => 'ielts.listening.form_completion',
        ]);

        $this->asInstructor()->from($formUrl)
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'listening',
                'catalog_key' => 'ielts.listening.form_completion',
                'title' => '',
                'layout' => [
                    'type' => 'inline_gaps',
                    'title' => 'Guest Form',
                    'body' => '<p>Surname: {{0}}</p>',
                ],
                'items' => [['keys' => 'Carter']],
            ])
            ->assertRedirect($formUrl)
            ->assertSessionHasErrors('title');

        $this->asInstructor()->get($formUrl)
            ->assertOk()
            ->assertSee('Guest Form')
            ->assertSee('Surname: {{0}}');

        // Step 3 pemilih tipe menampilkan contoh visual inline_gaps
        $this->asInstructor()
            ->get(route('instructor.assessment-bank.bundles.create', [
                $this->topic,
                'exam' => 'ielts',
                'section' => 'reading',
            ]))
            ->assertOk()
            ->assertSee('rs-at__box--notes', false)
            ->assertSee('rs-at__gap-input', false);
    }

    public function test_student_take_submit_preview_and_legacy_fill_compatibility(): void
    {
        // Bundle 1: inline_gaps baru
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->inlinePayload())
            ->assertSessionHasNoErrors();
        $inlineBundle = AssessmentBundle::with('items')->firstOrFail();

        // Bundle 2: fill lama (layout = null, sentence_completion)
        $legacyBundle = AssessmentBundle::factory()->create([
            'topic_id' => $this->topic->id,
            'catalog_key' => 'ielts.reading.sentence_completion',
            'layout' => null,
            'settings' => ['max_words' => 2],
        ]);
        $legacyItem = AssessmentItem::factory()->fill(['harbour'], 2)->create([
            'bundle_id' => $legacyBundle->id,
            'position' => 1,
            'prompt' => '<p>Ships arrived at the ___.</p>',
        ]);

        // Rangkai Assessment
        $course = Course::factory()->create(['instructor_id' => $this->instructor->id]);
        $module = Module::factory()->create(['course_id' => $course->id, 'points_required' => 0]);
        $this->enroll($this->student, $course);

        $assessment = Assessment::factory()->create(['reveal_answers' => true]);
        Lesson::factory()->create([
            'module_id' => $module->id,
            'lessonable_id' => $assessment->id,
            'lessonable_type' => Assessment::class,
        ]);
        $part = AssessmentPart::factory()->create([
            'assessment_id' => $assessment->id,
            'section' => 'reading',
            'title' => 'Reading',
            'position' => 1,
        ]);
        $part->bundles()->attach($inlineBundle->id, ['position' => 1]);
        $part->bundles()->attach($legacyBundle->id, ['position' => 2]);

        // Editor bundle terkunci menampilkan mode baca saja
        $this->asInstructor()
            ->get(route('instructor.assessment-bank.bundles.edit', $inlineBundle))
            ->assertOk()
            ->assertSee('data-locked="1"', false)
            ->assertDontSee('Simpan Bundle');

        // Pratinjau draf & tersimpan + grade
        $draftHtml = $this->asInstructor()
            ->postJson(route('instructor.assessment-bank.bundles.preview', $this->topic), $this->inlinePayload())
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('rs-at__gap', $draftHtml);
        $this->assertStringContainsString('data-preview-result-for="1"', $draftHtml);
        $this->assertStringContainsString('data-preview-key', $draftHtml);

        $savedPreview = $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $inlineBundle))
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('rs-at__gap', $savedPreview);
        $this->assertStringContainsString('data-preview-result-for="'.$inlineBundle->items[0]->id.'"', $savedPreview);

        $this->asInstructor()
            ->postJson(route('instructor.assessment-bank.bundles.preview.grade', $inlineBundle), [
                'responses' => [
                    $inlineBundle->items[0]->id => '1825',
                    $inlineBundle->items[1]->id => 'stone',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('results.'.$inlineBundle->items[0]->id.'.is_correct', true)
            ->assertJsonPath('results.'.$inlineBundle->items[1]->id.'.is_correct', false)
            ->assertJsonPath('score', 1)
            ->assertJsonPath('max', 2);

        // Siswa take + jawab + submit
        $this->asStudent()->post(route('student.assessment.begin', $assessment))->assertRedirect();
        $attempt = AssessmentAttempt::where('student_id', $this->student->id)->latest('id')->firstOrFail();

        $takeHtml = $this->asStudent()->get(route('student.assessment.take', $attempt))->assertOk()->getContent();
        $this->assertStringContainsString('class="rs-at__gap"', $takeHtml);
        $this->assertStringContainsString('data-flag-compact="1"', $takeHtml);
        $this->assertStringContainsString('Canal History', $takeHtml);
        // Bundle fill lama tetap merender kartu biasa
        $this->assertStringContainsString('id="rs-at-item-'.$legacyItem->id.'"', $takeHtml);
        $this->assertStringContainsString('class="rs-at__item"', $takeHtml);
        // Tidak ada kunci bocor di take
        $this->assertStringNotContainsString('eighteen twenty-five', $takeHtml);
        $this->assertStringNotContainsString('Tahun pembukaan kanal', $takeHtml);
        $this->assertStringNotContainsString('Komoditas pertama', $takeHtml);
        $this->assertStringNotContainsString('"keys"', $takeHtml);

        $this->asStudent()->postJson(route('student.assessment.part.enter', [$attempt, $part->id]))->assertOk();
        $this->asStudent()->patchJson(route('student.assessment.answers', $attempt), [
            'answers' => [
                $inlineBundle->items[0]->id => 'eighteen twenty-five',
                $inlineBundle->items[1]->id => 'timber',
                $legacyItem->id => 'harbour',
            ],
        ])->assertOk();

        $this->asStudent()->postJson(route('student.assessment.submit', $attempt))->assertOk();
        $attempt->refresh();
        $this->assertSame('3.00', (string) $attempt->total_points);
        $this->assertSame('3.00', (string) $attempt->max_points);
    }
}
