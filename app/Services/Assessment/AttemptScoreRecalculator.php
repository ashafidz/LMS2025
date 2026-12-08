<?php

namespace App\Services\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentItem;
use App\Services\Writing\AttemptWritingUpdater;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung ulang skor mentah, total, dan perkiraan pada AssessmentAttempt yang sudah dikirim
 * (mis. setelah instructor menerima jawaban isian untuk satu siswa atau menambah kunci isian baru).
 */
class AttemptScoreRecalculator
{
    public const REGRADE_CHUNK_SIZE = 200;

    public static function recalculateAttempt(AssessmentAttempt $attempt, ?Assessment $assessment = null): AssessmentAttempt
    {
        $updated = DB::transaction(function () use ($attempt, $assessment) {
            $locked = AssessmentAttempt::whereKey($attempt->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== AssessmentAttempt::STATUS_SUBMITTED) {
                return [$locked, false];
            }

            $assessment ??= Assessment::withTrashed()
                ->with('parts.bundles.items')
                ->findOrFail($locked->assessment_id);
            $assessment->loadMissing('parts.bundles.items');

            $answers = $locked->answers()->get()->keyBy('item_id');

            $raw = [];
            $writingSections = [];

            foreach (AttemptService::itemPlacement($assessment) as $itemId => [$item, $part]) {
                if ($item->mechanism === AssessmentItem::MECHANISM_WRITING) {
                    $writingSections[$part->section] = true;

                    continue;
                }

                /** @var AssessmentAnswer|null $answer */
                $answer = $answers->get($itemId);
                $points = $answer?->effectivePoints() ?? 0.0;
                $max = $answer !== null ? (float) $answer->max_points : (float) $item->points;

                $raw[$part->section]['points'] = ($raw[$part->section]['points'] ?? 0.0) + $points;
                $raw[$part->section]['max'] = ($raw[$part->section]['max'] ?? 0.0) + $max;
            }

            $raw = array_map(
                fn (array $s) => ['points' => round($s['points'], 2), 'max' => round($s['max'], 2)],
                $raw
            );

            $estimated = AttemptService::estimate($assessment, $raw, array_keys($writingSections));

            $locked->update([
                'raw_scores' => $raw === [] ? null : $raw,
                'estimated' => $estimated,
                'total_points' => $raw === [] ? null : round(array_sum(array_column($raw, 'points')), 2),
                'max_points' => $raw === [] ? null : round(array_sum(array_column($raw, 'max')), 2),
            ]);

            return [$locked->refresh(), $writingSections !== []];
        }, 3);

        /** @var AssessmentAttempt $refreshed */
        [$refreshed, $hasWriting] = $updated;

        if ($hasWriting) {
            $synced = AttemptWritingUpdater::sync($refreshed->id);
            if ($synced !== null) {
                return $synced;
            }
        }

        return $refreshed;
    }

    /**
     * Nilai ulang satu butir isian pada semua attempt yang sudah dikirim untuk assessment tertentu,
     * diproses per 200 baris (chunkById) lalu hitung ulang skor tiap attempt.
     */
    public static function regradeFillItemForAssessment(Assessment $assessment, AssessmentItem $item): int
    {
        if ($item->mechanism !== AssessmentItem::MECHANISM_FILL) {
            return 0;
        }

        $assessment->load('parts.bundles.items');
        $placement = AttemptService::itemPlacement($assessment);
        if (! isset($placement[$item->id])) {
            return 0;
        }

        $freshItem = $item->fresh(['bundle']);
        $bundle = $freshItem?->bundle;
        if ($freshItem === null || $bundle === null) {
            return 0;
        }

        $count = 0;

        AssessmentAttempt::query()
            ->where('assessment_id', $assessment->id)
            ->where('status', AssessmentAttempt::STATUS_SUBMITTED)
            ->orderBy('id')
            ->chunkById(self::REGRADE_CHUNK_SIZE, function ($attempts) use ($assessment, $bundle, $freshItem, &$count) {
                $attemptIds = $attempts->pluck('id')->all();
                $answers = AssessmentAnswer::query()
                    ->whereIn('attempt_id', $attemptIds)
                    ->where('item_id', $freshItem->id)
                    ->get()
                    ->keyBy('attempt_id');

                foreach ($attempts as $attempt) {
                    /** @var AssessmentAnswer|null $answer */
                    $answer = $answers->get($attempt->id);
                    $response = $answer?->response;
                    $result = Grader::grade($freshItem, $bundle, $response);

                    if ($answer !== null) {
                        $answer->update([
                            'points_awarded' => $result->points,
                            'max_points' => $result->max,
                            'is_correct' => $result->isCorrect,
                        ]);
                    } else {
                        AssessmentAnswer::create([
                            'attempt_id' => $attempt->id,
                            'item_id' => $freshItem->id,
                            'response' => null,
                            'points_awarded' => $result->points,
                            'max_points' => $result->max,
                            'is_correct' => $result->isCorrect,
                        ]);
                    }

                    self::recalculateAttempt($attempt, $assessment);
                    $count++;
                }
            });

        return $count;
    }
}
