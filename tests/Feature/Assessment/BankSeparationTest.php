<?php

namespace Tests\Feature\Assessment;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Question;
use App\Models\QuestionTopic;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BankSeparationTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private QuestionTopic $quizTopic;

    private QuestionTopic $assessmentTopic;

    private Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = $this->makeInstructor();

        $this->quizTopic = QuestionTopic::factory()->create([
            'instructor_id' => $this->instructor->id,
            'name' => 'Topik Kuis Grammar',
        ]);
        $this->assessmentTopic = QuestionTopic::factory()->assessment()->create([
            'instructor_id' => $this->instructor->id,
            'name' => 'Topik Assessment Listening',
            // Even if someone marks it global, it must never reach the quiz bank
            'available_for_all_courses' => true,
        ]);

        $course = Course::factory()->create([
            'instructor_id' => $this->instructor->id,
            'category_id' => CourseCategory::factory()->create()->id,
        ]);
        $module = Module::factory()->create(['course_id' => $course->id]);
        $this->quiz = Quiz::factory()->create();
        Lesson::factory()->create([
            'module_id' => $module->id,
            'lessonable_id' => $this->quiz->id,
            'lessonable_type' => Quiz::class,
        ]);
    }

    private function asInstructor(): static
    {
        return $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor']);
    }

    private function questionIn(QuestionTopic $topic): Question
    {
        return Question::create([
            'topic_id' => $topic->id,
            'question_text' => 'Soal di '.$topic->name,
            'score' => 10,
            'question_type' => 'multiple_choice_single',
        ]);
    }

    public function test_existing_topics_default_to_quiz_bank(): void
    {
        $legacy = QuestionTopic::create([
            'instructor_id' => $this->instructor->id,
            'name' => 'Topik Lama',
            'available_for_all_courses' => true,
        ]);

        $this->assertSame(QuestionTopic::BANK_QUIZ, $legacy->fresh()->bank);
        $this->assertTrue(QuestionTopic::quizBank()->whereKey($legacy->id)->exists());
    }

    public function test_assessment_topic_is_hidden_from_quiz_bank_index(): void
    {
        $this->asInstructor()
            ->get(route('instructor.question-bank.topics.index'))
            ->assertOk()
            ->assertSee('Topik Kuis Grammar')
            ->assertDontSee('Topik Assessment Listening');
    }

    public function test_quiz_bank_pages_return_404_for_assessment_topic(): void
    {
        $topic = $this->assessmentTopic;

        $this->asInstructor()->get(route('instructor.question-bank.topics.show', $topic))->assertNotFound();
        $this->asInstructor()->get(route('instructor.question-bank.topics.edit', $topic))->assertNotFound();
        $this->asInstructor()->put(route('instructor.question-bank.topics.update', $topic), ['name' => 'X'])->assertNotFound();
        $this->asInstructor()->delete(route('instructor.question-bank.topics.destroy', $topic))->assertNotFound();
        $this->asInstructor()->get(route('instructor.question-bank.questions.index', $topic))->assertNotFound();
        $this->asInstructor()
            ->get(route('instructor.question-bank.questions.create', [$topic, 'type' => 'multiple_choice_single']))
            ->assertNotFound();

        $this->assertNotSoftDeleted($topic);
    }

    public function test_posting_a_quiz_question_to_assessment_topic_is_rejected(): void
    {
        $this->asInstructor()
            ->post(route('instructor.question-bank.questions.store', $this->assessmentTopic), [
                'question_type' => 'multiple_choice_single',
                'question_text' => '<p>2 + 2?</p>',
                'score' => 10,
                'options' => [
                    ['text' => '4', 'is_correct' => 1],
                    ['text' => '5'],
                ],
            ])
            ->assertNotFound();

        $this->assertSame(0, Question::where('topic_id', $this->assessmentTopic->id)->count());
    }

    public function test_assessment_topic_is_hidden_from_quiz_browse_bank(): void
    {
        $this->asInstructor()
            ->get(route('instructor.quizzes.browse_bank', $this->quiz))
            ->assertOk()
            ->assertSee('Topik Kuis Grammar')
            ->assertDontSee('Topik Assessment Listening');

        $this->asInstructor()
            ->get(route('instructor.quizzes.browse_bank', [$this->quiz, 'topic_id' => $this->assessmentTopic->id]))
            ->assertNotFound();
    }

    public function test_assessment_topic_is_hidden_from_filtered_topics_and_move_target(): void
    {
        $question = $this->questionIn($this->quizTopic);
        $otherQuizTopic = QuestionTopic::factory()->create(['instructor_id' => $this->instructor->id, 'name' => 'Topik Kuis Lain']);

        $names = collect(
            $this->asInstructor()
                ->getJson(route('instructor.question-bank.questions.filtered-topics', ['current_topic_id' => $this->quizTopic->id]))
                ->assertOk()
                ->json()
        )->pluck('name');
        $this->assertContains('Topik Kuis Lain', $names);
        $this->assertNotContains('Topik Assessment Listening', $names);

        $this->asInstructor()
            ->patch(route('instructor.question-bank.questions.move', $question), ['target_topic_id' => $this->assessmentTopic->id])
            ->assertNotFound();
        $this->assertSame($this->quizTopic->id, $question->fresh()->topic_id);

        $this->asInstructor()
            ->patch(route('instructor.question-bank.questions.move', $question), ['target_topic_id' => $otherQuizTopic->id])
            ->assertRedirect();
        $this->assertSame($otherQuizTopic->id, $question->fresh()->topic_id);
    }

    public function test_question_page_move_list_excludes_assessment_topics(): void
    {
        $this->asInstructor()
            ->get(route('instructor.question-bank.questions.index', $this->quizTopic))
            ->assertOk()
            ->assertDontSee('Topik Assessment Listening');
    }

    public function test_attaching_a_question_from_assessment_topic_to_a_quiz_is_rejected(): void
    {
        // Not possible through the UI; guards against a row placed there by hand or by a bug
        $stray = $this->questionIn($this->assessmentTopic);
        $ok = $this->questionIn($this->quizTopic);

        $this->asInstructor()
            ->post(route('instructor.quizzes.attach_questions', $this->quiz), ['question_ids' => [$stray->id]])
            ->assertForbidden();
        $this->assertSame(0, $this->quiz->questions()->count());

        $this->asInstructor()
            ->post(route('instructor.quizzes.attach_questions', $this->quiz), ['question_ids' => [$ok->id]])
            ->assertRedirect();
        $this->assertSame([$ok->id], $this->quiz->questions()->pluck('questions.id')->all());
    }

    public function test_quiz_topic_is_hidden_from_assessment_bank(): void
    {
        $this->asInstructor()
            ->get(route('instructor.assessment-bank.topics.index'))
            ->assertOk()
            ->assertSee('Topik Assessment Listening')
            ->assertDontSee('Topik Kuis Grammar');

        $this->asInstructor()->get(route('instructor.assessment-bank.topics.edit', $this->quizTopic))->assertNotFound();
        $this->asInstructor()->delete(route('instructor.assessment-bank.topics.destroy', $this->quizTopic))->assertNotFound();
        $this->assertNotSoftDeleted($this->quizTopic);
    }

    public function test_new_quiz_bank_topic_is_stored_in_quiz_bank(): void
    {
        $this->asInstructor()
            ->post(route('instructor.question-bank.topics.store'), [
                'name' => 'Topik Baru Kuis',
                'description' => '',
                'available_for_all_courses' => 1,
            ])
            ->assertRedirect(route('instructor.question-bank.topics.index'));

        $this->assertSame(QuestionTopic::BANK_QUIZ, QuestionTopic::where('name', 'Topik Baru Kuis')->value('bank'));
    }
}
