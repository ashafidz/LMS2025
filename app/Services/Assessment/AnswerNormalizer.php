<?php

namespace App\Services\Assessment;

/**
 * Normalisasi jawaban isian (K-1): huruf kecil, trim, spasi ganda jadi satu, tanda baca ujung dibuang,
 * apostrof lengkung jadi lurus. Kata berhubung strip dihitung satu kata. Ejaan British/American
 * tidak disamakan di sini; instructor menulisnya sebagai kunci alternatif.
 * Dipakai Grader (Run 6); editor menampilkan pratinjau yang sama (public/js/assessment-bundle-editor.js).
 */
class AnswerNormalizer
{
    private const CURLY_APOSTROPHES = ["\u{2018}", "\u{2019}", "\u{201B}", "\u{2032}"];

    public static function normalize(?string $value): string
    {
        $value = str_replace(self::CURLY_APOSTROPHES, "'", (string) $value);
        $value = mb_strtolower($value, 'UTF-8');
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = trim($value);

        // Tanda baca di ujung (termasuk yang berulang dan diselingi spasi): "london ." -> "london"
        $value = preg_replace('/[\s.,;:!?]+$/u', '', $value) ?? $value;

        return trim($value);
    }

    /**
     * Jumlah kata setelah normalisasi. "check-in" = 1 kata.
     */
    public static function wordCount(?string $value): int
    {
        $value = self::normalize($value);

        return $value === '' ? 0 : count(explode(' ', $value));
    }

    /**
     * Kunci dari textarea (satu per baris): baris kosong dibuang, duplikat (setelah normalisasi) dibuang.
     *
     * @return list<string>
     */
    public static function keysFromText(?string $text): array
    {
        $keys = [];
        $seen = [];

        foreach (preg_split('/\R/u', (string) $text) ?: [] as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', $line) ?? $line);
            $normalized = self::normalize($line);

            if ($normalized === '' || isset($seen[$normalized])) {
                continue;
            }

            $seen[$normalized] = true;
            $keys[] = $line;
        }

        return $keys;
    }
}
