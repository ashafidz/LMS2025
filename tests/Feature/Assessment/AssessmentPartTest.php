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
use App\Services\Assessment\Profiles;
use App\Services\Assessment\ScoreEstimator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Run 7: Kelola Soal Assessment (part, seret bundle, tabel konversi).
 */
class AssessmentPartTest extends TestCase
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

    private function assessment(string $profile = 'ielts_academic', ?User $owner = null): Assessment
    {
        $assessment = Assessment::factory()->create(['profile_key' => $profile]);
        $course = Course::factory()->create(['instructor_id' => ($owner ?? $this->instructor)->id]);
        $module = Module::factory()->create(['course_id' => $course->id]);
        Lesson::factory()->create(['module_id' => $module->id, 'lessonable_id' => $assessment->id, 'lessonable_type' => Assessment::class]);
        Profiles::makeParts($assessment);

        return $assessment->fresh();
    }

    private function part(Assessment $assessment, string $section): AssessmentPart
    {
        return $assessment->parts()->where('section', $section)->firstOrFail();
    }

    private function bundle(string $section = 'listening', array $extra = [], int $items = 1): AssessmentBundle
    {
        $bundle = AssessmentBundle::factory()->create(array_merge([
            'topic_id' => $this->topic->id,
            'exam' => 'ielts',
            'section' => $section,
            'catalog_key' => "ielts.$section.multiple_choice",
        ], $extra));

        for ($i = 1; $i <= $items; $i++) {
            AssessmentItem::factory()->create(['bundle_id' => $bundle->id, 'position' => $i]);
        }

        return $bundle;
    }

    private function sync(Assessment $assessment, AssessmentPart $part, array $ids, ?User $user = null): TestResponse
    {
        return $this->as($user ?? $this->instructor)->putJson(
            route('instructor.assessments.parts.bundles.sync', [$assessment, $part]),
            ['bundle_ids' => $ids],
        );
    }

    // ---------- akses ----------

    public function test_only_course_owner_can_manage(): void
    {
        $assessment = $this->assessment();
        $other = $this->makeInstructor();
        $part = $this->part($assessment, 'listening');

        $this->as($this->instructor)->get(route('instructor.assessments.manage', $assessment))->assertOk();
        $this->as($other)->get(route('instructor.assessments.manage', $assessment))->assertForbidden();
        $this->sync($assessment, $part, [], $other)->assertForbidden();
        $this->as($other)->put(route('instructor.assessments.parts.update', [$assessment, $part]), ['time_limit_minutes' => 5])->assertForbidden();
        $this->as($other)->put(route('instructor.assessments.conversion.update', $assessment), ['conversion' => []])->assertForbidden();
    }

    public function test_part_of_another_assessment_is_not_found(): void
    {
        $assessment = $this->assessment();
        $foreignPart = $this->part($this->assessment(), 'listening');

        $this->sync($assessment, $foreignPart, [])->assertNotFound();
    }

    // ---------- pasang bundle ----------

    public function test_sync_attaches_and_orders_bundles(): void
    {
        $assessment = $this->assessment();
        $part = $this->part($assessment, 'listening');
        [$a, $b] = [$this->bundle(), $this->bundle()];

        $this->sync($assessment, $part, [$b->id, $a->id])->assertOk()->assertJson(['status' => 'success']);
        $this->assertSame([$b->id, $a->id], $part->bundles()->pluck('assessment_bundles.id')->all());

        $this->sync($assessment, $part, [$a->id])->assertOk();
        $this->assertSame([$a->id], $part->bundles()->pluck('assessment_bundles.id')->all(), 'lepas b');
    }

    public function test_bundle_of_another_instructor_is_rejected(): void
    {
        $assessment = $this->assessment();
        $foreign = AssessmentBundle::factory()->create(['section' => 'listening']);

        $this->sync($assessment, $this->part($assessment, 'listening'), [$foreign->id])->assertUnprocessable()->assertJsonValidationErrors('bundle_ids');
        $this->assertSame(0, $foreign->parts()->count());
    }

    public function test_bundle_outside_assessment_bank_or_deleted_is_rejected(): void
    {
        $assessment = $this->assessment();
        $part = $this->part($assessment, 'listening');
        $quizTopic = QuestionTopic::factory()->create(['instructor_id' => $this->instructor->id]);
        $inQuizBank = $this->bundle('listening', ['topic_id' => $quizTopic->id]);
        $deleted = $this->bundle();
        $deleted->delete();

        $this->sync($assessment, $part, [$inQuizBank->id])->assertUnprocessable();
        $this->sync($assessment, $part, [$deleted->id])->assertUnprocessable();
        $this->sync($assessment, $part, [999999])->assertUnprocessable();
    }

    public function test_same_bundle_twice_is_rejected_within_and_across_parts(): void
    {
        $assessment = $this->assessment();
        $listening = $this->part($assessment, 'listening');
        $reading = $this->part($assessment, 'reading');
        $bundle = $this->bundle();

        $this->sync($assessment, $listening, [$bundle->id, $bundle->id])->assertUnprocessable()->assertJsonValidationErrors('bundle_ids.1');

        $this->sync($assessment, $listening, [$bundle->id])->assertOk();
        $this->sync($assessment, $reading, [$bundle->id])->assertUnprocessable()->assertJsonValidationErrors('bundle_ids');
        $this->assertSame(0, $reading->bundles()->count());

        // Pindah part: lepas dari part asal dulu, lalu pasang di part tujuan.
        $this->sync($assessment, $listening, [])->assertOk();
        $this->sync($assessment, $reading, [$bundle->id])->assertOk();

        // Bundle yang sama boleh dipakai di Assessment lain.
        $second = $this->assessment();
        $this->sync($second, $this->part($second, 'reading'), [$bundle->id])->assertOk();
    }

    public function test_bundle_is_locked_in_editor_after_attach(): void
    {
        $assessment = $this->assessment();
        $bundle = $this->bundle();
        $this->assertFalse($bundle->isLocked());

        $this->sync($assessment, $this->part($assessment, 'listening'), [$bundle->id])->assertOk();

        $this->assertTrue($bundle->fresh()->isLocked());
        $this->as($this->instructor)->get(route('instructor.assessment-bank.bundles.index', $this->topic))
            ->assertOk()->assertSee('Dipakai assessment aktif');
        $this->as($this->instructor)->delete(route('instructor.assessment-bank.bundles.destroy', $bundle))->assertRedirect();
        $this->assertNotSoftDeleted($bundle);
    }

    // ---------- saring bank ----------

    public function test_bank_is_filtered_by_part_section_and_profile_exam_unless_show_all(): void
    {
        $assessment = $this->assessment();
        $listening = $this->part($assessment, 'listening');
        $reading = $this->part($assessment, 'reading');
        $this->bundle('listening', ['title' => 'Bundle Dengar']);
        $this->bundle('reading', ['title' => 'Bundle Baca']);
        $this->bundle('listening', ['title' => 'Bundle Custom', 'exam' => 'custom']);
        AssessmentBundle::factory()->create(['section' => 'listening', 'title' => 'Bundle Orang Lain']);

        $this->as($this->instructor)->get(route('instructor.assessments.manage', [$assessment, 'part' => $listening->id]))
            ->assertOk()
            ->assertSee('Bundle Dengar')
            ->assertDontSee('Bundle Baca')
            ->assertDontSee('Bundle Custom')
            ->assertDontSee('Bundle Orang Lain');

        $this->as($this->instructor)->get(route('instructor.assessments.manage', [$assessment, 'part' => $reading->id]))
            ->assertSee('Bundle Baca')
            ->assertDontSee('Bundle Dengar');

        $this->as($this->instructor)->get(route('instructor.assessments.manage', [$assessment, 'part' => $listening->id, 'all' => 1]))
            ->assertSee('Bundle Dengar')
            ->assertSee('Bundle Baca')
            ->assertSee('Bundle Custom')
            ->assertSee('Tidak sesuai ujian/section part tujuan')
            ->assertDontSee('Bundle Orang Lain');
    }

    public function test_custom_profile_filters_by_section_only(): void
    {
        $assessment = $this->assessment('custom');
        $this->as($this->instructor)->post(route('instructor.assessments.parts.store', $assessment), ['title' => 'Bagian 1', 'section' => 'listening']);
        $this->bundle('listening', ['title' => 'Bundle IELTS']);
        $this->bundle('listening', ['title' => 'Bundle Custom', 'exam' => 'custom']);
        $this->bundle('reading', ['title' => 'Bundle Baca']);

        $this->as($this->instructor)->get(route('instructor.assessments.manage', $assessment))
            ->assertSee('Bundle IELTS')
            ->assertSee('Bundle Custom')
            ->assertDontSee('Bundle Baca');
    }

    public function test_used_bundle_is_marked_and_numbers_shown(): void
    {
        $assessment = $this->assessment();
        $listening = $this->part($assessment, 'listening');
        $first = $this->bundle('listening', ['title' => 'Bundle Pertama'], 3);
        $second = $this->bundle('listening', ['title' => 'Bundle Kedua'], 2);
        $this->sync($assessment, $listening, [$first->id, $second->id])->assertOk();

        $this->as($this->instructor)->get(route('instructor.assessments.manage', $assessment))
            ->assertOk()
            ->assertSee('Sudah dipakai di Listening')
            ->assertSee('Soal 1-3')
            ->assertSee('Soal 4-5');
    }

    // ---------- part ----------

    public function test_custom_profile_can_add_update_reorder_and_delete_parts(): void
    {
        $assessment = $this->assessment('custom');
        $this->assertCount(0, $assessment->parts);

        $this->as($this->instructor)->post(route('instructor.assessments.parts.store', $assessment), ['title' => 'Reading A', 'section' => 'reading', 'time_limit_minutes' => 20])
            ->assertSessionHasNoErrors();
        $this->as($this->instructor)->post(route('instructor.assessments.parts.store', $assessment), ['title' => 'Listening A', 'section' => 'listening'])
            ->assertSessionHasNoErrors();
        $this->as($this->instructor)->post(route('instructor.assessments.parts.store', $assessment), ['title' => 'X', 'section' => 'speaking'])
            ->assertSessionHasErrors('section');

        [$reading, $listening] = $assessment->parts()->get()->all();
        $this->assertSame([1, 2, 20], [$reading->position, $listening->position, $reading->time_limit_minutes]);

        $this->as($this->instructor)->put(route('instructor.assessments.parts.update', [$assessment, $listening]), ['title' => 'Listening B', 'section' => 'listening', 'time_limit_minutes' => 15])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Listening B', 15], [$listening->fresh()->title, $listening->fresh()->time_limit_minutes]);

        $this->as($this->instructor)->postJson(route('instructor.assessments.parts.reorder', $assessment), ['part_ids' => [$listening->id, $reading->id]])->assertOk();
        $this->assertSame([$listening->id, $reading->id], $assessment->parts()->pluck('id')->all());
        $this->as($this->instructor)->postJson(route('instructor.assessments.parts.reorder', $assessment), ['part_ids' => [$listening->id]])->assertUnprocessable();

        $bundle = $this->bundle();
        $this->sync($assessment, $listening, [$bundle->id])->assertOk();
        $this->as($this->instructor)->delete(route('instructor.assessments.parts.destroy', [$assessment, $listening]))->assertRedirect();
        $this->assertModelMissing($listening);
        $this->assertSame([[$reading->id, 1]], $assessment->parts()->get()->map(fn ($p) => [$p->id, $p->position])->all());
        $this->assertNotSoftDeleted($bundle);
        $this->assertSame(0, $bundle->parts()->count());
    }

    public function test_structure_is_locked_after_an_attempt_but_minutes_can_change(): void
    {
        $assessment = $this->assessment('custom');
        $this->as($this->instructor)->post(route('instructor.assessments.parts.store', $assessment), ['title' => 'Listening A', 'section' => 'listening']);
        $part = $assessment->parts()->firstOrFail();
        $bundle = $this->bundle();
        $this->sync($assessment, $part, [$bundle->id])->assertOk();

        AssessmentAttempt::factory()->create(['assessment_id' => $assessment->id]);

        $this->sync($assessment, $part, [])->assertForbidden();
        $this->as($this->instructor)->post(route('instructor.assessments.parts.store', $assessment), ['title' => 'B', 'section' => 'reading'])->assertForbidden();
        $this->as($this->instructor)->postJson(route('instructor.assessments.parts.reorder', $assessment), ['part_ids' => [$part->id]])->assertForbidden();
        $this->as($this->instructor)->delete(route('instructor.assessments.parts.destroy', [$assessment, $part]))->assertForbidden();

        $this->as($this->instructor)->put(route('instructor.assessments.parts.update', [$assessment, $part]), ['title' => 'Ganti', 'section' => 'reading', 'time_limit_minutes' => 25])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Listening A', 'listening', 25], [$part->fresh()->title, $part->fresh()->section, $part->fresh()->time_limit_minutes]);
        $this->assertSame([$bundle->id], $part->bundles()->pluck('assessment_bundles.id')->all());
    }

    public function test_profile_parts_keep_title_and_section_but_minutes_can_change(): void
    {
        $assessment = $this->assessment();
        $listening = $this->part($assessment, 'listening');

        $this->as($this->instructor)->put(route('instructor.assessments.parts.update', [$assessment, $listening]), ['title' => 'Ganti', 'section' => 'reading', 'time_limit_minutes' => 32])
            ->assertSessionHasNoErrors();

        $listening->refresh();
        $this->assertSame(['Listening', 'listening', 32], [$listening->title, $listening->section, $listening->time_limit_minutes]);

        $this->as($this->instructor)->post(route('instructor.assessments.parts.store', $assessment), ['title' => 'X', 'section' => 'reading'])->assertForbidden();
        $this->as($this->instructor)->delete(route('instructor.assessments.parts.destroy', [$assessment, $listening]))->assertForbidden();
        $this->as($this->instructor)->postJson(route('instructor.assessments.parts.reorder', $assessment), ['part_ids' => []])->assertForbidden();
        $this->assertCount(3, $assessment->parts()->get());
    }

    // ---------- tabel konversi ----------

    private function conversion(Assessment $assessment, array $conversion): TestResponse
    {
        return $this->as($this->instructor)->put(route('instructor.assessments.conversion.update', $assessment), ['conversion' => $conversion]);
    }

    private function withListeningPoints(int $items): Assessment
    {
        $assessment = $this->assessment();
        $this->sync($assessment, $this->part($assessment, 'listening'), [$this->bundle('listening', [], $items)->id])->assertOk();

        return $assessment;
    }

    public function test_conversion_is_saved_in_score_estimator_shape(): void
    {
        $assessment = $this->withListeningPoints(10);

        $this->conversion($assessment, ['listening' => [
            ['min' => '0', 'max' => '4', 'value' => '4'],
            ['min' => '9', 'max' => '10', 'value' => '9'],
            ['min' => '5', 'max' => '8', 'value' => '6.5'],
            ['min' => '', 'max' => '', 'value' => ''],
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $saved = $assessment->fresh()->conversion;
        $this->assertSame([
            ['min' => 9, 'max' => 10, 'value' => '9.0'],
            ['min' => 5, 'max' => 8, 'value' => '6.5'],
            ['min' => 0, 'max' => 4, 'value' => '4.0'],
        ], $saved['listening']);
        $this->assertArrayNotHasKey('reading', $saved, 'section kosong tidak disimpan');
        $this->assertSame('6.5', ScoreEstimator::estimate(['listening' => ['points' => 7]], $saved)['listening']);
    }

    public function test_conversion_rejects_overlap_and_bad_ranges(): void
    {
        $assessment = $this->withListeningPoints(10);

        $cases = [
            'tumpang tindih' => [['min' => 0, 'max' => 5, 'value' => 4], ['min' => 5, 'max' => 10, 'value' => 6]],
            'min > max' => [['min' => 6, 'max' => 3, 'value' => 4]],
            'melebihi skor maks' => [['min' => 8, 'max' => 11, 'value' => 9]],
            'di luar skala' => [['min' => 0, 'max' => 3, 'value' => 9.5]],
            'bukan langkah 0.5' => [['min' => 0, 'max' => 3, 'value' => 6.3]],
            'baris tidak lengkap' => [['min' => 0, 'max' => '', 'value' => 4]],
        ];

        foreach ($cases as $label => $rows) {
            $this->conversion($assessment, ['listening' => $rows])->assertSessionHasErrors('conversion.listening', null, 'default');
            $this->assertNull($assessment->fresh()->conversion, $label);
        }

        $this->conversion($assessment, ['listening' => [['min' => -1, 'max' => 3, 'value' => 4]]])->assertSessionHasErrors();
    }

    public function test_conversion_section_without_bundles_has_zero_max(): void
    {
        $assessment = $this->assessment();

        $this->conversion($assessment, ['reading' => [['min' => 0, 'max' => 1, 'value' => 4]]])->assertSessionHasErrors('conversion.reading');
    }

    public function test_conversion_shown_only_for_scaled_profiles_and_without_writing(): void
    {
        $assessment = $this->assessment();
        $this->as($this->instructor)->get(route('instructor.assessments.manage', $assessment))
            ->assertSee('Tabel Konversi')
            ->assertSee('name="conversion[listening][0][min]"', false)
            ->assertSee('name="conversion[reading][0][min]"', false)
            ->assertDontSee('name="conversion[writing][0][min]"', false);

        $custom = $this->assessment('custom');
        $this->as($this->instructor)->post(route('instructor.assessments.parts.store', $custom), ['title' => 'Reading', 'section' => 'reading']);
        $this->as($this->instructor)->get(route('instructor.assessments.manage', $custom))
            ->assertOk()->assertDontSee('Tabel Konversi');
        $this->conversion($custom, ['reading' => []])->assertNotFound();
    }

    public function test_manage_warns_on_number_collision_within_same_part_only(): void
    {
        $assessment = $this->assessment();
        $listening = $this->part($assessment, 'listening');
        $reading = $this->part($assessment, 'reading');

        // Bentrok di dalam Part Listening: Bundle 1 (1-5) dan Bundle 2 (start_number=4 -> 4-6)
        $b1 = $this->bundle('listening', ['title' => 'Listening A'], 5);
        $b2 = $this->bundle('listening', ['title' => 'Listening B', 'settings' => ['start_number' => 4]], 3);
        $this->sync($assessment, $listening, [$b1->id, $b2->id])->assertOk();

        $this->as($this->instructor)->get(route('instructor.assessments.manage', $assessment))
            ->assertOk()
            ->assertSee('Nomor soal ganda di part ini: 4, 5.');

        // Lepas Bundle 2 dari Listening, lalu pasang Bundle Reading dengan start_number=1 (nomor sama lintas Part)
        $this->sync($assessment, $listening, [$b1->id])->assertOk();
        $r1 = $this->bundle('reading', ['title' => 'Reading A', 'settings' => ['start_number' => 1]], 3);
        $this->sync($assessment, $reading, [$r1->id])->assertOk();

        $this->as($this->instructor)->get(route('instructor.assessments.manage', $assessment))
            ->assertOk()
            ->assertDontSee('Nomor soal ganda di part ini:')
            ->assertSee('Soal 1-5')
            ->assertSee('Soal 1-3');
    }
}
