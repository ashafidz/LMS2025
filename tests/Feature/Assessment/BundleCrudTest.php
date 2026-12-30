<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\AssessmentPart;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\QuestionTopic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BundleCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private QuestionTopic $topic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = $this->makeInstructor();
        $this->topic = QuestionTopic::factory()->assessment()->create(['instructor_id' => $this->instructor->id]);
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['active_role' => 'instructor']);
    }

    private function store(array $payload, ?QuestionTopic $topic = null)
    {
        return $this->as($this->instructor)
            ->post(route('instructor.assessment-bank.bundles.store', $topic ?? $this->topic), $payload);
    }

    private function base(string $exam, string $section, string $key, array $extra = []): array
    {
        return array_merge([
            'exam' => $exam,
            'section' => $section,
            'catalog_key' => $key,
            'title' => 'Bundle Uji',
            'instructions' => 'Choose the correct letter.',
        ], $extra);
    }

    private function onlyBundle(): AssessmentBundle
    {
        $this->assertSame(1, AssessmentBundle::count());

        return AssessmentBundle::with('items')->first();
    }

    private function lock(AssessmentBundle $bundle, string $title = 'Mock Test 1'): Course
    {
        $assessment = Assessment::factory()->create(['title' => $title]);
        $part = AssessmentPart::factory()->create(['assessment_id' => $assessment->id]);
        $part->bundles()->attach($bundle->id, ['position' => 1]);

        $course = Course::factory()->create([
            'instructor_id' => $this->instructor->id,
            'category_id' => CourseCategory::factory()->create()->id,
        ]);
        $module = Module::factory()->create(['course_id' => $course->id]);
        Lesson::factory()->create([
            'module_id' => $module->id,
            'lessonable_id' => $assessment->id,
            'lessonable_type' => Assessment::class,
        ]);

        return $course;
    }

    private function choiceBundle(): AssessmentBundle
    {
        $this->store($this->base('ielts', 'reading', 'ielts.reading.multiple_choice', [
            'passage' => '<p>Teks bacaan.</p>',
            'items' => [['prompt' => 'Q1', 'options' => ['a', 'b', 'c'], 'correct' => 'B']],
        ]))->assertSessionHasNoErrors();

        return $this->onlyBundle();
    }

    // ---------- pemilih tipe ----------

    public function test_type_picker_walks_exam_section_type_and_hides_unsupported_types(): void
    {
        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.create', $this->topic))
            ->assertOk()->assertSee('IELTS')->assertSee('Custom');

        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.create', [$this->topic, 'exam' => 'ielts']))
            ->assertOk()->assertSee('Listening')->assertSee('Reading')->assertSee('Writing');

        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.create', [$this->topic, 'exam' => 'ielts', 'section' => 'reading']))
            ->assertOk()
            ->assertSee('Matching')
            ->assertDontSee('Matching Headings')
            ->assertDontSee('Matching Information')
            ->assertDontSee('Matching Features')
            ->assertDontSee('Matching Sentence Endings')
            ->assertSee('ielts.org', false);

        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.create', [$this->topic, 'exam' => 'ielts', 'section' => 'reading', 'type' => 'ielts.reading.matching_headings']))
            ->assertOk()
            ->assertSee('Choose the correct heading for each paragraph')
            ->assertSee('assessment-bundle-editor.js', false)
            ->assertSee('data-assessment-rich', false);

        // Writing (Run 10) sekarang bisa dipilih lewat URL
        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.create', [$this->topic, 'exam' => 'ielts', 'section' => 'writing', 'type' => 'ielts.writing.task2']))
            ->assertOk()->assertSee('assessment-bundle-editor.js', false);

        // Tipe yang tidak dikenal tidak bisa dipilih lewat URL
        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.create', [$this->topic, 'exam' => 'ielts', 'section' => 'writing', 'type' => 'ielts.writing.unknown']))
            ->assertOk()->assertDontSee('assessment-bundle-editor.js', false);
    }

    public function test_listening_editor_shows_audio_upload_field(): void
    {
        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.create', [$this->topic, 'exam' => 'ielts', 'section' => 'listening', 'type' => 'ielts.listening.sentence_completion']))
            ->assertOk()
            ->assertSee('data-audio-upload', false)
            ->assertSee('assessment-audio-upload.js', false)
            ->assertDontSee('data-assessment-rich', false);
    }

    public function test_reading_editor_has_no_audio_field(): void
    {
        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.create', [$this->topic, 'exam' => 'ielts', 'section' => 'reading', 'type' => 'ielts.reading.multiple_choice']))
            ->assertOk()
            ->assertDontSee('data-audio-upload', false)
            ->assertDontSee('assessment-audio-upload.js', false);
    }

    // ---------- simpan per mechanism ----------

    public function test_choice_bundle_is_stored_with_letter_options(): void
    {
        $bundle = $this->choiceBundle();

        $this->assertSame('choice', $bundle->items[0]->mechanism);
        $this->assertSame('passage', $bundle->stimulus_type);
        $this->assertSame('ielts', $bundle->exam);
        $this->assertSame('reading', $bundle->section);
        $this->assertSame([
            ['letter' => 'A', 'text' => 'a'],
            ['letter' => 'B', 'text' => 'b'],
            ['letter' => 'C', 'text' => 'c'],
        ], $bundle->items[0]->options);
        $this->assertSame(['correct' => 'B'], $bundle->items[0]->answer);
        $this->assertSame('1.00', $bundle->items[0]->points);
    }

    public function test_tfng_preset_uses_fixed_options(): void
    {
        $this->store($this->base('ielts', 'reading', 'ielts.reading.true_false_not_given', [
            'passage' => '<p>Teks.</p>',
            'items' => [['prompt' => 'Statement', 'options' => ['hacked', 'x'], 'correct' => 'C']],
        ]))->assertSessionHasNoErrors();

        $bundle = $this->onlyBundle();
        $this->assertSame('tfng', $bundle->settings['preset']);
        $this->assertSame(['TRUE', 'FALSE', 'NOT GIVEN'], array_column($bundle->items[0]->options, 'text'));
        $this->assertSame(['correct' => 'C'], $bundle->items[0]->answer);
    }

    public function test_fill_bundle_stores_keys_and_max_words(): void
    {
        $this->store($this->base('ielts', 'listening', 'ielts.listening.sentence_completion', [
            'settings' => ['max_words' => 2, 'answer_format' => 'NO MORE THAN TWO WORDS'],
            'items' => [['prompt' => 'Colour of the door: ___', 'keys' => "colour\ncolor\nColour."]],
        ]))->assertSessionHasNoErrors();

        $bundle = $this->onlyBundle();
        $this->assertSame('audio', $bundle->stimulus_type);
        $this->assertNull($bundle->passage);
        $this->assertSame(2, $bundle->settings['max_words']);
        $this->assertSame('NO MORE THAN TWO WORDS', $bundle->settings['answer_format']);
        $this->assertSame(['keys' => ['colour', 'color'], 'max_words' => 2], $bundle->items[0]->answer);
        $this->assertNull($bundle->items[0]->options);
    }

    public function test_multi_pick_points_equal_choose(): void
    {
        $this->store($this->base('ielts', 'listening', 'ielts.listening.multiple_choice_multi', [
            'items' => [['prompt' => 'Which THREE?', 'options' => ['a', 'b', 'c', 'd', 'e'], 'choose' => 3, 'correct' => ['E', 'A', 'D']]],
        ]))->assertSessionHasNoErrors();

        $item = $this->onlyBundle()->items[0];
        $this->assertSame(['correct' => ['A', 'D', 'E'], 'choose' => 3], $item->answer);
        $this->assertSame('3.00', $item->points);
        $this->assertCount(5, $item->options);
    }

    public function test_match_bundle_stores_shared_pool(): void
    {
        $this->store($this->base('ielts', 'reading', 'ielts.reading.matching_headings', [
            'passage' => '<p>Paragraf A ... Paragraf C.</p>',
            'pool' => ['Heading satu', 'Heading dua', 'Heading tiga'],
            'settings' => ['options_reusable' => '0'],
            'items' => [
                ['prompt' => 'Paragraph A', 'correct' => 'C'],
                ['prompt' => 'Paragraph B', 'correct' => 'A'],
            ],
        ]))->assertSessionHasNoErrors()->assertSessionMissing('warning');

        $bundle = $this->onlyBundle();
        $this->assertSame([
            ['letter' => 'A', 'text' => 'Heading satu'],
            ['letter' => 'B', 'text' => 'Heading dua'],
            ['letter' => 'C', 'text' => 'Heading tiga'],
        ], $bundle->pool);
        $this->assertFalse($bundle->settings['options_reusable']);
        $this->assertSame([['correct' => 'C'], ['correct' => 'A']], $bundle->items->pluck('answer')->all());
        $this->assertSame([1, 2], $bundle->items->pluck('position')->all());
    }

    public function test_match_warns_when_pool_is_smaller_than_items_but_still_saves(): void
    {
        $this->store($this->base('ielts', 'reading', 'ielts.reading.matching_headings', [
            'passage' => '<p>Teks.</p>',
            'pool' => ['H1', 'H2'],
            'items' => [
                ['prompt' => 'P1', 'correct' => 'A'],
                ['prompt' => 'P2', 'correct' => 'B'],
                ['prompt' => 'P3', 'correct' => 'A'],
            ],
        ]))->assertSessionHasNoErrors()->assertSessionHas('warning');

        $this->assertSame(3, $this->onlyBundle()->items->count());
    }

    public function test_labelling_bundle_stores_image(): void
    {
        Storage::fake('public');

        $this->store($this->base('ielts', 'listening', 'ielts.listening.plan_map_diagram_labelling', [
            'image' => UploadedFile::fake()->image('map.png', 400, 300),
            'pool' => ['Library', 'Cafe'],
            'layout' => [
                'type' => 'diagram_pins',
                'pins' => [['x' => 45.5, 'y' => 30.25]],
            ],
            'items' => [['prompt' => 'Number 1', 'correct' => 'B']],
        ]))->assertSessionHasNoErrors();

        $bundle = $this->onlyBundle();
        $this->assertSame('audio_image', $bundle->stimulus_type);
        $this->assertNotNull($bundle->image_path);
        Storage::disk('public')->assertExists($bundle->image_path);
    }

    public function test_custom_exam_can_use_ielts_types(): void
    {
        $this->store($this->base('custom', 'listening', 'ielts.listening.sentence_completion', [
            'items' => [['prompt' => 'The bus leaves at ___', 'keys' => '7.30']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame('custom', $this->onlyBundle()->exam);
    }

    public function test_html_is_sanitized(): void
    {
        $this->store($this->base('ielts', 'reading', 'ielts.reading.multiple_choice', [
            'passage' => '<p onclick="x()">Teks</p><script>alert(1)</script>',
            'instructions' => '<b>Pilih</b><script>alert(2)</script>',
            'items' => [['prompt' => 'Q<script>x</script>', 'options' => ['<img src=x onerror=alert(1)>a', 'b'], 'correct' => 'A']],
        ]))->assertSessionHasNoErrors();

        $bundle = $this->onlyBundle();
        $this->assertStringNotContainsString('script', $bundle->passage.$bundle->instructions.$bundle->items[0]->prompt);
        $this->assertStringNotContainsString('onclick', $bundle->passage);
        $this->assertStringNotContainsString('onerror', $bundle->items[0]->options[0]['text']);
    }

    // ---------- validasi per mechanism ----------

    public function test_unknown_and_mismatched_types_are_rejected(): void
    {
        $this->store($this->base('ielts', 'reading', 'ielts.reading.nonexistent_type', ['items' => [['prompt' => 'Essay']]]))
            ->assertSessionHasErrors('catalog_key');
        $this->store($this->base('ielts', 'reading', 'ielts.listening.note_completion', ['items' => [['prompt' => 'x', 'keys' => 'y']]]))
            ->assertSessionHasErrors('catalog_key');
        $this->assertSame(0, AssessmentBundle::count());
    }

    public function test_choice_validation(): void
    {
        $this->store($this->base('ielts', 'reading', 'ielts.reading.multiple_choice', [
            'passage' => '',
            'items' => [['prompt' => 'Q1', 'options' => ['only one'], 'correct' => 'A']],
        ]))->assertSessionHasErrors(['passage', 'items.0.options']);

        $this->store($this->base('ielts', 'reading', 'ielts.reading.multiple_choice', [
            'passage' => '<p>Teks</p>',
            'items' => [['prompt' => 'Q1', 'options' => ['a', 'b'], 'correct' => 'D']],
        ]))->assertSessionHasErrors('items.0.correct');

        $this->assertSame(0, AssessmentBundle::count());
    }

    public function test_passage_larger_than_one_megabyte_is_rejected(): void
    {
        $this->store($this->base('ielts', 'reading', 'ielts.reading.multiple_choice', [
            'passage' => '<p>'.str_repeat('a', 1048577).'</p>',
            'items' => [['prompt' => 'Q1', 'options' => ['a', 'b'], 'correct' => 'A']],
        ]))->assertSessionHasErrors('passage');
    }

    public function test_fill_validation_requires_a_key(): void
    {
        $this->store($this->base('ielts', 'listening', 'ielts.listening.sentence_completion', [
            'items' => [['prompt' => 'Gap ___', 'keys' => " \n . \n"]],
        ]))->assertSessionHasErrors('items.0.keys');

        $this->store($this->base('ielts', 'listening', 'ielts.listening.sentence_completion', [
            'items' => [['prompt' => '', 'keys' => 'x']],
        ]))->assertSessionHasErrors('items.0.prompt');

        $this->assertSame(0, AssessmentBundle::count());
    }

    public function test_multi_pick_validation_requires_exactly_choose_answers(): void
    {
        $this->store($this->base('ielts', 'listening', 'ielts.listening.multiple_choice_multi', [
            'items' => [['prompt' => 'Which TWO?', 'options' => ['a', 'b', 'c', 'd'], 'choose' => 2, 'correct' => ['A', 'B', 'C']]],
        ]))->assertSessionHasErrors('items.0.correct');

        $this->store($this->base('ielts', 'listening', 'ielts.listening.multiple_choice_multi', [
            'items' => [['prompt' => 'Which TWO?', 'options' => ['a', 'b', 'c'], 'choose' => 2, 'correct' => ['A', 'F']]],
        ]))->assertSessionHasErrors('items.0.correct');

        $this->assertSame(0, AssessmentBundle::count());
    }

    public function test_match_validation_requires_letter_from_pool(): void
    {
        $this->store($this->base('ielts', 'reading', 'ielts.reading.matching_headings', [
            'passage' => '<p>Teks</p>',
            'pool' => ['H1', 'H2'],
            'items' => [['prompt' => 'P1', 'correct' => 'C']],
        ]))->assertSessionHasErrors('items.0.correct');

        $this->store($this->base('ielts', 'reading', 'ielts.reading.matching_headings', [
            'passage' => '<p>Teks</p>',
            'pool' => ['H1'],
            'items' => [['prompt' => 'P1', 'correct' => 'A']],
        ]))->assertSessionHasErrors('pool');

        $this->assertSame(0, AssessmentBundle::count());
    }

    // ---------- edit, gandakan, hapus ----------

    public function test_update_rewrites_items_and_keeps_type(): void
    {
        $bundle = $this->choiceBundle();
        $oldItemId = $bundle->items[0]->id;

        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.edit', $bundle))
            ->assertOk()->assertSee('Bundle Uji');

        $this->as($this->instructor)
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), [
                'catalog_key' => 'ielts.reading.matching_headings', // diabaikan: tipe tidak bisa diganti
                'title' => 'Bundle Baru',
                'passage' => '<p>Teks baru.</p>',
                'items' => [
                    ['prompt' => 'Q1 baru', 'options' => ['x', 'y'], 'correct' => 'A'],
                    ['prompt' => 'Q2', 'options' => ['x', 'y', 'z'], 'correct' => 'C'],
                ],
            ])
            ->assertRedirect(route('instructor.assessment-bank.bundles.edit', $bundle))
            ->assertSessionHasNoErrors();

        $bundle->refresh()->load('items');
        $this->assertSame('Bundle Baru', $bundle->title);
        $this->assertSame('ielts.reading.multiple_choice', $bundle->catalog_key);
        $this->assertSame(['Q1 baru', 'Q2'], $bundle->items->pluck('prompt')->all());
        $this->assertSoftDeleted('assessment_items', ['id' => $oldItemId]);
    }

    public function test_locked_bundle_cannot_be_updated_or_deleted_but_can_be_duplicated(): void
    {
        $bundle = $this->choiceBundle();
        $course = $this->lock($bundle, 'Mock Test 1');

        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.edit', $bundle))
            ->assertOk()->assertSee('Mock Test 1')->assertDontSee('Simpan Bundle');

        $this->as($this->instructor)
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), [
                'title' => 'Diubah',
                'passage' => '<p>x</p>',
                'items' => [['prompt' => 'Q', 'options' => ['a', 'b'], 'correct' => 'A']],
            ])
            ->assertRedirect(route('instructor.assessment-bank.bundles.index', $this->topic))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Mock Test 1'));
        $this->assertSame('Bundle Uji', $bundle->fresh()->title);

        $this->as($this->instructor)
            ->delete(route('instructor.assessment-bank.bundles.destroy', $bundle))
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted($bundle);

        $this->as($this->instructor)
            ->post(route('instructor.assessment-bank.bundles.duplicate', $bundle))
            ->assertSessionHas('success');
        $copy = AssessmentBundle::where('id', '!=', $bundle->id)->with('items')->firstOrFail();
        $this->assertSame('Bundle Uji (salinan)', $copy->title);
        $this->assertSame($bundle->items[0]->answer, $copy->items[0]->answer);
        $this->assertFalse($copy->isLocked());

        // Kursus dihapus: tidak terkunci lagi, bisa dihapus (soft delete)
        $course->delete();
        $this->as($this->instructor)
            ->delete(route('instructor.assessment-bank.bundles.destroy', $bundle))
            ->assertSessionHas('success');
        $this->assertSoftDeleted($bundle);
    }

    public function test_index_lists_bundles_with_type_label_and_filters(): void
    {
        $this->choiceBundle();
        AssessmentBundle::factory()->listening()->create(['topic_id' => $this->topic->id, 'title' => 'Bundle Dengar']);

        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.index', $this->topic))
            ->assertOk()
            ->assertSee('IELTS . Reading . Multiple Choice')
            ->assertSee('Bundle Dengar');

        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.index', [$this->topic, 'section' => 'reading']))
            ->assertOk()->assertSee('Bundle Uji')->assertDontSee('Bundle Dengar');

        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.topics.index'))
            ->assertSee(route('instructor.assessment-bank.bundles.index', $this->topic), false);
    }

    // ---------- otorisasi ----------

    public function test_other_instructor_gets_403(): void
    {
        $bundle = $this->choiceBundle();
        $other = $this->makeInstructor();

        $this->as($other)->get(route('instructor.assessment-bank.bundles.index', $this->topic))->assertForbidden();
        $this->as($other)->get(route('instructor.assessment-bank.bundles.create', $this->topic))->assertForbidden();
        $this->as($other)->post(route('instructor.assessment-bank.bundles.store', $this->topic), [])->assertForbidden();
        $this->as($other)->get(route('instructor.assessment-bank.bundles.edit', $bundle))->assertForbidden();
        $this->as($other)->put(route('instructor.assessment-bank.bundles.update', $bundle), [])->assertForbidden();
        $this->as($other)->post(route('instructor.assessment-bank.bundles.duplicate', $bundle))->assertForbidden();
        $this->as($other)->delete(route('instructor.assessment-bank.bundles.destroy', $bundle))->assertForbidden();

        $this->assertSame(1, AssessmentBundle::count());
        $this->assertNotSoftDeleted($bundle);
    }

    public function test_quiz_bank_topic_gives_404(): void
    {
        $quizTopic = QuestionTopic::factory()->create(['instructor_id' => $this->instructor->id]);

        $this->as($this->instructor)->get(route('instructor.assessment-bank.bundles.index', $quizTopic))->assertNotFound();
        $this->as($this->instructor)->get(route('instructor.assessment-bank.bundles.create', $quizTopic))->assertNotFound();
        $this->store($this->base('ielts', 'reading', 'ielts.reading.multiple_choice', [
            'passage' => '<p>x</p>',
            'items' => [['prompt' => 'Q', 'options' => ['a', 'b'], 'correct' => 'A']],
        ]), $quizTopic)->assertNotFound();

        $this->assertSame(0, AssessmentBundle::count());
    }

    public function test_item_mechanism_follows_catalog(): void
    {
        $this->store($this->base('ielts', 'reading', 'ielts.reading.yes_no_not_given', [
            'passage' => '<p>x</p>',
            'items' => [['prompt' => 'Q', 'correct' => 'A']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(AssessmentItem::MECHANISM_CHOICE, $this->onlyBundle()->items[0]->mechanism);
        $this->assertSame(['YES', 'NO', 'NOT GIVEN'], array_column($this->onlyBundle()->items[0]->options, 'text'));
    }

    public function test_start_number_is_validated_stored_updated_cleared_and_duplicated(): void
    {
        $payload = fn (mixed $startNumber) => $this->base('ielts', 'reading', 'ielts.reading.multiple_choice', [
            'passage' => '<p>Teks bacaan.</p>',
            'settings' => ['start_number' => $startNumber],
            'items' => [['prompt' => 'Q1', 'options' => ['a', 'b'], 'correct' => 'A']],
        ]);

        foreach ([0, -1, 1000, 'abc'] as $invalid) {
            $this->store($payload($invalid))->assertSessionHasErrors('settings.start_number');
        }
        $this->assertSame(0, AssessmentBundle::count());

        // Store dengan start_number = 6
        $this->store($payload(6))->assertSessionHasNoErrors();
        $bundle = $this->onlyBundle();
        $this->assertSame(6, $bundle->settings['start_number']);

        // Form edit menampilkan nilai start_number
        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.edit', $bundle))
            ->assertOk()
            ->assertSee('name="settings[start_number]"', false)
            ->assertSee('value="6"', false);

        // Duplicate mempertahankan start_number
        $this->as($this->instructor)
            ->post(route('instructor.assessment-bank.bundles.duplicate', $bundle))
            ->assertSessionHas('success');
        $copy = AssessmentBundle::where('id', '!=', $bundle->id)->firstOrFail();
        $this->assertSame(6, $copy->settings['start_number']);

        // Update ke nilai baru lalu kosongkan -> null
        $this->as($this->instructor)
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), [
                'title' => 'Bundle Uji',
                'passage' => '<p>Teks bacaan.</p>',
                'settings' => ['start_number' => 11],
                'items' => [['prompt' => 'Q1', 'options' => ['a', 'b'], 'correct' => 'A']],
            ])->assertSessionHasNoErrors();
        $this->assertSame(11, $bundle->fresh()->settings['start_number']);

        $this->as($this->instructor)
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), [
                'title' => 'Bundle Uji',
                'passage' => '<p>Teks bacaan.</p>',
                'settings' => ['start_number' => ''],
                'items' => [['prompt' => 'Q1', 'options' => ['a', 'b'], 'correct' => 'A']],
            ])->assertSessionHasNoErrors();
        $this->assertNull($bundle->fresh()->settings['start_number']);
    }
}
