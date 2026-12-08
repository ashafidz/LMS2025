<?php

namespace App\Services\Writing;

/**
 * Menyorot kutipan koreksi di dalam teks esai dengan aman (escape HTML penuh, preservasi baris baru).
 * Digunakan bersama di layar Koreksi Writing (instructor) dan halaman hasil siswa.
 */
class CorrectionHighlighter
{
    /**
     * @param  list<array{quote?: string, suggestion?: string, note?: string}>  $corrections
     */
    public static function highlight(?string $essay, array $corrections): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", (string) $essay);
        if ($text === '') {
            return '';
        }

        $spans = self::findSpans($text, $corrections);
        if ($spans === []) {
            return self::escapeSegment($text);
        }

        $out = '';
        $cursor = 0;

        foreach ($spans as $span) {
            if ($span['start'] > $cursor) {
                $out .= self::escapeSegment(substr($text, $cursor, $span['start'] - $cursor));
            }

            $matched = substr($text, $span['start'], $span['length']);
            $titleParts = array_values(array_filter([
                $span['suggestion'] !== '' ? 'Saran: '.$span['suggestion'] : null,
                $span['note'] !== '' ? $span['note'] : null,
            ]));
            $title = $titleParts !== [] ? ' title="'.e(implode(' | ', $titleParts)).'"' : '';

            $out .= '<mark class="rs-wr-mark" data-correction-index="'.$span['index'].'"'.$title.'>'
                .self::escapeSegment($matched)
                .'</mark>';

            $cursor = $span['start'] + $span['length'];
        }

        if ($cursor < strlen($text)) {
            $out .= self::escapeSegment(substr($text, $cursor));
        }

        return $out;
    }

    /**
     * @param  list<array{quote?: string, suggestion?: string, note?: string}>  $corrections
     * @return list<array{start: int, length: int, index: int, suggestion: string, note: string}>
     */
    private static function findSpans(string $text, array $corrections): array
    {
        $spans = [];

        foreach ($corrections as $index => $item) {
            if (! is_array($item)) {
                continue;
            }
            $quote = trim((string) ($item['quote'] ?? ''));
            if ($quote === '') {
                continue;
            }

            $offset = 0;
            while (($pos = strpos($text, $quote, $offset)) !== false) {
                $len = strlen($quote);
                if (! self::overlaps($spans, $pos, $pos + $len)) {
                    $spans[] = [
                        'start' => $pos,
                        'length' => $len,
                        'index' => (int) $index,
                        'suggestion' => trim((string) ($item['suggestion'] ?? '')),
                        'note' => trim((string) ($item['note'] ?? '')),
                    ];
                    break;
                }
                $offset = $pos + 1;
            }
        }

        usort($spans, fn (array $a, array $b) => $a['start'] <=> $b['start']);

        return $spans;
    }

    /**
     * @param  list<array{start: int, length: int, index: int, suggestion: string, note: string}>  $spans
     */
    private static function overlaps(array $spans, int $start, int $end): bool
    {
        foreach ($spans as $span) {
            $sEnd = $span['start'] + $span['length'];
            if ($start < $sEnd && $end > $span['start']) {
                return true;
            }
        }

        return false;
    }

    private static function escapeSegment(string $segment): string
    {
        return str_replace("\n", '<br>', e($segment));
    }
}
