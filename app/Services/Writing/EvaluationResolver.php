<?php

namespace App\Services\Writing;

use App\Models\WritingEvaluation;
use Illuminate\Support\Collection;

/**
 * Helper terpusat untuk memilih evaluasi Writing terbaru per sumber (instructor/ai/rule),
 * beserta fallback word_count dan corrections agar tidak terduplikasi antar controller dan view.
 */
class EvaluationResolver
{
    /**
     * @param  Collection<int, WritingEvaluation>  $evals
     */
    public static function latest(
        Collection $evals,
        string $source,
        ?string $status = null,
        bool $requireScore = false,
    ): ?WritingEvaluation {
        return $evals
            ->filter(fn (WritingEvaluation $e) => $e->source === $source
                && ($status === null || $e->status === $status)
                && (! $requireScore || $e->task_score !== null))
            ->sortByDesc('id')
            ->first();
    }

    /**
     * @param  Collection<int, WritingEvaluation>  $evals
     * @return array{
     *     instructor: ?WritingEvaluation,
     *     ai: ?WritingEvaluation,
     *     ai_done: ?WritingEvaluation,
     *     rule: ?WritingEvaluation,
     *     reference: ?WritingEvaluation
     * }
     */
    public static function latestSet(Collection $evals, bool $requireScore = false): array
    {
        $instructor = self::latest($evals, WritingEvaluation::SOURCE_INSTRUCTOR, WritingEvaluation::STATUS_DONE, $requireScore);
        $ai = self::latest($evals, WritingEvaluation::SOURCE_AI, null, $requireScore);
        $aiDone = self::latest($evals, WritingEvaluation::SOURCE_AI, WritingEvaluation::STATUS_DONE, $requireScore);
        $rule = self::latest($evals, WritingEvaluation::SOURCE_RULE, WritingEvaluation::STATUS_DONE, $requireScore);

        return [
            'instructor' => $instructor,
            'ai' => $ai,
            'ai_done' => $aiDone,
            'rule' => $rule,
            'reference' => $aiDone ?? $rule,
        ];
    }

    /**
     * @param  Collection<int, WritingEvaluation>  $evals
     */
    public static function wordCount(Collection $evals, string $essay = ''): int
    {
        $set = self::latestSet($evals);

        return $set['instructor']?->word_count
            ?? $set['ai']?->word_count
            ?? $set['rule']?->word_count
            ?? RuleChecker::countWords($essay);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function corrections(?WritingEvaluation $primary, ?WritingEvaluation $fallback = null): array
    {
        if (is_array($primary?->corrections) && $primary->corrections !== []) {
            return $primary->corrections;
        }

        return is_array($fallback?->corrections) ? $fallback->corrections : [];
    }
}
