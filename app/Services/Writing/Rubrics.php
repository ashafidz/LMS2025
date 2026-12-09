<?php

namespace App\Services\Writing;

use App\Models\AssessmentBundle;
use InvalidArgumentException;

/**
 * Membaca config/writing_rubrics.php: peta kunci rubrik, kriteria, rentang skor, dan teks deskriptor untuk prompt AI.
 */
class Rubrics
{
    public const IELTS_TASK1_ACADEMIC = 'ielts_task1_academic';

    public const IELTS_TASK1_GENERAL = 'ielts_task1_general';

    public const IELTS_TASK2 = 'ielts_task2';

    public const TOEFL_EMAIL = 'toefl_email';

    public const TOEFL_DISCUSSION = 'toefl_discussion';

    /**
     * Peta alias settings.task_kind (dan kunci rubrik itu sendiri) ke kunci rubrik di config/writing_rubrics.php.
     */
    private const KEY_MAP = [
        'task1_academic' => self::IELTS_TASK1_ACADEMIC,
        'task1_general' => self::IELTS_TASK1_GENERAL,
        'task2' => self::IELTS_TASK2,
        'toefl_email' => self::TOEFL_EMAIL,
        'toefl_discussion' => self::TOEFL_DISCUSSION,
        self::IELTS_TASK1_ACADEMIC => self::IELTS_TASK1_ACADEMIC,
        self::IELTS_TASK1_GENERAL => self::IELTS_TASK1_GENERAL,
        self::IELTS_TASK2 => self::IELTS_TASK2,
    ];

    /**
     * Peta kunci rubrik ke catalog_key di config/assessment_catalog.php (sumber tunggal untuk catalog_key).
     */
    private const CATALOG_MAP = [
        self::IELTS_TASK1_ACADEMIC => 'ielts.writing.task1_academic',
        self::IELTS_TASK1_GENERAL => 'ielts.writing.task1_general',
        self::IELTS_TASK2 => 'ielts.writing.task2',
        self::TOEFL_EMAIL => 'toefl_ibt.writing.email',
        self::TOEFL_DISCUSSION => 'toefl_ibt.writing.academic_discussion',
    ];

    public static function resolveKey(string $taskKind): string
    {
        $resolved = self::lookupKey(strtolower(trim($taskKind)));
        if ($resolved !== null) {
            return $resolved;
        }

        throw new InvalidArgumentException("Jenis tugas writing tidak dikenal: {$taskKind}");
    }

    private static function lookupKey(string $key): ?string
    {
        if (isset(self::KEY_MAP[$key])) {
            return self::KEY_MAP[$key];
        }

        $fromCatalog = array_search($key, self::CATALOG_MAP, true);

        return is_string($fromCatalog) ? $fromCatalog : null;
    }

    public static function catalogKeyFor(string $rubricKey): ?string
    {
        return self::CATALOG_MAP[$rubricKey] ?? null;
    }

    public static function version(): string
    {
        return (string) config('writing_rubrics.version', 'v1');
    }

    /**
     * @return array<string, mixed>
     */
    public static function get(string $rubricKey): array
    {
        $rubric = config("writing_rubrics.rubrics.{$rubricKey}");
        if (! is_array($rubric)) {
            throw new InvalidArgumentException("Rubrik writing tidak dikenal: {$rubricKey}");
        }

        return ['key' => $rubricKey, 'version' => self::version()] + $rubric;
    }

    public static function resolveKeyForBundle(AssessmentBundle $bundle): string
    {
        $taskKind = $bundle->settings['task_kind'] ?? null;
        if (is_string($taskKind)) {
            $resolved = self::lookupKey($taskKind);
            if ($resolved !== null) {
                return $resolved;
            }
        }

        $fromCatalog = self::lookupKey((string) $bundle->catalog_key);
        if ($fromCatalog !== null) {
            return $fromCatalog;
        }

        if ($bundle->exam === 'toefl_ibt') {
            return self::TOEFL_DISCUSSION;
        }

        return self::IELTS_TASK2;
    }

    public static function isIelts(string $rubricKey): bool
    {
        return (self::get($rubricKey)['exam'] ?? null) === 'ielts';
    }

    /**
     * @return list<string>
     */
    public static function criteriaKeys(string $rubricKey): array
    {
        return array_keys(self::get($rubricKey)['criteria']);
    }

    /**
     * @return array{min: int, max: int}
     */
    public static function scale(string $rubricKey): array
    {
        $scale = self::get($rubricKey)['scale'];

        return ['min' => (int) $scale['min'], 'max' => (int) $scale['max']];
    }

    /**
     * Format teks deskriptor lengkap untuk disisipkan ke system prompt AI.
     */
    public static function formatForPrompt(string $rubricKey): string
    {
        $rubric = self::get($rubricKey);
        $lines = [];
        $lines[] = "Rubric: {$rubric['label']} (version {$rubric['version']}, scale {$rubric['scale']['min']}-{$rubric['scale']['max']} integer)";

        foreach ($rubric['criteria'] as $code => $criterion) {
            $lines[] = '';
            $lines[] = "### {$code} ({$criterion['label']})";
            foreach ($criterion['descriptors'] as $band => $desc) {
                $lines[] = "- {$band}: {$desc}";
            }
        }

        return implode("\n", $lines);
    }
}
