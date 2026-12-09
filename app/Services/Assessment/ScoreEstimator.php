<?php

namespace App\Services\Assessment;

/**
 * Skor mentah per section -> perkiraan band/skor dari tabel konversi assessments.conversion.
 * Tidak ada tabel bawaan "resmi": section tanpa tabel atau tanpa rentang yang cocok = null.
 */
class ScoreEstimator
{
    public const OVERALL_IELTS_AVERAGE = 'ielts_average';

    public const OVERALL_SUM = 'sum';

    public const MODE_RAW = 'raw';

    public const MODE_PERCENT = 'percent';

    /**
     * @param  array<string, array{points: int|float|null, max?: int|float|null}>  $rawScores  {section: {"points":31,"max":40}}
     * @param  array<string, mixed>|null  $conversion
     * @return array<string, string|null> {section: "6.5"|null, ..., "overall": "6.5"|null}
     */
    public static function estimate(array $rawScores, ?array $conversion, ?string $overallRule = self::OVERALL_IELTS_AVERAGE): array
    {
        $result = [];

        foreach ($rawScores as $section => $raw) {
            $result[$section] = self::lookupSection(
                is_array($conversion[$section] ?? null) ? $conversion[$section] : [],
                $raw['points'] ?? null,
                $raw['max'] ?? null,
            );
        }

        $result['overall'] = self::overall($result, $overallRule);

        return $result;
    }

    /**
     * Lookup satu section: mendukung tabel mentah (daftar baris) maupun objek {"mode":"percent","rows":[...]}.
     *
     * @param  array<int|string, mixed>  $table
     */
    public static function lookupSection(array $table, int|float|null $points, int|float|null $max = null): ?string
    {
        if ($points === null || $table === []) {
            return null;
        }

        $rows = self::extractRows($table);
        if ($rows === []) {
            return null;
        }

        if (self::isPercentTable($table)) {
            if ($max === null || (float) $max <= 0) {
                return null;
            }

            $percent = round(((float) $points / (float) $max) * 100, 2);

            return self::lookup($rows, $percent) ?? self::lookup($rows, round($percent));
        }

        return self::lookup($rows, $points);
    }

    /**
     * Ekstrak daftar baris dari tabel konversi (mendukung bentuk lama list baris maupun {"mode":"...","rows":[...]}).
     *
     * @param  array<int|string, mixed>  $table
     * @return list<array{min: int|float, max: int|float, value: string|int|float}>
     */
    public static function extractRows(array $table): array
    {
        if (isset($table['rows']) && is_array($table['rows'])) {
            return array_values($table['rows']);
        }

        if (array_is_list($table)) {
            return $table;
        }

        return [];
    }

    /**
     * Format baris konversi satu section untuk disimpan di assessments.conversion.
     *
     * @param  list<array{min: int|float, max: int|float, value: string}>  $rows
     * @return array<int|string, mixed>
     */
    public static function formatSectionTable(array $rows, bool $isPercent): array
    {
        return $isPercent
            ? ['mode' => self::MODE_PERCENT, 'rows' => array_values($rows)]
            : array_values($rows);
    }

    /**
     * @param  array<int|string, mixed>  $table
     */
    public static function isPercentTable(array $table): bool
    {
        return ($table['mode'] ?? self::MODE_RAW) === self::MODE_PERCENT;
    }

    /**
     * Cari value pada rentang [min, max] yang memuat nilai. Tabel kosong atau tidak cocok = null.
     */
    public static function lookup(array $table, int|float|null $points): ?string
    {
        if ($points === null) {
            return null;
        }

        $rows = self::extractRows($table);

        foreach ($rows as $row) {
            if (! is_array($row) || ! isset($row['min'], $row['max'], $row['value'])) {
                continue;
            }
            if ($points >= $row['min'] && $points <= $row['max']) {
                return (string) $row['value'];
            }
        }

        return null;
    }

    /**
     * Hitung overall dari nilai per section. Hanya bila semua section punya nilai.
     *
     * @param  array<string, string|null>  $sectionScores
     */
    public static function overall(array $sectionScores, ?string $overallRule): ?string
    {
        $complete = $sectionScores !== [] && ! in_array(null, $sectionScores, true);
        if (! $complete) {
            return null;
        }

        $values = array_values($sectionScores);

        return match ($overallRule) {
            self::OVERALL_IELTS_AVERAGE => self::ieltsOverall($values),
            self::OVERALL_SUM => self::sumOverall($values),
            default => null,
        };
    }

    /**
     * Overall TOEIC: jumlah skor tiap section (mis. 450 + 420 = "870").
     *
     * @param  list<string|int|float>  $scores
     */
    public static function sumOverall(array $scores): ?string
    {
        if ($scores === []) {
            return null;
        }

        $sum = array_sum(array_map('floatval', $scores));
        if (abs($sum - round($sum)) < 1e-9) {
            return (string) (int) round($sum);
        }

        return rtrim(rtrim(number_format($sum, 2, '.', ''), '0'), '.');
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
