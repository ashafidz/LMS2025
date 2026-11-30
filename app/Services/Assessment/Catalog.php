<?php

namespace App\Services\Assessment;

/**
 * Membaca config/assessment_catalog.php: daftar tipe soal per ujian dan section.
 */
class Catalog
{
    public const MECHANISMS = ['fill', 'choice', 'multi_pick', 'match', 'letters', 'order', 'writing'];

    public const STIMULI = ['none', 'audio', 'passage', 'image', 'audio_image'];

    public const EXAM_CUSTOM = 'custom';

    /**
     * Semua baris katalog, key => baris (dengan 'key' ditambahkan).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $rows = [];

        foreach (config('assessment_catalog', []) as $key => $row) {
            $rows[$key] = ['key' => $key] + $row;
        }

        return $rows;
    }

    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /**
     * Tipe soal untuk satu ujian dan section. Exam "custom" memakai semua tipe di section itu.
     * Variant (academic/general) menyaring baris yang mencantumkan 'variants'.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function forExamSection(string $exam, string $section, ?string $variant = null): array
    {
        return array_filter(self::all(), function (array $row) use ($exam, $section, $variant) {
            if ($exam !== self::EXAM_CUSTOM && $row['exam'] !== $exam) {
                return false;
            }

            if (! in_array($section, $row['sections'], true)) {
                return false;
            }

            return $variant === null || ! isset($row['variants']) || in_array($variant, $row['variants'], true);
        });
    }

    /**
     * Semua section yang dikenal katalog.
     *
     * @return list<string>
     */
    public static function sections(): array
    {
        return array_values(array_unique(array_merge(...array_column(self::all(), 'sections'))));
    }
}
