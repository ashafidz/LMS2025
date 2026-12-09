<?php

namespace Tests\Feature\Assessment;

use App\Jobs\EvaluateWriting;
use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\AssessmentPart;
use App\Models\QuestionTopic;
use App\Models\User;
use App\Models\WritingEvaluation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class EvaluateWritingJobTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Assessment $assessment;

    private AssessmentAttempt $attempt;

    private AssessmentAnswer $answer1;

    private AssessmentAnswer $answer2;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.providers_order' => ['nvidia', 'openrouter'],
            'ai.timeout' => 40,
            'ai.temperature' => 0,
            'ai.providers.nvidia' => [
                'base_url' => 'https://integrate.api.nvidia.com/v1',
                'api_key' => 'nvapi-test-key',
                'model' => 'nvidia/nemotron-3-ultra-550b-a55b',
                'rpm' => 40,
                'supports_json_format' => true,
            ],
            'ai.providers.openrouter' => [
                'base_url' => 'https://openrouter.ai/api/v1',
                'api_key' => 'or-test-key',
                'model' => 'nvidia/nemotron-3-ultra-550b-a55b:free',
                'rpm' => 20,
                'supports_json_format' => true,
            ],
        ]);

        RateLimiter::clear('ai:nvidia');
        RateLimiter::clear('ai:openrouter');

        $instructor = User::factory()->create();
        $this->student = User::factory()->create([
            'name' => 'RahasiaNamaSiswaUnik',
            'email' => 'rahasia.unik.siswa@example.test',
        ]);
        $topic = QuestionTopic::factory()->assessment()->for($instructor, 'instructor')->create();

        $bundle1 = AssessmentBundle::factory()->for($topic, 'topic')->create([
            'catalog_key' => 'ielts.writing.task1_academic',
            'exam' => 'ielts',
            'section' => 'writing',
            'stimulus_type' => AssessmentBundle::STIMULUS_IMAGE,
            'settings' => [
                'task_kind' => 'task1_academic',
                'min_words' => 150,
                'key_points' => 'Sales increased steadily from 100 to 500 units.',
            ],
        ]);
        $item1 = AssessmentItem::factory()->for($bundle1, 'bundle')->create([
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_WRITING,
            'prompt' => '<p>Describe the sales chart.</p>',
            'answer' => [],
            'points' => 0,
        ]);

        $bundle2 = AssessmentBundle::factory()->for($topic, 'topic')->create([
            'catalog_key' => 'ielts.writing.task2',
            'exam' => 'ielts',
            'section' => 'writing',
            'stimulus_type' => AssessmentBundle::STIMULUS_NONE,
            'settings' => [
                'task_kind' => 'task2',
                'min_words' => 250,
            ],
        ]);
        $item2 = AssessmentItem::factory()->for($bundle2, 'bundle')->create([
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_WRITING,
            'prompt' => '<p>Some people prefer working from home. Discuss both views.</p>',
            'answer' => [],
            'points' => 0,
        ]);

        $this->assessment = Assessment::factory()->create([
            'profile_key' => 'ielts_academic',
            'conversion' => [
                'listening' => [['min' => 0, 'max' => 40, 'value' => '6.5']],
                'reading' => [['min' => 0, 'max' => 40, 'value' => '7.0']],
            ],
        ]);

        $writingPart = AssessmentPart::factory()->for($this->assessment)->create([
            'section' => 'writing',
            'title' => 'Writing',
            'position' => 1,
        ]);
        $writingPart->bundles()->attach($bundle1->id, ['position' => 1]);
        $writingPart->bundles()->attach($bundle2->id, ['position' => 2]);

        $this->attempt = AssessmentAttempt::factory()->for($this->assessment)->for($this->student, 'student')->create([
            'status' => AssessmentAttempt::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'submitted_by' => AssessmentAttempt::SUBMITTED_BY_STUDENT,
            'raw_scores' => [
                'listening' => ['points' => 28, 'max' => 40],
                'reading' => ['points' => 30, 'max' => 40],
            ],
            'estimated' => ['listening' => '6.5', 'reading' => '7.0', 'writing' => null, 'overall' => null],
            'writing_status' => AssessmentAttempt::WRITING_PENDING,
        ]);

        $essay1 = 'The chart illustrates a steady increase in total sales over five years. In the first year, units sold stood at one hundred and then climbed consistently each period until reaching five hundred units in the final year. Overall, the trend shows strong and continuous growth across the entire timeline.';
        $essay2 = 'Working from home has become increasingly common in modern society. On one hand, remote work saves commuting time and allows employees to manage family responsibilities more flexibly. On the other hand, working in an office encourages direct collaboration and clearer boundaries between personal and professional life. In my view, a hybrid model offers the best balance for most organizations.';

        $this->answer1 = AssessmentAnswer::create([
            'attempt_id' => $this->attempt->id,
            'item_id' => $item1->id,
            'response' => $essay1,
            'points_awarded' => null,
            'max_points' => 0,
            'is_correct' => null,
        ]);

        $this->answer2 = AssessmentAnswer::create([
            'attempt_id' => $this->attempt->id,
            'item_id' => $item2->id,
            'response' => $essay2,
            'points_awarded' => null,
            'max_points' => 0,
            'is_correct' => null,
        ]);
    }

    public function test_success_saves_ai_evaluation_strips_fake_quotes_omits_pii_and_updates_attempt(): void
    {
        $t1Json = json_encode([
            'criteria' => ['TA' => 6, 'CC' => 6, 'LR' => 6, 'GRA' => 6],
            'feedback' => 'Ringkasan tren sudah jelas.',
            'corrections' => [
                ['quote' => 'steady increase in total sales', 'suggestion' => 'marked rise in total sales', 'note' => 'Variasi kosakata.'],
                ['quote' => 'invented sentence not in essay', 'suggestion' => 'drop me', 'note' => 'Should be dropped.'],
            ],
        ]);
        $t2Json = json_encode([
            'criteria' => ['TR' => 7, 'CC' => 6, 'LR' => 7, 'GRA' => 6],
            'feedback' => 'Argumen seimbang dan terstruktur.',
            'corrections' => [],
        ]);

        Http::fake([
            'https://integrate.api.nvidia.com/v1/chat/completions' => Http::sequence()
                ->push(['choices' => [['message' => ['content' => $t1Json]]]], 200)
                ->push(['choices' => [['message' => ['content' => $t2Json]]]], 200),
        ]);

        Bus::dispatchSync(new EvaluateWriting($this->answer1->id));

        // Baru 1 dari 2 tugas selesai -> attempt masih pending
        $this->assertSame(AssessmentAttempt::WRITING_PENDING, $this->attempt->fresh()->writing_status);

        Bus::dispatchSync(new EvaluateWriting($this->answer2->id));

        $eval1 = WritingEvaluation::where('answer_id', $this->answer1->id)->firstOrFail();
        $this->assertSame(WritingEvaluation::SOURCE_AI, $eval1->source);
        $this->assertSame(WritingEvaluation::STATUS_DONE, $eval1->status);
        $this->assertSame('nvidia', $eval1->provider);
        $this->assertSame('nvidia/nemotron-3-ultra-550b-a55b', $eval1->model);
        $this->assertSame('v1', $eval1->rubric_version);
        $this->assertSame('v2', $eval1->prompt_version);
        $this->assertSame(6.0, (float) $eval1->task_score);
        $this->assertCount(1, $eval1->corrections);
        $this->assertSame('steady increase in total sales', $eval1->corrections[0]['quote']);

        $eval2 = WritingEvaluation::where('answer_id', $this->answer2->id)->firstOrFail();
        $this->assertSame(6.5, (float) $eval2->task_score);

        // Semua writing selesai -> ai_done, writing = (6.0 + 2*6.5)/3 = 6.33 -> 6.5, overall = (6.5+7.0+6.5)/3 = 6.67 -> 6.5
        $attempt = $this->attempt->fresh();
        $this->assertSame(AssessmentAttempt::WRITING_AI_DONE, $attempt->writing_status);
        $this->assertSame('6.5', $attempt->estimated['writing']);
        $this->assertSame('6.5', $attempt->estimated['overall']);

        // Privasi (K-13): tidak ada nama/email siswa di payload
        Http::assertSent(function (HttpRequest $request) {
            $body = $request->body();

            return ! str_contains($body, $this->student->name)
                && ! str_contains($body, $this->student->email);
        });
    }

    public function test_malformed_json_falls_back_to_second_provider(): void
    {
        $validJson = json_encode([
            'criteria' => ['TA' => 6, 'CC' => 6, 'LR' => 6, 'GRA' => 7],
            'feedback' => 'Fallback openrouter berhasil.',
            'corrections' => [],
        ]);

        Http::fake([
            'https://integrate.api.nvidia.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'not valid json {']]],
            ], 200),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => $validJson]]],
            ], 200),
        ]);

        Bus::dispatchSync(new EvaluateWriting($this->answer1->id));

        $eval = WritingEvaluation::where('answer_id', $this->answer1->id)->firstOrFail();
        $this->assertSame(WritingEvaluation::STATUS_DONE, $eval->status);
        $this->assertSame('openrouter', $eval->provider);
        $this->assertSame('nvidia/nemotron-3-ultra-550b-a55b:free', $eval->model);
        $this->assertSame(6.5, (float) $eval->task_score);
    }

    public function test_429_rate_limit_falls_back_to_second_provider(): void
    {
        $validJson = json_encode([
            'criteria' => ['TA' => 7, 'CC' => 7, 'LR' => 7, 'GRA' => 6],
            'feedback' => 'Fallback setelah 429.',
            'corrections' => [],
        ]);

        Http::fake([
            'https://integrate.api.nvidia.com/v1/chat/completions' => Http::response(['error' => 'rate limited'], 429),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => $validJson]]],
            ], 200),
        ]);

        Bus::dispatchSync(new EvaluateWriting($this->answer1->id));

        $eval = WritingEvaluation::where('answer_id', $this->answer1->id)->firstOrFail();
        $this->assertSame(WritingEvaluation::STATUS_DONE, $eval->status);
        $this->assertSame('openrouter', $eval->provider);
        $this->assertSame(7.0, (float) $eval->task_score);
    }

    public function test_timeout_connection_exception_falls_back_to_second_provider(): void
    {
        $validJson = json_encode([
            'criteria' => ['TA' => 6, 'CC' => 6, 'LR' => 6, 'GRA' => 6],
            'feedback' => 'Fallback setelah timeout.',
            'corrections' => [],
        ]);

        Http::fake([
            'https://integrate.api.nvidia.com/v1/chat/completions' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => $validJson]]],
            ], 200),
        ]);

        Bus::dispatchSync(new EvaluateWriting($this->answer1->id));

        $eval = WritingEvaluation::where('answer_id', $this->answer1->id)->firstOrFail();
        $this->assertSame(WritingEvaluation::STATUS_DONE, $eval->status);
        $this->assertSame('openrouter', $eval->provider);
    }

    public function test_all_providers_failing_retries_twice_then_marks_failed_on_third(): void
    {
        Http::fake([
            '*' => Http::response(['error' => 'upstream down'], 503),
        ]);

        // Percobaan 1 -> queued, tries=1, dispatch ulang delay 5 menit
        Queue::fake([EvaluateWriting::class]);
        (new EvaluateWriting($this->answer1->id))->handle();

        $eval = WritingEvaluation::where('answer_id', $this->answer1->id)->firstOrFail();
        $this->assertSame(WritingEvaluation::STATUS_QUEUED, $eval->status);
        $this->assertSame(1, $eval->tries);
        $this->assertSame(AssessmentAttempt::WRITING_PENDING, $this->attempt->fresh()->writing_status);
        Queue::assertPushedOn('ai', EvaluateWriting::class, fn (EvaluateWriting $job) => $job->answerId === $this->answer1->id && $job->delay !== null);

        // Percobaan 2 -> queued, tries=2, dispatch ulang delay 10 menit
        Queue::fake([EvaluateWriting::class]);
        (new EvaluateWriting($this->answer1->id))->handle();

        $eval->refresh();
        $this->assertSame(WritingEvaluation::STATUS_QUEUED, $eval->status);
        $this->assertSame(2, $eval->tries);
        Queue::assertPushedOn('ai', EvaluateWriting::class, fn (EvaluateWriting $job) => $job->answerId === $this->answer1->id && $job->delay !== null);

        // Percobaan 3 -> status=failed, tries=3, attempt writing_status=failed, tidak dispatch ulang
        Queue::fake([EvaluateWriting::class]);
        (new EvaluateWriting($this->answer1->id))->handle();

        $eval->refresh();
        $this->assertSame(WritingEvaluation::STATUS_FAILED, $eval->status);
        $this->assertSame(3, $eval->tries);
        $this->assertSame(AssessmentAttempt::WRITING_FAILED, $this->attempt->fresh()->writing_status);
        Queue::assertNothingPushed();
    }

    public function test_rule_checker_cases_save_rule_evaluation_and_never_call_ai(): void
    {
        Http::fake();

        // Kosong -> 0
        $this->answer1->update(['response' => '']);
        Bus::dispatchSync(new EvaluateWriting($this->answer1->id));

        $eval1 = WritingEvaluation::where('answer_id', $this->answer1->id)->firstOrFail();
        $this->assertSame(WritingEvaluation::SOURCE_RULE, $eval1->source);
        $this->assertSame(WritingEvaluation::STATUS_DONE, $eval1->status);
        $this->assertSame(0.0, (float) $eval1->task_score);

        // <= 20 kata -> band 1
        $this->answer2->update(['response' => 'Working from home is good because it saves time every single day.']);
        Bus::dispatchSync(new EvaluateWriting($this->answer2->id));

        $eval2 = WritingEvaluation::where('answer_id', $this->answer2->id)->firstOrFail();
        $this->assertSame(WritingEvaluation::SOURCE_RULE, $eval2->source);
        $this->assertSame(1.0, (float) $eval2->task_score);

        Http::assertNothingSent();
        $this->assertSame(AssessmentAttempt::WRITING_AI_DONE, $this->attempt->fresh()->writing_status);
    }

    public function test_rule_checker_copied_prompt_does_not_call_ai(): void
    {
        Http::fake();

        $this->answer2->update(['response' => 'Some people prefer working from home. Discuss both views.']);
        Bus::dispatchSync(new EvaluateWriting($this->answer2->id));

        $eval = WritingEvaluation::where('answer_id', $this->answer2->id)->firstOrFail();
        $this->assertSame(WritingEvaluation::SOURCE_RULE, $eval->source);
        $this->assertSame(0.0, (float) $eval->task_score);
        $this->assertSame(0, $eval->word_count);
        Http::assertNothingSent();
    }
}
