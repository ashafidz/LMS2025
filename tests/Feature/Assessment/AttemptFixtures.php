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
use Illuminate\Testing\TestResponse;

/**
 * Assessment siap dikerjakan untuk tes Run 8: kursus milik instructor, siswa terdaftar, dan part:
 * - listening (30 menit): bundle audio, L1 choice kunci B, L2 choice kunci C;
 * - reading (60 menit): R1 fill kunci "library" (maks 2 kata), R2 multi_pick pilih 2 kunci A, C (2 poin);
 * - writing (60 menit, opsional): W1 writing.
 */
trait AttemptFixtures
{
    protected User $instructor;

    protected User $student;

    protected Assessment $assessment;

    /** @var array<string, AssessmentPart> */
    protected array $parts = [];

    /** @var array<string, AssessmentBundle> */
    protected array $bundles = [];

    /** @var array<string, AssessmentItem> */
    protected array $items = [];

    protected function makeAssessment(array $attributes = [], bool $withWriting = false): Assessment
    {
        $this->instructor = $this->makeInstructor();
        $this->student = $this->makeStudent();

        $course = Course::factory()->create(['instructor_id' => $this->instructor->id]);
        $module = Module::factory()->create(['course_id' => $course->id, 'points_required' => 0]);
        $this->enroll($this->student, $course);

        $this->assessment = Assessment::factory()->create($attributes);
        Lesson::factory()->create([
            'module_id' => $module->id,
            'lessonable_id' => $this->assessment->id,
            'lessonable_type' => Assessment::class,
        ]);

        $topic = QuestionTopic::factory()->assessment()->create(['instructor_id' => $this->instructor->id]);

        $this->parts['listening'] = $this->makePart('listening', 'Listening', 1, 30);
        $this->bundles['listening'] = AssessmentBundle::factory()->listening()->create([
            'topic_id' => $topic->id,
            'audio_path' => 'assessment-audio/test.mp3',
            'audio_duration_sec' => 300,
        ]);
        $this->items['L1'] = AssessmentItem::factory()->create(['bundle_id' => $this->bundles['listening']->id, 'position' => 1, 'answer' => ['correct' => 'B']]);
        $this->items['L2'] = AssessmentItem::factory()->create(['bundle_id' => $this->bundles['listening']->id, 'position' => 2, 'answer' => ['correct' => 'C']]);
        $this->parts['listening']->bundles()->attach($this->bundles['listening']->id, ['position' => 1]);

        $this->parts['reading'] = $this->makePart('reading', 'Reading', 2, 60);
        $this->bundles['reading'] = AssessmentBundle::factory()->create(['topic_id' => $topic->id]);
        $this->items['R1'] = AssessmentItem::factory()->fill(['library'], 2)->create(['bundle_id' => $this->bundles['reading']->id, 'position' => 1]);
        $this->items['R2'] = AssessmentItem::factory()->create([
            'bundle_id' => $this->bundles['reading']->id,
            'position' => 2,
            'mechanism' => AssessmentItem::MECHANISM_MULTI_PICK,
            'answer' => ['correct' => ['A', 'C'], 'choose' => 2],
            'points' => 2,
        ]);
        $this->parts['reading']->bundles()->attach($this->bundles['reading']->id, ['position' => 1]);

        if ($withWriting) {
            $this->parts['writing'] = $this->makePart('writing', 'Writing', 3, 60);
            $this->bundles['writing'] = AssessmentBundle::factory()->create([
                'topic_id' => $topic->id,
                'section' => 'writing',
                'catalog_key' => 'ielts.writing.task2',
                'stimulus_type' => AssessmentBundle::STIMULUS_NONE,
                'passage' => null,
            ]);
            $this->items['W1'] = AssessmentItem::factory()->writing()->create(['bundle_id' => $this->bundles['writing']->id]);
            $this->parts['writing']->bundles()->attach($this->bundles['writing']->id, ['position' => 1]);
        }

        return $this->assessment;
    }

    private function makePart(string $section, string $title, int $position, ?int $minutes): AssessmentPart
    {
        return AssessmentPart::factory()->create([
            'assessment_id' => $this->assessment->id,
            'section' => $section,
            'title' => $title,
            'position' => $position,
            'time_limit_minutes' => $minutes,
        ]);
    }

    protected function asStudent(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->student)->withSession(['active_role' => 'student']);
    }

    protected function beginAttempt(?User $user = null): AssessmentAttempt
    {
        $user ??= $this->student;
        $this->asStudent($user)->post(route('student.assessment.begin', $this->assessment))->assertRedirect();

        return AssessmentAttempt::where('student_id', $user->id)->latest('id')->firstOrFail();
    }

    protected function enter(AssessmentAttempt $attempt, string $part): TestResponse
    {
        return $this->asStudent()->postJson(route('student.assessment.part.enter', [$attempt, $this->parts[$part]->id]));
    }

    protected function save(AssessmentAttempt $attempt, array $answers, ?User $user = null): TestResponse
    {
        return $this->asStudent($user)->patchJson(route('student.assessment.answers', $attempt), ['answers' => $answers]);
    }

    protected function responseOf(AssessmentAttempt $attempt, string $item): mixed
    {
        return $attempt->answers()->where('item_id', $this->items[$item]->id)->first()?->response;
    }
}
