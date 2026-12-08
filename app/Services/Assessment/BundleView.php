<?php

namespace App\Services\Assessment;

use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Services\Assessment\Layout\LayoutBuilders;
use Illuminate\Support\Facades\Storage;

/**
 * Data tampilan bundle untuk partial `student.assessments.partials._bundle` (Run 9b): dipakai halaman pengerjaan
 * siswa dan pratinjau instructor, jadi keduanya melihat tampilan yang sama.
 *
 * bundle()/item() tidak pernah memuat kunci jawaban atau pembahasan; hanya `choose` (multi_pick) dan `max_words`
 * (fill) diambil dari `answer` karena tampil di soal. Kunci untuk instructor lewat keyText(), terpisah.
 */
class BundleView
{
    /** Pengaturan bundle yang boleh tampil ke siswa. */
    private const PUBLIC_SETTINGS = ['options_reusable', 'max_words', 'answer_format', 'options_audio_only', 'preset', 'task_kind', 'min_words'];

    /**
     * @param  iterable<AssessmentItem>  $items  butir yang ditampilkan, berurutan
     * @param  array<int|string, array{0: int, 1: int}>  $numbers  item id => [awal, akhir]
     * @return array<string, mixed>
     */
    public static function bundle(AssessmentBundle $bundle, iterable $items, array $numbers): array
    {
        $rows = [];
        foreach ($items as $item) {
            $rows[] = self::item($item, $bundle, $numbers[$item->id] ?? null);
        }

        return [
            'id' => $bundle->id,
            'title' => $bundle->title,
            'instructions' => $bundle->instructions,
            'stimulus_type' => $bundle->stimulus_type,
            'passage' => $bundle->passage,
            'image_url' => $bundle->image_path ? Storage::disk('public')->url($bundle->image_path) : null,
            'has_audio' => (bool) $bundle->audio_path,
            'pool' => $bundle->pool,
            'layout' => $bundle->layout,
            'settings' => array_intersect_key((array) ($bundle->settings ?? []), array_flip(self::PUBLIC_SETTINGS)),
            'items' => $rows,
        ];
    }

    /**
     * @param  array{0: int, 1: int}|null  $number
     * @return array<string, mixed>
     */
    public static function item(AssessmentItem $item, AssessmentBundle $bundle, ?array $number): array
    {
        $answer = (array) ($item->answer ?? []);

        return [
            'id' => $item->id,
            'number' => $number,
            'mechanism' => $item->mechanism,
            'prompt' => $item->prompt,
            'options' => in_array($item->mechanism, [AssessmentItem::MECHANISM_CHOICE, AssessmentItem::MECHANISM_MULTI_PICK], true) ? $item->options : null,
            'choose' => $item->mechanism === AssessmentItem::MECHANISM_MULTI_PICK ? (int) ($answer['choose'] ?? 1) : null,
            'max_words' => $item->mechanism === AssessmentItem::MECHANISM_FILL
                ? ($answer['max_words'] ?? ($bundle->settings['max_words'] ?? null))
                : null,
            'min_words' => $item->mechanism === AssessmentItem::MECHANISM_WRITING
                ? ($bundle->settings['min_words'] ?? null)
                : null,
        ];
    }

    /**
     * Kunci jawaban yang dibaca manusia (hanya untuk instructor dan hasil siswa bila reveal_answers).
     *
     * @param  array<string, mixed>  $answer  kolom `answer` butir
     */
    public static function keyText(string $mechanism, array $answer): string
    {
        return match ($mechanism) {
            AssessmentItem::MECHANISM_FILL => implode(' / ', (array) ($answer['keys'] ?? [])),
            AssessmentItem::MECHANISM_MULTI_PICK => implode(', ', (array) ($answer['correct'] ?? [])),
            AssessmentItem::MECHANISM_WRITING => '-',
            default => is_array($answer['correct'] ?? null) ? implode(', ', $answer['correct']) : (string) ($answer['correct'] ?? '-'),
        };
    }

    /**
     * Contoh statis satu tipe soal untuk pemilih tipe (Run 4 langkah 2). Tidak memakai database; teks contoh
     * buatan sendiri, bukan soal resmi.
     *
     * @param  array<string, mixed>  $row  baris katalog
     * @return array<string, mixed>
     */
    public static function sample(array $row): array
    {
        $mechanism = $row['mechanism'];
        $preset = $row['default_settings']['preset'] ?? null;
        $letters = fn (array $texts) => array_map(fn ($t, $i) => ['letter' => chr(65 + $i), 'text' => e($t)], $texts, array_keys($texts));

        $item = fn (int $n, string $prompt, ?array $options = null, ?int $choose = null, ?int $maxWords = null, ?int $minWords = null) => [
            'id' => 'sample-'.$row['key'].'-'.$n,
            'number' => $mechanism === AssessmentItem::MECHANISM_MULTI_PICK ? [$n, $n + (int) $choose - 1] : [$n, $n],
            'mechanism' => $mechanism,
            'prompt' => '<p>'.e($prompt).'</p>',
            'options' => $options,
            'choose' => $choose,
            'max_words' => $maxWords,
            'min_words' => $minWords,
        ];

        $pool = null;
        $layout = null;
        $sampleImageUrl = null;
        $settings = [];
        $builder = is_string($row['builder'] ?? null) ? $row['builder'] : null;
        $layoutBuilder = LayoutBuilders::for($builder);
        if ($layoutBuilder !== null) {
            $sampleLayout = $layoutBuilder->sample($row['key']);
            $layout = $sampleLayout['layout'];
            $sampleImageUrl = is_string($sampleLayout['image_url'] ?? null) ? $sampleLayout['image_url'] : null;
            $samplePrompts = is_array($sampleLayout['prompts'] ?? null) ? array_values($sampleLayout['prompts']) : [];
            $maxWords = $mechanism === AssessmentItem::MECHANISM_FILL ? 2 : null;
            $itemCount = max(0, (int) $sampleLayout['item_count']);
            $items = $itemCount > 0
                ? array_map(
                    fn (int $n) => $item($n, (string) ($samplePrompts[$n - 1] ?? ''), maxWords: $maxWords),
                    range(1, $itemCount),
                )
                : [];
        } else {
            $items = match ($mechanism) {
                AssessmentItem::MECHANISM_FILL => [
                    $item(1, 'The library opens at ________ on weekdays.', maxWords: 2),
                    $item(2, 'Visitors must leave their bags in the ________.', maxWords: 2),
                ],
                AssessmentItem::MECHANISM_MULTI_PICK => [
                    $item(1, 'Which TWO facilities does the speaker mention?', $letters(['a cafe', 'a gym', 'a car park', 'a garden', 'a cinema']), 2),
                ],
                AssessmentItem::MECHANISM_MATCH => [
                    $item(1, 'Paragraph A'),
                    $item(2, 'Paragraph B'),
                ],
                AssessmentItem::MECHANISM_WRITING => [
                    $item(
                        1,
                        'Write your response to the task prompt here.',
                        minWords: isset($row['default_settings']['min_words']) ? (int) $row['default_settings']['min_words'] : null,
                    ),
                ],
                default => $preset !== null
                    ? [$item(1, 'The museum was built in the last century.', $letters(Catalog::PRESET_OPTIONS[$preset]))]
                    : [$item(1, 'Why did the student visit the office?', $letters(['to pay a fee', 'to collect a card', 'to change a course']))],
            };
        }

        if ($mechanism === AssessmentItem::MECHANISM_MATCH) {
            $pool = $letters(['A new way of farming', 'The cost of transport', 'Early history of the town', 'Plans for the future']);
        }
        if ($mechanism === AssessmentItem::MECHANISM_FILL && $settings === []) {
            $settings = ['max_words' => 2, 'answer_format' => 'NO MORE THAN TWO WORDS'];
        }
        if ($mechanism === AssessmentItem::MECHANISM_WRITING && $settings === []) {
            $settings = array_intersect_key((array) ($row['default_settings'] ?? []), array_flip(self::PUBLIC_SETTINGS));
        }

        return [
            'id' => 'sample-'.$row['key'],
            'title' => 'Contoh: '.$row['name'],
            'instructions' => ($row['default_instructions'] ?? null) ? '<p>'.e(strip_tags((string) $row['default_instructions'])).'</p>' : null,
            'stimulus_type' => $row['stimulus'],
            'passage' => in_array($row['stimulus'], [AssessmentBundle::STIMULUS_PASSAGE, AssessmentBundle::STIMULUS_PASSAGE_IMAGE], true)
                ? '<p><strong>A</strong> Farmers in the region began to use new tools in the early 1900s.</p><p><strong>B</strong> Moving goods to the coast was expensive until the railway opened.</p>'
                : null,
            'image_url' => $sampleImageUrl,
            'has_audio' => false,
            'pool' => $pool,
            'layout' => $layout,
            'settings' => $settings,
            'items' => $items,
        ];
    }
}
