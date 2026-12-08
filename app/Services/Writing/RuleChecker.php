<?php

namespace App\Services\Writing;

use App\Support\HtmlText;

/**
 * Aturan pasti penilaian Writing di server (tanpa AI, K-8):
 * - Hitung kata: pisah spasi, kata berhubung strip ("check-in") dihitung 1 kata.
 * - Kalimat yang persis sama dengan kalimat di soal (setelah normalisasi) dikeluarkan dari hitungan kata.
 * - Kosong atau seluruhnya salinan soal -> band 0 / skor 0.
 * - IELTS dengan kata efektif <= 20 -> band 1 di semua kriteria.
 */
class RuleChecker
{
    public const IELTS_SHORT_WORD_LIMIT = 20;

    private const CURLY_APOSTROPHES = ["\u{2018}", "\u{2019}", "\u{201B}", "\u{2032}"];

    /**
     * Hitung kata polos (pisah spasi, kata strip = 1). Sama dengan penghitung kata di browser siswa.
     */
    public static function countWords(?string $text): int
    {
        $clean = trim(preg_replace('/\s+/u', ' ', (string) $text) ?? '');

        return $clean === '' ? 0 : count(explode(' ', $clean));
    }

    /**
     * Evaluasi aturan server sebelum memanggil AI.
     * Bila $result->matched === true, simpan hasil source=rule dan jangan panggil AI.
     */
    public static function check(?string $essay, ?string $promptHtml, string $rubricKey): RuleCheckResult
    {
        $essayText = trim((string) $essay);
        $rawWordCount = self::countWords($essayText);
        $criteriaKeys = Rubrics::criteriaKeys($rubricKey);
        $isIelts = Rubrics::isIelts($rubricKey);

        if ($rawWordCount === 0) {
            return new RuleCheckResult(
                matched: true,
                wordCount: 0,
                rawWordCount: 0,
                copiedWordCount: 0,
                criteria: array_fill_keys($criteriaKeys, 0),
                taskScore: 0.0,
                feedback: 'Jawaban kosong sehingga mendapat nilai 0.',
                reason: 'empty',
            );
        }

        $promptPlain = HtmlText::toPlainText($promptHtml);
        $promptSentences = self::sentenceSet($promptPlain);

        $effectiveWordCount = 0;
        $copiedWordCount = 0;

        foreach (self::splitSentences($essayText) as $sentence) {
            $words = self::countWords($sentence);
            if ($words === 0) {
                continue;
            }

            $normalized = self::normalizeSentence($sentence);
            if ($normalized !== '' && isset($promptSentences[$normalized])) {
                $copiedWordCount += $words;
            } else {
                $effectiveWordCount += $words;
            }
        }

        if ($effectiveWordCount === 0) {
            $isCopied = $copiedWordCount > 0;

            return new RuleCheckResult(
                matched: true,
                wordCount: 0,
                rawWordCount: $rawWordCount,
                copiedWordCount: $copiedWordCount,
                criteria: array_fill_keys($criteriaKeys, 0),
                taskScore: 0.0,
                feedback: $isCopied
                    ? 'Seluruh jawaban merupakan salinan kalimat dari soal sehingga tidak dihitung dan mendapat nilai 0.'
                    : 'Jawaban kosong sehingga mendapat nilai 0.',
                reason: $isCopied ? 'copied' : 'empty',
            );
        }

        if ($isIelts && $effectiveWordCount <= self::IELTS_SHORT_WORD_LIMIT) {
            return new RuleCheckResult(
                matched: true,
                wordCount: $effectiveWordCount,
                rawWordCount: $rawWordCount,
                copiedWordCount: $copiedWordCount,
                criteria: array_fill_keys($criteriaKeys, 1),
                taskScore: 1.0,
                feedback: "Jawaban hanya memiliki {$effectiveWordCount} kata efektif (20 kata atau kurang), sehingga sesuai rubrik IELTS mendapat Band 1.",
                reason: 'too_short',
            );
        }

        return new RuleCheckResult(
            matched: false,
            wordCount: $effectiveWordCount,
            rawWordCount: $rawWordCount,
            copiedWordCount: $copiedWordCount,
        );
    }

    /**
     * @return list<string>
     */
    private static function splitSentences(string $text): array
    {
        $parts = preg_split('/(?:[.!?]+|\R+)/u', $text) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn (string $s) => $s !== ''));
    }

    /**
     * @return array<string, true>
     */
    private static function sentenceSet(string $text): array
    {
        $set = [];
        foreach (self::splitSentences($text) as $sentence) {
            $normalized = self::normalizeSentence($sentence);
            if ($normalized !== '') {
                $set[$normalized] = true;
            }
        }

        return $set;
    }

    public static function normalizeSentence(string $sentence): string
    {
        $sentence = str_replace(self::CURLY_APOSTROPHES, "'", $sentence);
        $sentence = mb_strtolower($sentence, 'UTF-8');
        $sentence = preg_replace('/[^\p{L}\p{N}\s\-\']/u', ' ', $sentence) ?? $sentence;
        $sentence = preg_replace('/\s+/u', ' ', $sentence) ?? $sentence;

        return trim($sentence);
    }
}
