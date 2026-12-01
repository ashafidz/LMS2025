<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\QuestionTopic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Run 7: lesson Assessment (buat, edit, hapus) dan pratinjau ringkas.
 */
class AssessmentLessonTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private Module $module;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = $this->makeInstructor();
        $course = Course::factory()->create(['instructor_id' => $this->instructor->id]);
        $this->module = Module::factory()->create(['course_id' => $course->id]);
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['active_role' => 'instructor']);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'lesson_type' => 'assessment',
            'title' => 'Mock Test 1',
            'description' => 'Latihan lengkap.',
            'profile_key' => 'ielts_academic',
            'kind' => 'practice',
            'max_attempts' => '',
            'available_from' => '',
            'available_to' => '',
            'reveal_answers' => '0',
            'tab_detection' => '1',
        ], $extra);
    }

    private function createLesson(array $extra = []): Lesson
    {
        $this->as($this->instructor)
            ->post(route('instructor.modules.lessons.store', $this->module), $this->payload($extra))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('instructor.modules.lessons.index', $this->module));

        return Lesson::where('lessonable_type', Assessment::class)->latest('id')->firstOrFail();
    }

    public function test_type_picker_and_create_form_offer_assessment(): void
    {
        $this->as($this->instructor)->get(route('instructor.modules.lessons.index', $this->module))
            ->assertOk()
            ->assertSee(route('instructor.modules.lessons.create', ['module' => $this->module, 'type' => 'assessment']), false);

        $this->as($this->instructor)->get(route('instructor.modules.lessons.create', ['module' => $this->module, 'type' => 'assessment']))
            ->assertOk()
            ->assertSee('IELTS Academic')
            ->assertSee('name="lesson_type" value="assessment"', false);
    }

    public function test_creating_lesson_makes_parts_from_profile(): void
    {
        $lesson = $this->createLesson();
        $assessment = $lesson->lessonable;

        $this->assertSame('Mock Test 1', $lesson->title);
        $this->assertSame('Mock Test 1', $assessment->title);
        $this->assertSame(Assessment::KIND_PRACTICE, $assessment->kind);
        $this->assertSame(Assessment::WRITING_IMMEDIATE, $assessment->writing_visibility, 'bawaan latihan');
        $this->assertTrue($assessment->tab_detection);
        $this->assertNull($assessment->max_attempts);
        $this->assertSame(
            [['listening', 'Listening', 1, 30], ['reading', 'Reading', 2, 60], ['writing', 'Writing', 3, 60]],
            $assessment->parts->map(fn ($p) => [$p->section, $p->title, $p->position, $p->time_limit_minutes])->all(),
        );
    }

    public function test_custom_profile_has_no_parts_and_exam_defaults_to_after_review(): void
    {
        $assessment = $this->createLesson(['profile_key' => 'custom', 'kind' => 'exam'])->lessonable;

        $this->assertCount(0, $assessment->parts);
        $this->assertSame(Assessment::WRITING_AFTER_REVIEW, $assessment->writing_visibility);
    }

    public function test_schedule_is_stored_in_utc_from_instructor_timezone(): void
    {
        $this->instructor->forceFill(['timezone' => 'Asia/Jakarta'])->save();

        $assessment = $this->createLesson(['available_from' => '2026-12-10T08:00', 'available_to' => '2026-12-10T10:00'])->lessonable;

        $this->assertSame('2026-12-10 01:00:00', $assessment->getRawOriginal('available_from'));
    }

    public function test_invalid_values_are_rejected(): void
    {
        foreach ([['profile_key' => 'toefl_x'], ['kind' => 'placement'], ['writing_visibility' => 'never'], ['max_attempts' => 0]] as $bad) {
            $this->as($this->instructor)
                ->post(route('instructor.modules.lessons.store', $this->module), $this->payload($bad))
                ->assertSessionHasErrors(array_key_first($bad));
        }
        $this->assertSame(0, Assessment::count());
    }

    public function test_other_instructor_cannot_create_edit_or_delete(): void
    {
        $lesson = $this->createLesson();
        $other = $this->makeInstructor();

        $this->as($other)->post(route('instructor.modules.lessons.store', $this->module), $this->payload())->assertForbidden();
        $this->as($other)->get(route('instructor.lessons.edit', $lesson))->assertForbidden();
        $this->as($other)->put(route('instructor.lessons.update', $lesson), $this->payload(['title' => 'X']))->assertForbidden();
        $this->as($other)->delete(route('instructor.lessons.destroy', $lesson))->assertForbidden();
        $this->assertSame('Mock Test 1', $lesson->fresh()->title);
    }

    public function test_edit_updates_assessment_and_keeps_parts_when_profile_unchanged(): void
    {
        $lesson = $this->createLesson();
        $partIds = $lesson->lessonable->parts->pluck('id')->all();

        $this->as($this->instructor)->get(route('instructor.lessons.edit', $lesson))->assertOk()->assertSee('Mock Test 1');

        $this->as($this->instructor)
            ->put(route('instructor.lessons.update', $lesson), $this->payload(['title' => 'Mock Test 2', 'kind' => 'exam', 'writing_visibility' => 'after_review', 'max_attempts' => 2]))
            ->assertSessionHasNoErrors();

        $assessment = $lesson->fresh()->lessonable;
        $this->assertSame('Mock Test 2', $lesson->fresh()->title);
        $this->assertSame(['Mock Test 2', 'exam', 'after_review', 2], [$assessment->title, $assessment->kind, $assessment->writing_visibility, $assessment->max_attempts]);
        $this->assertSame($partIds, $assessment->parts->pluck('id')->all());
    }

    public function test_profile_change_without_attempts_rebuilds_parts(): void
    {
        $lesson = $this->createLesson();
        $assessment = $lesson->lessonable;
        $assessment->update(['conversion' => ['listening' => [['min' => 0, 'max' => 1, 'value' => '1.0']]]]);

        $this->as($this->instructor)
            ->put(route('instructor.lessons.update', $lesson), $this->payload(['profile_key' => 'custom']))
            ->assertSessionHasNoErrors();

        $assessment->refresh();
        $this->assertSame('custom', $assessment->profile_key);
        $this->assertCount(0, $assessment->parts);
        $this->assertNull($assessment->conversion);
    }

    public function test_profile_is_locked_after_an_attempt(): void
    {
        $lesson = $this->createLesson();
        $assessment = $lesson->lessonable;
        AssessmentAttempt::factory()->create(['assessment_id' => $assessment->id]);

        $this->as($this->instructor)->get(route('instructor.lessons.edit', $lesson))
            ->assertOk()->assertSee('Profil terkunci');

        $this->as($this->instructor)
            ->put(route('instructor.lessons.update', $lesson), $this->payload(['profile_key' => 'ielts_general']))
            ->assertSessionHasErrors('profile_key');
        $this->assertSame('ielts_academic', $assessment->fresh()->profile_key);

        // Field lain tetap bisa diubah.
        $this->as($this->instructor)
            ->put(route('instructor.lessons.update', $lesson), $this->payload(['title' => 'Baru']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Baru', $assessment->fresh()->title);
    }

    public function test_lesson_index_shows_manage_button_and_preview(): void
    {
        $assessment = $this->createLesson()->lessonable;
        $topic = QuestionTopic::factory()->assessment()->create(['instructor_id' => $this->instructor->id]);
        $bundle = AssessmentBundle::factory()->create(['topic_id' => $topic->id, 'section' => 'listening', 'catalog_key' => 'ielts.listening.multiple_choice']);
        AssessmentItem::factory()->count(2)->sequence(['position' => 1], ['position' => 2])->create(['bundle_id' => $bundle->id]);
        $assessment->parts->first()->bundles()->attach($bundle->id, ['position' => 1]);

        $this->as($this->instructor)->get(route('instructor.modules.lessons.index', $this->module))
            ->assertOk()
            ->assertSee(route('instructor.assessments.manage', $assessment), false)
            ->assertSee('IELTS Academic')
            ->assertSee('2 soal');
    }

    public function test_deleting_lesson_soft_deletes_assessment_keeps_attempts_and_unlocks_bundles(): void
    {
        $lesson = $this->createLesson();
        $assessment = $lesson->lessonable;
        $topic = QuestionTopic::factory()->assessment()->create(['instructor_id' => $this->instructor->id]);
        $bundle = AssessmentBundle::factory()->create(['topic_id' => $topic->id]);
        $assessment->parts->first()->bundles()->attach($bundle->id, ['position' => 1]);
        $attempt = AssessmentAttempt::factory()->create(['assessment_id' => $assessment->id]);
        $this->assertTrue($bundle->isLocked());

        $this->as($this->instructor)->delete(route('instructor.lessons.destroy', $lesson))->assertRedirect();

        $this->assertModelMissing($lesson);
        $this->assertSoftDeleted($assessment);
        $this->assertModelExists($attempt);
        $this->assertFalse($bundle->fresh()->isLocked());
    }
}
