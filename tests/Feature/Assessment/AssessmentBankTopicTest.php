<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentBundle;
use App\Models\AssessmentPart;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\QuestionTopic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssessmentBankTopicTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = $this->makeInstructor();
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['active_role' => 'instructor']);
    }

    private function topicFor(User $user, array $attributes = []): QuestionTopic
    {
        return QuestionTopic::factory()->assessment()->create(array_merge(['instructor_id' => $user->id], $attributes));
    }

    public function test_menu_shows_both_banks(): void
    {
        $this->as($this->instructor)
            ->get(route('instructor.dashboard'))
            ->assertOk()
            ->assertSee('Bank Soal Kuis')
            ->assertSee('Bank Soal Assessment')
            ->assertSee(route('instructor.assessment-bank.topics.index'), false);
    }

    public function test_index_lists_only_own_assessment_topics(): void
    {
        $this->topicFor($this->instructor, ['name' => 'Topik Milikku']);
        $this->topicFor($this->makeInstructor(), ['name' => 'Topik Orang Lain']);

        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.topics.index'))
            ->assertOk()
            ->assertSee('Topik Milikku')
            ->assertDontSee('Topik Orang Lain');
    }

    public function test_create_page_has_no_course_linking(): void
    {
        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.topics.create'))
            ->assertOk()
            ->assertDontSee('course_ids', false)
            ->assertDontSee('available_for_all_courses', false);
    }

    public function test_instructor_can_create_update_and_delete_topic(): void
    {
        $this->as($this->instructor)
            ->post(route('instructor.assessment-bank.topics.store'), [
                'name' => 'IELTS Listening Set 1',
                'description' => 'Latihan bagian 1',
                // Ignored: assessment topics never link to courses
                'available_for_all_courses' => 1,
            ])
            ->assertRedirect(route('instructor.assessment-bank.topics.index'));

        $topic = QuestionTopic::where('name', 'IELTS Listening Set 1')->sole();
        $this->assertSame(QuestionTopic::BANK_ASSESSMENT, $topic->bank);
        $this->assertSame($this->instructor->id, $topic->instructor_id);
        $this->assertFalse($topic->available_for_all_courses);

        $this->as($this->instructor)
            ->get(route('instructor.assessment-bank.topics.edit', $topic))
            ->assertOk()
            ->assertSee('IELTS Listening Set 1');

        $this->as($this->instructor)
            ->put(route('instructor.assessment-bank.topics.update', $topic), ['name' => 'IELTS Listening Set 2', 'description' => ''])
            ->assertRedirect(route('instructor.assessment-bank.topics.index'));
        $this->assertSame('IELTS Listening Set 2', $topic->fresh()->name);

        $this->as($this->instructor)
            ->delete(route('instructor.assessment-bank.topics.destroy', $topic))
            ->assertRedirect(route('instructor.assessment-bank.topics.index'));
        $this->assertSoftDeleted($topic);
    }

    public function test_name_is_required(): void
    {
        $this->as($this->instructor)
            ->from(route('instructor.assessment-bank.topics.create'))
            ->post(route('instructor.assessment-bank.topics.store'), ['name' => ''])
            ->assertRedirect(route('instructor.assessment-bank.topics.create'))
            ->assertSessionHasErrors('name');

        $this->assertSame(0, QuestionTopic::assessmentBank()->count());
    }

    public function test_other_instructor_cannot_touch_topic(): void
    {
        $topic = $this->topicFor($this->instructor, ['name' => 'Rahasia']);
        $other = $this->makeInstructor();

        $this->as($other)->get(route('instructor.assessment-bank.topics.edit', $topic))->assertForbidden();
        $this->as($other)->put(route('instructor.assessment-bank.topics.update', $topic), ['name' => 'Diubah'])->assertForbidden();
        $this->as($other)->delete(route('instructor.assessment-bank.topics.destroy', $topic))->assertForbidden();

        $this->assertSame('Rahasia', $topic->fresh()->name);
        $this->assertNotSoftDeleted($topic);
    }

    public function test_student_cannot_open_assessment_bank(): void
    {
        $this->actingAs($this->makeStudent())
            ->withSession(['active_role' => 'student'])
            ->get(route('instructor.assessment-bank.topics.index'))
            ->assertForbidden();
    }

    public function test_topic_used_by_active_assessment_cannot_be_deleted(): void
    {
        $topic = $this->topicFor($this->instructor);
        $bundle = AssessmentBundle::factory()->create(['topic_id' => $topic->id]);

        $assessment = Assessment::factory()->create();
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

        $this->assertTrue($bundle->isLocked());

        $this->as($this->instructor)
            ->delete(route('instructor.assessment-bank.topics.destroy', $topic))
            ->assertRedirect(route('instructor.assessment-bank.topics.index'))
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted($topic);

        // Once the course is deleted the assessment is no longer active and the topic can go
        $course->delete();
        $this->assertFalse($bundle->fresh()->isLocked());

        $this->as($this->instructor)
            ->delete(route('instructor.assessment-bank.topics.destroy', $topic))
            ->assertSessionHas('success');
        $this->assertSoftDeleted($topic);
    }

    public function test_factories_build_a_full_attempt(): void
    {
        $answer = \App\Models\AssessmentAnswer::factory()->create();
        $play = \App\Models\AssessmentAudioPlay::factory()->create();

        $this->assertSame(QuestionTopic::BANK_ASSESSMENT, $answer->item->bundle->topic->bank);
        $this->assertSame('in_progress', $answer->attempt->status);
        $this->assertSame('audio', $play->bundle->stimulus_type);
        $this->assertSame('Assessment', Lesson::typeLabel(Assessment::class));
        $this->assertSame(Assessment::WRITING_AFTER_REVIEW, Assessment::defaultWritingVisibility(Assessment::KIND_EXAM));
    }
}
