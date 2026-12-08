<?php

namespace App\Services\Writing;

use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentItem;
use App\Models\WritingEvaluation;
use App\Services\Assessment\Profiles;
use App\Services\Assessment\ScoreEstimator;
use Illuminate\Support\Facades\DB;

/**
 * Menyelaraskan writing_status dan estimated (writing + overall) pada AssessmentAttempt
 * setelah satu evaluasi writing selesai (rule/ai/instructor) atau gagal permanen.
 */
class AttemptWritingUpdater
{
    public static function sync(int $attemptId): ?AssessmentAttempt
    {
        return DB::transaction(function () use ($attemptId) {
            $locked = AssessmentAttempt::whereKey($attemptId)->lockForUpdate()->first();
            if ($locked === null) {
                return null;
            }

            $assessment = Assessment::withTrashed()
                ->with('parts.bundles.items')
                ->find($locked->assessment_id);
            if ($assessment === null) {
                return $locked;
            }

            $answers = $locked->answers()
                ->with('writingEvaluations')
                ->get()
                ->keyBy('item_id');

            $writingItems = [];
            $seen = [];

            foreach ($assessment->parts as $part) {
                foreach ($part->bundles as $bundle) {
                    foreach ($bundle->items as $item) {
                        if (isset($seen[$item->id])) {
                            continue;
                        }
                        $seen[$item->id] = true;

                        if ($item->mechanism === AssessmentItem::MECHANISM_WRITING) {
                            $writingItems[] = [
                                'item' => $item,
                                'bundle' => $bundle,
                                'section' => $part->section,
                            ];
                        }
                    }
                }
            }

            if ($writingItems === []) {
                return $locked;
            }

            $allDone = true;
            $allReviewed = true;
            $hasFailed = false;
            $tasksBySection = [];

            foreach ($writingItems as $entry) {
                /** @var AssessmentAnswer|null $answer */
                $answer = $answers->get($entry['item']->id);
                $evals = $answer?->writingEvaluations ?? collect();

                $doneEval = self::preferredDone($evals);
                if ($doneEval !== null) {
                    if ($doneEval->source !== WritingEvaluation::SOURCE_INSTRUCTOR) {
                        $allReviewed = false;
                    }
                    $tasksBySection[$entry['section']][] = [
                        'rubric_key' => Rubrics::resolveKeyForBundle($entry['bundle']),
                        'task_score' => (float) $doneEval->task_score,
                    ];

                    continue;
                }

                $allDone = false;
                $allReviewed = false;

                if ($evals->contains('status', WritingEvaluation::STATUS_FAILED)) {
                    $hasFailed = true;
                }
            }

            if ($allDone) {
                $writingStatus = ($allReviewed || $locked->writing_status === AssessmentAttempt::WRITING_REVIEWED)
                    ? AssessmentAttempt::WRITING_REVIEWED
                    : AssessmentAttempt::WRITING_AI_DONE;
            } elseif ($hasFailed) {
                $writingStatus = AssessmentAttempt::WRITING_FAILED;
            } else {
                $writingStatus = AssessmentAttempt::WRITING_PENDING;
            }

            $update = ['writing_status' => $writingStatus];

            if ($allDone) {
                $update['estimated'] = self::recomputeEstimated($assessment, $locked, $tasksBySection);
            }

            $locked->update($update);

            return $locked->refresh();
        }, 3);
    }

    /**
     * Evaluasi selesai yang berlaku: instructor > ai > rule (masing-masing terbaru).
     *
     * @param  \Illuminate\Support\Collection<int, WritingEvaluation>  $evals
     */
    private static function preferredDone($evals): ?WritingEvaluation
    {
        $done = $evals
            ->where('status', WritingEvaluation::STATUS_DONE)
            ->filter(fn (WritingEvaluation $eval) => $eval->task_score !== null);
        if ($done->isEmpty()) {
            return null;
        }

        foreach ([WritingEvaluation::SOURCE_INSTRUCTOR, WritingEvaluation::SOURCE_AI, WritingEvaluation::SOURCE_RULE] as $source) {
            $match = $done->where('source', $source)->sortByDesc('id')->first();
            if ($match !== null) {
                return $match;
            }
        }

        return $done->sortByDesc('id')->first();
    }

    /**
     * @param  array<string, list<array{rubric_key: string, task_score: float}>>  $tasksBySection
     * @return array<string, string|null>|null
     */
    private static function recomputeEstimated(Assessment $assessment, AssessmentAttempt $attempt, array $tasksBySection): ?array
    {
        $conversion = is_array($assessment->conversion) ? $assessment->conversion : [];
        $raw = is_array($attempt->raw_scores) ? $attempt->raw_scores : [];
        $profile = Profiles::find((string) $assessment->profile_key);
        $overallRule = $profile['score']['overall'] ?? null;

        $sections = [];

        foreach ($raw as $section => $score) {
            $sections[$section] = ScoreEstimator::lookup($conversion[$section] ?? [], $score['points'] ?? null);
        }

        foreach ($tasksBySection as $section => $tasks) {
            $sections[$section] = BandCalculator::sectionEstimated($tasks, $conversion[$section] ?? null);
        }

        $hasAnyValue = false;
        foreach ($sections as $value) {
            if ($value !== null) {
                $hasAnyValue = true;
                break;
            }
        }

        if (! $hasAnyValue) {
            return null;
        }

        $complete = $sections !== [] && ! in_array(null, $sections, true);
        $sections['overall'] = $overallRule === ScoreEstimator::OVERALL_IELTS_AVERAGE && $complete
            ? ScoreEstimator::ieltsOverall(array_values($sections))
            : null;

        return $sections;
    }
}
