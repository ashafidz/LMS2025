<?php

namespace App\Services\Assessment;

/**
 * Membaca config/assessment_catalog.php: daftar tipe soal per ujian dan section.
 */
class Catalog
{
    public const MECHANISMS = ['fill', 'choice', 'multi_pick', 'match', 'letters', 'order', 'writing'];

    public const STIMULI = ['none', 'audio', 'passage', 'image', 'audio_image', 'passage_image'];

    public const EXAM_CUSTOM = 'custom';

    /**
     * Mechanism yang sudah punya editor (Run 4, Run 10 writing, Run 14 letters & order).
     */
    public const EDITABLE_MECHANISMS = ['choice', 'fill', 'multi_pick', 'match', 'letters', 'order', 'writing'];

    public const BUILDERS = ['inline_gaps', 'table', 'flowchart', 'diagram_pins'];

    /**
     * Builder visual yang sudah aktif di editor (Run 9c: inline_gaps; Run 9d: table, flowchart; Run 9e: diagram_pins).
     */
    public const EDITABLE_BUILDERS = ['inline_gaps', 'table', 'flowchart', 'diagram_pins'];

    /**
     * Tipe builder aktif untuk baris katalog, atau null bila memakai editor kartu biasa.
     *
     * @param  array<string, mixed>  $row
     */
    public static function builderOf(array $row): ?string
    {
        $builder = $row['builder'] ?? null;

        return is_string($builder) && in_array($builder, self::EDITABLE_BUILDERS, true) ? $builder : null;
    }

    public const EXAM_LABELS = [
        'ielts' => 'IELTS',
        'toefl_ibt' => 'TOEFL iBT',
        'toefl_itp' => 'TOEFL ITP',
        'toeic' => 'TOEIC',
        'custom' => 'Custom',
    ];

    public const SECTION_LABELS = [
        'structure' => 'Structure & Written Expression',
    ];

    /**
     * Opsi tetap untuk preset choice (K-6): tidak bisa diubah instructor.
     */
    public const PRESET_OPTIONS = [
        'tfng' => ['TRUE', 'FALSE', 'NOT GIVEN'],
        'ynng' => ['YES', 'NO', 'NOT GIVEN'],
    ];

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

    /**
     * Tipe yang bisa dibuat di editor untuk satu ujian dan section.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function editableFor(string $exam, string $section): array
    {
        return array_filter(
            self::forExamSection($exam, $section),
            fn (array $row) => in_array($row['mechanism'], self::EDITABLE_MECHANISMS, true),
        );
    }

    /**
     * Tipe yang tampil di halaman pemilih tipe bundle baru (menyembunyikan key lama bertanda picker_hidden).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function pickerFor(string $exam, string $section): array
    {
        return array_filter(
            self::editableFor($exam, $section),
            fn (array $row) => empty($row['picker_hidden']),
        );
    }

    /**
     * Ujian di pemilih tipe: ujian di katalog yang punya tipe editable, ditambah "custom".
     *
     * @return list<string>
     */
    public static function editorExams(): array
    {
        $exams = [];

        foreach (self::all() as $row) {
            if (in_array($row['mechanism'], self::EDITABLE_MECHANISMS, true)) {
                $exams[$row['exam']] = true;
            }
        }

        return array_merge(array_keys($exams), [self::EXAM_CUSTOM]);
    }

    /**
     * Section yang punya tipe editable untuk satu ujian.
     *
     * @return list<string>
     */
    public static function editorSections(string $exam): array
    {
        return array_values(array_filter(self::sections(), fn (string $section) => self::editableFor($exam, $section) !== []));
    }

    public static function examLabel(string $exam): string
    {
        return self::EXAM_LABELS[$exam] ?? strtoupper($exam);
    }

    public static function sectionLabel(string $section): string
    {
        return self::SECTION_LABELS[$section] ?? ucfirst($section);
    }

    /**
     * Label bundle "Ujian . Section . Tipe".
     */
    public static function label(string $exam, string $section, string $catalogKey): string
    {
        $type = self::find($catalogKey)['name'] ?? $catalogKey;

        return self::examLabel($exam).' . '.self::sectionLabel($section).' . '.$type;
    }
}
