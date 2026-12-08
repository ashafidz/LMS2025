<?php

namespace App\Services\Writing;

/**
 * Validasi balasan JSON dari AI sebelum disimpan ke writing_evaluations:
 * - JSON valid (bagian <think>...</think> atau pagar markdown ```json dibersihkan dulu).
 * - criteria lengkap sesuai rubrik, semua integer dalam rentang [min, max].
 * - feedback string tidak kosong, maksimal 3000 karakter.
 * - corrections[].quote harus benar-benar ada di esai siswa (setelah normalisasi spasi & kapital);
 *   kutipan yang tidak ada di esai dibuang (maks 5 koreksi disimpan).
 */
class ResponseValidator
{
    public const MAX_FEEDBACK_LENGTH = 3000;

    public const MAX_CORRECTIONS = 5;

    public static function validate(string $rawContent, string $rubricKey, string $essay): ValidationResult
    {
        $cleaned = self::stripWrapper($rawContent);
        $decoded = json_decode($cleaned, true);

        if (! is_array($decoded)) {
            return ValidationResult::invalid('Balasan AI bukan JSON yang valid.');
        }

        $criteriaInput = $decoded['criteria'] ?? null;
        if (! is_array($criteriaInput)) {
            return ValidationResult::invalid('Field criteria tidak ditemukan atau bukan objek.');
        }

        $expectedKeys = Rubrics::criteriaKeys($rubricKey);
        $scale = Rubrics::scale($rubricKey);
        $criteria = [];

        foreach ($expectedKeys as $key) {
            if (! array_key_exists($key, $criteriaInput)) {
                return ValidationResult::invalid("Kriteria '{$key}' tidak ditemukan.");
            }
            $value = $criteriaInput[$key];
            if (! is_int($value)) {
                return ValidationResult::invalid("Nilai kriteria '{$key}' harus bilangan bulat.");
            }
            if ($value < $scale['min'] || $value > $scale['max']) {
                return ValidationResult::invalid("Nilai kriteria '{$key}' di luar rentang {$scale['min']}-{$scale['max']}.");
            }
            $criteria[$key] = $value;
        }

        $feedback = $decoded['feedback'] ?? null;
        if (! is_string($feedback) || trim($feedback) === '') {
            return ValidationResult::invalid('Field feedback harus berupa teks yang tidak kosong.');
        }

        $feedback = trim($feedback);
        if (mb_strlen($feedback, 'UTF-8') > self::MAX_FEEDBACK_LENGTH) {
            return ValidationResult::invalid('Field feedback melebihi '.self::MAX_FEEDBACK_LENGTH.' karakter.');
        }

        $corrections = [];
        $normalizedEssay = self::normalizeForSearch($essay);
        $rawCorrections = $decoded['corrections'] ?? [];

        if (is_array($rawCorrections)) {
            foreach ($rawCorrections as $entry) {
                if (count($corrections) >= self::MAX_CORRECTIONS) {
                    break;
                }
                if (! is_array($entry)) {
                    continue;
                }

                $quote = is_string($entry['quote'] ?? null) ? trim($entry['quote']) : '';
                $suggestion = is_string($entry['suggestion'] ?? null) ? trim($entry['suggestion']) : '';
                $note = is_string($entry['note'] ?? null) ? trim($entry['note']) : '';

                if ($quote === '') {
                    continue;
                }

                $normalizedQuote = self::normalizeForSearch($quote);
                if ($normalizedQuote === '' || ! str_contains($normalizedEssay, $normalizedQuote)) {
                    // Kutipan palsu/karangan AI dibuang.
                    continue;
                }

                $corrections[] = [
                    'quote' => $quote,
                    'suggestion' => $suggestion,
                    'note' => $note,
                ];
            }
        }

        return ValidationResult::valid($criteria, $feedback, $corrections);
    }

    private static function stripWrapper(string $content): string
    {
        // Buang blok reasoning <think>...</think> bila model reasoning menyertakannya.
        $content = preg_replace('/<think>.*?<\/think>/is', '', $content) ?? $content;
        $content = trim($content);

        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $content, $matches)) {
            $content = trim($matches[1]);
        }

        return $content;
    }

    public static function normalizeForSearch(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }
}
