<?php

namespace App\Services\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentItem;
use Illuminate\Support\Collection;

/**
 * Menyusun rekap hasil Assessment per siswa, baris ekspor Excel, dan detail attempt per nomor soal.
 */
class AssessmentResultService
{
    public const MODE_BEST = 'best';

    public const MODE_LATEST = 'latest';

    public const WRITING_STATUS_LABELS = [
        AssessmentAttempt::WRITING_NONE => 'Tidak ada',
        AssessmentAttempt::WRITING_PENDING => 'Menunggu AI',
        AssessmentAttempt::WRITING_AI_DONE => 'Draf AI',
        AssessmentAttempt::WRITING_REVIEWED => 'Disetujui',
        AssessmentAttempt::WRITING_FAILED => 'Gagal AI',
    ];

    public static function resolveMode(?string $mode): string
    {
        return in_array($mode, [self::MODE_BEST, self::MODE_LATEST], true)
            ? $mode
            : self::MODE_BEST;
    }

    /**
     * @return array{
     *   sections: array<string, array{code: string, label: string, is_writing: bool}>,
     *   rows: list<array{attempt: AssessmentAttempt, attempt_count: int}>,
     *   has_writing: bool
     * }
     */
    public function buildRecap(Assessment $assessment, string $mode): array
    {
        $sections = $this->extractSections($assessment);
        $hasWriting = collect($sections)->contains('is_writing', true);

        $attempts = AssessmentAttempt::query()
            ->where('assessment_id', $assessment->id)
            ->where('status', AssessmentAttempt::STATUS_SUBMITTED)
            ->with('student:id,name,email')
            ->get();

        $rows = $attempts
            ->groupBy('student_id')
            ->map(function (Collection $studentAttempts) use ($mode) {
                $chronological = $studentAttempts
                    ->sort(fn (AssessmentAttempt $a, AssessmentAttempt $b) => $this->compareLatest($b, $a))
                    ->values();
                /** @var AssessmentAttempt $first */
                $first = $chronological->first();
                /** @var AssessmentAttempt $latest */
                $latest = $chronological->last();

                return [
                    'attempt' => $this->pickAttempt($studentAttempts, $mode),
                    'attempt_count' => $studentAttempts->count(),
                    'first_attempt' => $first,
                    'latest_attempt' => $latest,
                    'first_score' => $this->attemptSummaryScore($first),
                    'latest_score' => $this->attemptSummaryScore($latest),
                ];
            })
            ->sortBy(fn (array $row) => mb_strtolower((string) ($row['attempt']->student?->name ?? '')))
            ->values()
            ->all();

        return [
            'sections' => $sections,
            'rows' => $rows,
            'has_writing' => $hasWriting,
        ];
    }

    /**
     * @return array{headings: list<string>, rows: list<list<string>>}
     */
    public function buildExportData(Assessment $assessment, string $mode): array
    {
        $recap = $this->buildRecap($assessment, $mode);

        $headings = ['Nama', 'Email', 'Attempt', 'Waktu Kirim'];
        if ($assessment->isPlacement()) {
            $headings[] = 'Skor Awal';
            $headings[] = 'Skor Terakhir';
        }
        foreach ($recap['sections'] as $section) {
            $headings[] = $section['label'].' (Mentah)';
            $headings[] = $section['label'].' (Perkiraan)';
        }
        $headings[] = 'Overall';
        $headings[] = 'Status Writing';

        $rows = [];
        foreach ($recap['rows'] as $entry) {
            /** @var AssessmentAttempt $attempt */
            $attempt = $entry['attempt'];
            $student = $attempt->student;

            $line = [
                $student?->name ?? '-',
                $student?->email ?? '-',
                (string) $entry['attempt_count'],
                $attempt->submitted_at?->format('Y-m-d H:i') ?? '-',
            ];

            if ($assessment->isPlacement()) {
                $line[] = $entry['first_score'];
                $line[] = $entry['latest_score'];
            }

            $raw = is_array($attempt->raw_scores) ? $attempt->raw_scores : [];
            $est = is_array($attempt->estimated) ? $attempt->estimated : [];

            foreach ($recap['sections'] as $section) {
                $code = $section['code'];
                if ($section['is_writing']) {
                    $line[] = 'Dinilai rubrik';
                } elseif (isset($raw[$code])) {
                    $line[] = self::formatPoints($raw[$code]['points'] ?? null, '.')
                        .' / '
                        .self::formatPoints($raw[$code]['max'] ?? null, '.');
                } else {
                    $line[] = 'belum ada data';
                }

                $line[] = isset($est[$code]) && $est[$code] !== '' ? (string) $est[$code] : 'belum ada data';
            }

            $line[] = isset($est['overall']) && $est['overall'] !== '' ? (string) $est['overall'] : 'belum ada data';
            $line[] = self::WRITING_STATUS_LABELS[$attempt->writing_status] ?? (string) $attempt->writing_status;

            $rows[] = $line;
        }

        return [
            'headings' => $headings,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{
     *   sections: array<string, array{code: string, label: string, is_writing: bool}>,
     *   items: list<array<string, mixed>>
     * }
     */
    public function buildAttemptDetail(Assessment $assessment, AssessmentAttempt $attempt): array
    {
        $sections = $this->extractSections($assessment);
        $numbers = Numbering::forAssessment($assessment);
        $placement = AttemptService::itemPlacement($assessment);
        $answersByItem = $attempt->answers->keyBy('item_id');

        $items = [];
        foreach ($placement as $itemId => [$item, $part]) {
            /** @var AssessmentAnswer|null $answer */
            $answer = $answersByItem->get($itemId);
            $response = $answer?->response;
            $isFill = $item->mechanism === AssessmentItem::MECHANISM_FILL;
            $responseText = is_string($response) ? trim($response) : '';
            $normalizedResponse = $isFill ? AnswerNormalizer::normalize($responseText) : '';
            $isOverridden = $answer !== null && $answer->override_points !== null;
            $isCorrect = $answer?->effectiveIsCorrect();
            $isAlreadyKey = $normalizedResponse !== '' && $this->responseMatchesKeys($item, $normalizedResponse);

            $canAcceptFill = $isFill
                && $answer !== null
                && $normalizedResponse !== ''
                && ($isCorrect !== true || ($isOverridden && ! $isAlreadyKey));

            $items[] = [
                'answer' => $answer,
                'number' => $numbers[$itemId] ?? null,
                'section' => $part->section,
                'section_label' => $sections[$part->section]['label'] ?? Catalog::sectionLabel($part->section),
                'mechanism' => $item->mechanism,
                'response' => $response,
                'keys_text' => $this->formatAnswerKeys($item),
                'points' => $answer?->effectivePoints(),
                'max_points' => (float) ($answer?->max_points ?? $item->points),
                'is_correct' => $isCorrect,
                'is_overridden' => $isOverridden,
                'override_note' => $answer?->override_note,
                'can_accept_fill' => $canAcceptFill,
                'writing_review_url' => $item->mechanism === AssessmentItem::MECHANISM_WRITING && $answer !== null
                    ? route('instructor.assessments.writing.show', [$assessment, $answer])
                    : null,
            ];
        }

        return [
            'sections' => $sections,
            'items' => $items,
        ];
    }

    /**
     * @return array<string, array{code: string, label: string, is_writing: bool}>
     */
    public function extractSections(Assessment $assessment): array
    {
        $sections = [];

        foreach ($assessment->parts as $part) {
            $hasWriting = $part->bundles->flatMap->items->contains('mechanism', AssessmentItem::MECHANISM_WRITING);
            if (! isset($sections[$part->section])) {
                $sections[$part->section] = [
                    'code' => $part->section,
                    'label' => Catalog::sectionLabel($part->section),
                    'is_writing' => $hasWriting,
                ];
            } elseif ($hasWriting) {
                $sections[$part->section]['is_writing'] = true;
            }
        }

        return $sections;
    }

    public static function estimateLabel(Assessment $assessment): string
    {
        if ($assessment->isPlacement()) {
            return 'Perkiraan kasar (tes awal)';
        }

        $profile = Profiles::find((string) $assessment->profile_key);

        return ($profile['score']['type'] ?? null) === 'band' ? 'Perkiraan band' : 'Perkiraan skor';
    }

    public static function formatPoints(mixed $value, string $decimalSeparator = ','): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        $thousandsSeparator = $decimalSeparator === ',' ? '.' : '';

        return rtrim(rtrim(number_format((float) $value, 2, $decimalSeparator, $thousandsSeparator), '0'), $decimalSeparator);
    }

    /**
     * @param  Collection<int, AssessmentAttempt>  $attempts
     */
    private function pickAttempt(Collection $attempts, string $mode): AssessmentAttempt
    {
        if ($mode === self::MODE_LATEST) {
            /** @var AssessmentAttempt $latest */
            $latest = $attempts->sort(fn (AssessmentAttempt $a, AssessmentAttempt $b) => $this->compareLatest($a, $b))->first();

            return $latest;
        }

        /** @var AssessmentAttempt $best */
        $best = $attempts->sort(function (AssessmentAttempt $a, AssessmentAttempt $b) {
            $ptsA = $a->total_points === null ? -1.0 : (float) $a->total_points;
            $ptsB = $b->total_points === null ? -1.0 : (float) $b->total_points;
            $ptsCmp = $ptsB <=> $ptsA;
            if ($ptsCmp !== 0) {
                return $ptsCmp;
            }

            $estCmp = $this->numericEstimate($b) <=> $this->numericEstimate($a);
            if ($estCmp !== 0) {
                return $estCmp;
            }

            return $this->compareLatest($a, $b);
        })->first();

        return $best;
    }

    private function compareLatest(AssessmentAttempt $a, AssessmentAttempt $b): int
    {
        $timeCmp = ($b->submitted_at?->getTimestamp() ?? 0) <=> ($a->submitted_at?->getTimestamp() ?? 0);
        if ($timeCmp !== 0) {
            return $timeCmp;
        }

        return $b->id <=> $a->id;
    }

    private function numericEstimate(AssessmentAttempt $attempt): float
    {
        $est = is_array($attempt->estimated) ? $attempt->estimated : [];
        if (isset($est['overall']) && is_numeric($est['overall'])) {
            return (float) $est['overall'];
        }

        $numericSections = [];
        foreach ($est as $key => $val) {
            if ($key !== 'overall' && is_numeric($val)) {
                $numericSections[] = (float) $val;
            }
        }

        return $numericSections !== [] ? array_sum($numericSections) / count($numericSections) : -1.0;
    }

    /**
     * Ringkasan skor satu attempt untuk kolom "Skor Awal" dan "Skor Terakhir" Tes Awal:
     * pakai overall bila ada, atau perkiraan per section, atau skor mentah, atau "belum ada data".
     */
    private function attemptSummaryScore(AssessmentAttempt $attempt): string
    {
        $est = is_array($attempt->estimated) ? $attempt->estimated : [];
        if (isset($est['overall']) && $est['overall'] !== '') {
            return (string) $est['overall'];
        }

        $parts = [];
        foreach ($est as $section => $val) {
            if ($section !== 'overall' && $val !== null && $val !== '') {
                $parts[] = Catalog::sectionLabel((string) $section).': '.$val;
            }
        }
        if ($parts !== []) {
            return implode(' / ', $parts);
        }

        if ($attempt->total_points !== null) {
            return self::formatPoints($attempt->total_points).' / '.self::formatPoints($attempt->max_points);
        }

        return 'belum ada data';
    }

    private function responseMatchesKeys(AssessmentItem $item, string $normalizedResponse): bool
    {
        $keys = array_values(array_filter((array) (($item->answer['keys'] ?? [])), 'is_string'));
        foreach ($keys as $key) {
            if (AnswerNormalizer::normalize($key) === $normalizedResponse) {
                return true;
            }
        }

        return false;
    }

    private function formatAnswerKeys(AssessmentItem $item): string
    {
        $answer = (array) ($item->answer ?? []);

        return match ($item->mechanism) {
            AssessmentItem::MECHANISM_FILL => implode(' / ', (array) ($answer['keys'] ?? [])),
            AssessmentItem::MECHANISM_MULTI_PICK => implode(', ', (array) ($answer['correct'] ?? [])),
            AssessmentItem::MECHANISM_WRITING => 'Dinilai rubrik',
            default => is_array($answer['correct'] ?? null)
                ? implode(', ', $answer['correct'])
                : (string) ($answer['correct'] ?? '-'),
        };
    }
}
