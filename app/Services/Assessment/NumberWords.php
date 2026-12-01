<?php

namespace App\Services\Assessment;

/**
 * Kata bilangan bahasa Inggris <-> angka, 0 sampai 999999. Dipakai Grader untuk isian angka:
 * "four hundred and fifty" = 450, "twenty-one" = 21, "one thousand and five" = 1005.
 * "and" hanya boleh setelah "hundred" atau "thousand"; strip dan spasi sama-sama diterima ("twenty one").
 */
class NumberWords
{
    public const MAX = 999999;

    private const SMALL = [
        'zero' => 0, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6,
        'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12,
        'thirteen' => 13, 'fourteen' => 14, 'fifteen' => 15, 'sixteen' => 16, 'seventeen' => 17,
        'eighteen' => 18, 'nineteen' => 19,
    ];

    private const TENS = [
        'twenty' => 20, 'thirty' => 30, 'forty' => 40, 'fifty' => 50,
        'sixty' => 60, 'seventy' => 70, 'eighty' => 80, 'ninety' => 90,
    ];

    /**
     * Angka dari kata bilangan, atau null bila bukan kata bilangan yang sah.
     */
    public static function toNumber(?string $text): ?int
    {
        $text = mb_strtolower(trim((string) $text), 'UTF-8');
        $tokens = preg_split('/[\s\-]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($tokens === []) {
            return null;
        }
        if ($tokens === ['zero']) {
            return 0;
        }

        $i = 0;
        $value = self::parseBelowThousand($tokens, $i);
        if ($value === null) {
            return null;
        }

        if (($tokens[$i] ?? null) === 'thousand') {
            $i++;
            $value *= 1000;

            if ($i < count($tokens)) {
                $hasAnd = $tokens[$i] === 'and';
                if ($hasAnd) {
                    $i++;
                }
                $rest = self::parseBelowThousand($tokens, $i);
                if ($rest === null || ($hasAnd && $rest >= 100)) {
                    return null;
                }
                $value += $rest;
            }
        }

        return $i === count($tokens) ? $value : null;
    }

    /**
     * Kata bilangan gaya British untuk 0-999999 ("four hundred and fifty").
     */
    public static function toWords(int $number): string
    {
        if ($number < 0 || $number > self::MAX) {
            throw new \InvalidArgumentException('NumberWords mendukung 0 sampai '.self::MAX.'.');
        }
        if ($number === 0) {
            return 'zero';
        }

        $thousands = intdiv($number, 1000);
        $rest = $number % 1000;
        $parts = [];

        if ($thousands > 0) {
            $parts[] = self::belowThousandWords($thousands).' thousand';
        }
        if ($rest > 0) {
            $parts[] = ($thousands > 0 && $rest < 100 ? 'and ' : '').self::belowThousandWords($rest);
        }

        return implode(' ', $parts);
    }

    /**
     * 1-999 dari token mulai $i: [kecil "hundred" ["and"]] (puluhan [satuan] | 1-19). $i maju sejauh yang terbaca.
     *
     * @param  list<string>  $tokens
     */
    private static function parseBelowThousand(array $tokens, int &$i): ?int
    {
        $value = 0;
        $start = $i;

        $first = $tokens[$i] ?? null;
        if (isset(self::SMALL[$first]) && $first !== 'zero' && self::SMALL[$first] < 10 && ($tokens[$i + 1] ?? null) === 'hundred') {
            $value = self::SMALL[$first] * 100;
            $i += 2;

            if (($tokens[$i] ?? null) === 'and') {
                $i++;
                $tail = self::parseBelowHundred($tokens, $i);

                return $tail === null ? null : $value + $tail;
            }
        }

        $tail = self::parseBelowHundred($tokens, $i);
        if ($tail !== null) {
            return $value + $tail;
        }

        return $i > $start && $value > 0 ? $value : null;
    }

    /**
     * 1-99: puluhan [satuan 1-9] atau 1-19.
     *
     * @param  list<string>  $tokens
     */
    private static function parseBelowHundred(array $tokens, int &$i): ?int
    {
        $word = $tokens[$i] ?? null;

        if (isset(self::TENS[$word])) {
            $value = self::TENS[$word];
            $i++;
            $unit = $tokens[$i] ?? null;
            if (isset(self::SMALL[$unit]) && self::SMALL[$unit] >= 1 && self::SMALL[$unit] <= 9) {
                $value += self::SMALL[$unit];
                $i++;
            }

            return $value;
        }

        if (isset(self::SMALL[$word]) && $word !== 'zero') {
            $i++;

            return self::SMALL[$word];
        }

        return null;
    }

    private static function belowThousandWords(int $n): string
    {
        $hundreds = intdiv($n, 100);
        $rest = $n % 100;
        $words = [];

        if ($hundreds > 0) {
            $words[] = array_search($hundreds, self::SMALL, true).' hundred';
        }
        if ($rest > 0) {
            if ($hundreds > 0) {
                $words[] = 'and';
            }
            if ($rest < 20) {
                $words[] = array_search($rest, self::SMALL, true);
            } else {
                $unit = $rest % 10;
                $tens = array_search($rest - $unit, self::TENS, true);
                $words[] = $unit > 0 ? $tens.'-'.array_search($unit, self::SMALL, true) : $tens;
            }
        }

        return implode(' ', $words);
    }
}
