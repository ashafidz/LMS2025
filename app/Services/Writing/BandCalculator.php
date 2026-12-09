<?php

namespace App\Services\Writing;

use App\Services\Assessment\ScoreEstimator;

/**
 * Perhitungan band/skor Writing:
 * - IELTS task band: rata-rata 4 kriteria, dibulatkan ke 0.5 terdekat (6.25 -> 6.5, 6.75 -> 7.0).
 * - IELTS Writing band: (T1 + 2*T2) / 3, dibulatkan ke 0.5 terdekat.
 * - TOEFL task score: skor holistik 0-5; skor section lewat tabel konversi assessments.conversion.
 */
class BandCalculator
{
    /**
     * Hitung skor 1 tugas dari kriteria sesuai rubrik.
     *
     * @param  array<string, int|float>  $criteria
     */
    public static function taskScore(string $rubricKey, array $criteria): float
    {
        if (Rubrics::isIelts($rubricKey)) {
            return self::ieltsTaskBand($criteria);
        }

        return self::toeflTaskScore($criteria);
    }

    /**
     * Band 1 tugas IELTS = rata-rata 4 kriteria dibulatkan ke 0.5 terdekat.
     *
     * @param  array<string, int|float>  $criteria
     */
    public static function ieltsTaskBand(array $criteria): float
    {
        if ($criteria === []) {
            return 0.0;
        }

        $avg = array_sum(array_map('floatval', $criteria)) / count($criteria);

        return ScoreEstimator::roundToHalf($avg);
    }

    /**
     * Band section Writing IELTS = (T1 + 2*T2) / 3 dibulatkan ke 0.5 terdekat.
     */
    public static function ieltsWritingBand(float $task1, float $task2): float
    {
        return ScoreEstimator::roundToHalf(($task1 + 2 * $task2) / 3);
    }

    /**
     * Skor holistik 1 tugas TOEFL iBT (0-5).
     *
     * @param  array<string, int|float>  $criteria
     */
    public static function toeflTaskScore(array $criteria): float
    {
        return (float) ($criteria['holistic'] ?? 0);
    }

    /**
     * Gabungkan skor semua tugas Writing dalam 1 section menjadi perkiraan string ("6.5", dll) atau null.
     *
     * @param  list<array{rubric_key: string, task_score: float}>  $tasks
     * @param  list<array{min: int|float, max: int|float, value: string|int|float}>|null  $conversionTable
     */
    public static function sectionEstimated(array $tasks, ?array $conversionTable = null): ?string
    {
        if ($tasks === []) {
            return null;
        }

        $firstKey = $tasks[0]['rubric_key'];
        if (Rubrics::isIelts($firstKey)) {
            $task1 = null;
            $task2 = null;

            foreach ($tasks as $task) {
                if (in_array($task['rubric_key'], [Rubrics::IELTS_TASK1_ACADEMIC, Rubrics::IELTS_TASK1_GENERAL], true)) {
                    $task1 = $task['task_score'];
                } elseif ($task['rubric_key'] === Rubrics::IELTS_TASK2) {
                    $task2 = $task['task_score'];
                }
            }

            if ($task1 !== null && $task2 !== null) {
                $band = self::ieltsWritingBand($task1, $task2);
            } elseif (count($tasks) === 1) {
                $band = ScoreEstimator::roundToHalf($tasks[0]['task_score']);
            } else {
                $avg = array_sum(array_column($tasks, 'task_score')) / count($tasks);
                $band = ScoreEstimator::roundToHalf($avg);
            }

            return number_format($band, 1, '.', '');
        }

        $total = array_sum(array_column($tasks, 'task_score'));

        return ScoreEstimator::lookup($conversionTable ?? [], $total);
    }
}
