<?php

namespace App\Jobs;

use App\Models\AssessmentAnswer;
use App\Models\WritingEvaluation;
use App\Services\Ai\ChatClient;
use App\Services\Writing\AttemptWritingUpdater;
use App\Services\Writing\BandCalculator;
use App\Services\Writing\PromptBuilder;
use App\Services\Writing\ResponseValidator;
use App\Services\Writing\Rubrics;
use App\Services\Writing\RuleChecker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Menilai satu jawaban Writing lewat antrean khusus `ai`:
 * 1. Cek aturan pasti server (RuleChecker): kosong, <=20 kata IELTS, atau seluruhnya salinan -> source=rule tanpa AI.
 * 2. Panggil provider AI berurutan sesuai config('ai.providers_order') + validasi JSON (ResponseValidator).
 * 3. Semua provider gagal -> naikkan tries; bila < 3 jadwalkan ulang delay 5*tries menit; bila 3 -> status=failed.
 */
class EvaluateWriting implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const MAX_ATTEMPTS = 3;

    public int $tries = 1;

    public int $timeout = 55;

    public function __construct(public int $answerId)
    {
        $this->onQueue('ai');
    }

    public function handle(): void
    {
        $answer = AssessmentAnswer::with(['item.bundle', 'attempt'])->find($this->answerId);
        if ($answer === null || $answer->item === null || $answer->item->bundle === null) {
            return;
        }

        $item = $answer->item;
        $bundle = $item->bundle;
        $essay = is_string($answer->response) ? $answer->response : '';
        $rubricKey = Rubrics::resolveKeyForBundle($bundle);

        $rule = RuleChecker::check($essay, $item->prompt, $rubricKey);
        if ($rule->matched) {
            WritingEvaluation::updateOrCreate(
                [
                    'answer_id' => $answer->id,
                    'source' => WritingEvaluation::SOURCE_RULE,
                ],
                [
                    'status' => WritingEvaluation::STATUS_DONE,
                    'provider' => null,
                    'model' => null,
                    'rubric_version' => Rubrics::version(),
                    'prompt_version' => null,
                    'criteria' => $rule->criteria,
                    'task_score' => $rule->taskScore,
                    'feedback' => $rule->feedback,
                    'corrections' => [],
                    'word_count' => $rule->wordCount,
                    'tries' => 0,
                    'error' => null,
                    'raw_response' => null,
                ],
            );

            AttemptWritingUpdater::sync($answer->attempt_id);

            return;
        }

        $prompt = PromptBuilder::build($item, $bundle, $essay, $rule->wordCount);
        $evaluation = WritingEvaluation::firstOrCreate(
            [
                'answer_id' => $answer->id,
                'source' => WritingEvaluation::SOURCE_AI,
            ],
            [
                'status' => WritingEvaluation::STATUS_QUEUED,
                'rubric_version' => $prompt['rubric_version'],
                'prompt_version' => $prompt['prompt_version'],
                'word_count' => $rule->wordCount,
                'tries' => 0,
            ],
        );

        $providers = (array) config('ai.providers_order', []);
        $lastError = 'Tidak ada provider AI yang terkonfigurasi.';

        foreach ($providers as $providerName) {
            $providerName = (string) $providerName;
            $chatResult = ChatClient::complete($prompt['messages'], ['provider' => $providerName]);

            if (! $chatResult->ok || $chatResult->content === null) {
                $lastError = "{$providerName}: {$chatResult->errorType} - {$chatResult->errorMessage}";

                continue;
            }

            $validated = ResponseValidator::validate($chatResult->content, $rubricKey, $essay);
            if (! $validated->ok || $validated->criteria === null || $validated->feedback === null) {
                $lastError = "{$providerName}: bad_response - {$validated->error}";

                continue;
            }

            $taskScore = BandCalculator::taskScore($rubricKey, $validated->criteria);

            $evaluation->update([
                'status' => WritingEvaluation::STATUS_DONE,
                'provider' => $providerName,
                'model' => (string) config("ai.providers.{$providerName}.model", ''),
                'rubric_version' => $prompt['rubric_version'],
                'prompt_version' => $prompt['prompt_version'],
                'criteria' => $validated->criteria,
                'task_score' => $taskScore,
                'feedback' => $validated->feedback,
                'corrections' => $validated->corrections,
                'word_count' => $rule->wordCount,
                'error' => null,
                'raw_response' => $chatResult->rawBody ?? $chatResult->content,
            ]);

            AttemptWritingUpdater::sync($answer->attempt_id);

            return;
        }

        $tries = $evaluation->tries + 1;
        $errorMessage = mb_substr($lastError, 0, 255);

        if ($tries < self::MAX_ATTEMPTS) {
            $evaluation->update([
                'status' => WritingEvaluation::STATUS_QUEUED,
                'word_count' => $rule->wordCount,
                'tries' => $tries,
                'error' => $errorMessage,
            ]);

            self::dispatch($answer->id)
                ->onQueue('ai')
                ->delay(now()->addMinutes(5 * $tries));

            return;
        }

        $evaluation->update([
            'status' => WritingEvaluation::STATUS_FAILED,
            'word_count' => $rule->wordCount,
            'tries' => $tries,
            'error' => $errorMessage,
        ]);

        AttemptWritingUpdater::sync($answer->attempt_id);
    }
}
