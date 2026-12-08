<?php

namespace App\Services\Assessment;

/**
 * Skor mentah per section -> perkiraan band/skor dari tabel konversi assessments.conversion.
 * Tidak ada tabel bawaan "resmi": section tanpa tabel atau tanpa rentang yang cocok = null.
 */
class ScoreEstimator
{
    public const OVERALL_IELTS_AVERAGE = 'ielts_average';

    /**
     * @param  array<string, array{points: int|float, max?: int|float}>  $rawScores  {section: {"points":31,"max":40}}
     * @param  array<string, list<array{min: int|float, max: int|float, value: string|int|float}>>|null  $conversion
     * @return array<string, string|null> {section: "6.5"|null, ..., "overall": "6.5"|null}
     */
    public static function estimate(array $rawScores, ?array $conversion, ?string $overallRule = self::OVERALL_IELTS_AVERAGE): array
    {
        $result = [];

        foreach ($rawScores as $section => $raw) {
            $result[$section] = self::lookup($conversion[$section] ?? [], $raw['points'] ?? null);
        }

        // Overall hanya bila semua section punya band; overall dari sebagian section menyesatkan.
        $complete = $result !== [] && ! in_array(null, $result, true);

        $result['overall'] = $overallRule === self::OVERALL_IELTS_AVERAGE && $complete
            ? self::ieltsOverall(array_values($result))
            : null;

        return $result;
    }

    /**
     * Cari value pada rentang [min, max] yang memuat poin. Tabel kosong atau tidak cocok = null.
     */
    public static function lookup(array $table, int|float|null $points): ?string
    {
        if ($points === null) {
            return null;
        }

        foreach ($table as $row) {
            if ($points >= $row['min'] && $points <= $row['max']) {
                return (string) $row['value'];
            }
        }

        return null;
    }

    /**
     * Overall IELTS: rata-rata band section, dibulatkan ke 0.5 terdekat (.25 -> .5, .75 -> 1.0).
     *
     * @param  list<string|int|float>  $bands
     */
    public static function ieltsOverall(array $bands): ?string
    {
        if ($bands === []) {
            return null;
        }

        $average = array_sum(array_map('floatval', $bands)) / count($bands);

        return number_format(self::roundToHalf($average), 1, '.', '');
    }

    public static function roundToHalf(float $value): float
    {
        return round(round($value * 2, 6)) / 2;
    }
}
