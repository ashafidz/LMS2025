<?php

namespace App\Services\Assessment;

use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use LogicException;

/**
 * Nilai satu butir dari response siswa. Murni: hanya membaca atribut item dan bundle yang sudah dimuat,
 * tanpa query DB, waktu, atau config.
 *
 * Response tidak valid (tipe salah, null, array untuk choice, huruf di luar opsi) bernilai 0, bukan exception.
 * - fill: string; dinormalisasi (AnswerNormalizer) lalu dibandingkan dengan setiap kunci. Jumlah kata > max_words
 *   = salah (dicek sebelum mencocokkan, juga untuk kata bilangan). Angka: kunci "450" menerima "four hundred and
 *   fifty" dan sebaliknya (NumberWords). Ejaan lain hanya benar bila tertulis sebagai kunci.
 * - choice, match: satu huruf yang ada di opsi butir (choice) atau pool bundle (match).
 * - multi_pick: array huruf, urutan bebas; 1 poin per huruf benar; lebih dari `choose` huruf atau huruf di luar opsi = 0.
 * - letters: string kata lengkap, dibandingkan dalam huruf kecil (trim).
 * - order: array string potongan kata; benar hanya bila urutan persis sama dengan `sequence`.
 * - writing: points null (Run 10).
 */
class Grader
{
    public static function grade(AssessmentItem $item, AssessmentBundle $bundle, mixed $response): GradeResult
    {
        $answer = (array) ($item->answer ?? []);
        $max = (float) $item->points;

        return match ($item->mechanism) {
            AssessmentItem::MECHANISM_FILL => self::fill($answer, $bundle, $response, $max),
            AssessmentItem::MECHANISM_CHOICE => self::letter($answer, self::lettersOf($item->options), $response, $max),
            AssessmentItem::MECHANISM_MATCH => self::letter($answer, self::lettersOf($bundle->pool), $response, $max),
            AssessmentItem::MECHANISM_MULTI_PICK => self::multiPick($answer, self::lettersOf($item->options), $response),
            AssessmentItem::MECHANISM_LETTERS => self::letters($answer, $response, $max),
            AssessmentItem::MECHANISM_ORDER => self::order($answer, $response, $max),
            AssessmentItem::MECHANISM_WRITING => new GradeResult(null, $max, null),
            default => throw new LogicException("Mechanism tidak dikenal: {$item->mechanism}."),
        };
    }

    private static function fill(array $answer, AssessmentBundle $bundle, mixed $response, float $max): GradeResult
    {
        if (! is_string($response) && ! is_int($response)) {
            return GradeResult::wrong($max);
        }

        $given = AnswerNormalizer::normalize((string) $response);
        if ($given === '') {
            return GradeResult::wrong($max);
        }

        $maxWords = $answer['max_words'] ?? ($bundle->settings['max_words'] ?? null);
        if ($maxWords !== null && AnswerNormalizer::wordCount($given) > (int) $maxWords) {
            return GradeResult::wrong($max);
        }

        $givenNumber = self::numberOf($given);

        foreach ((array) ($answer['keys'] ?? []) as $key) {
            if (! is_string($key)) {
                continue;
            }
            $key = AnswerNormalizer::normalize($key);
            if ($key === $given) {
                return GradeResult::correct($max);
            }
            if ($givenNumber !== null && self::numberOf($key) === $givenNumber) {
                return GradeResult::correct($max);
            }
        }

        return GradeResult::wrong($max);
    }

    /**
     * Angka dari teks yang sudah dinormalisasi: digit ("450", "1,000") atau kata bilangan. Selain itu null.
     */
    private static function numberOf(string $text): ?int
    {
        if (preg_match('/^\d{1,3}(,\d{3})+$|^\d+$/', $text)) {
            $digits = str_replace(',', '', $text);

            return strlen($digits) <= 7 ? (int) $digits : null;
        }

        return NumberWords::toNumber($text);
    }

    /**
     * @param  list<string>  $letters
     */
    private static function letter(array $answer, array $letters, mixed $response, float $max): GradeResult
    {
        if (! is_string($response) || ! in_array($response, $letters, true)) {
            return GradeResult::wrong($max);
        }

        return $response === ($answer['correct'] ?? null) ? GradeResult::correct($max) : GradeResult::wrong($max);
    }

    /**
     * @param  list<string>  $letters
     */
    private static function multiPick(array $answer, array $letters, mixed $response): GradeResult
    {
        $correct = array_values(array_filter((array) ($answer['correct'] ?? []), 'is_string'));
        $choose = (int) ($answer['choose'] ?? count($correct));
        $max = (float) $choose;

        if (! is_array($response)) {
            return GradeResult::wrong($max);
        }
        foreach ($response as $letter) {
            if (! is_string($letter) || ! in_array($letter, $letters, true)) {
                return GradeResult::wrong($max);
            }
        }

        $picked = array_values(array_unique($response));
        if ($picked === [] || count($picked) > $choose) {
            return GradeResult::wrong($max);
        }

        $hits = count(array_intersect($picked, $correct));

        return new GradeResult((float) $hits, $max, $hits === $choose);
    }

    private static function letters(array $answer, mixed $response, float $max): GradeResult
    {
        if (! is_string($response)) {
            return GradeResult::wrong($max);
        }

        $expected = mb_strtolower(trim((string) ($answer['word'] ?? '')));
        $given = mb_strtolower(trim($response));

        if ($expected === '' || $given === '') {
            return GradeResult::wrong($max);
        }

        return $given === $expected ? GradeResult::correct($max) : GradeResult::wrong($max);
    }

    private static function order(array $answer, mixed $response, float $max): GradeResult
    {
        $expected = array_values(array_filter((array) ($answer['sequence'] ?? []), 'is_string'));
        if ($expected === [] || ! is_array($response) || count($response) !== count($expected)) {
            return GradeResult::wrong($max);
        }

        $given = array_values($response);
        foreach ($given as $chunk) {
            if (! is_string($chunk)) {
                return GradeResult::wrong($max);
            }
        }

        return $given === $expected ? GradeResult::correct($max) : GradeResult::wrong($max);
    }

    /**
     * @return list<string>
     */
    private static function lettersOf(mixed $rows): array
    {
        return array_values(array_filter(array_map(
            fn ($row) => is_array($row) ? ($row['letter'] ?? null) : null,
            is_array($rows) ? $rows : [],
        ), 'is_string'));
    }
}
