<?php

namespace App\Services\Assessment;

use App\Support\HtmlSanitizer;

/**
 * Merender blok tata letak visual bundle (K-19): menyisipkan komponen celah inline ke HTML/struktur yang aman.
 */
class LayoutRenderer
{
    /**
     * Render layout `inline_gaps`: sanitasi HTML body lalu ganti setiap token {{i}} dengan partial `_inline_gap`.
     *
     * @param  array<string, mixed>  $bundle
     */
    public static function renderInlineGaps(array $bundle): string
    {
        $layout = is_array($bundle['layout'] ?? null) ? $bundle['layout'] : [];
        $items = array_values((array) ($bundle['items'] ?? []));
        $cleanHtml = HtmlSanitizer::clean((string) ($layout['body'] ?? ''));

        if ($cleanHtml === '') {
            return '';
        }

        return (string) preg_replace_callback('/\{\{(\d+)\}\}/', function (array $match) use ($items) {
            $index = (int) $match[1];
            if (! isset($items[$index])) {
                return '';
            }

            $item = $items[$index];

            return trim(view('student.assessments.partials._inline_gap', [
                'item' => $item,
                'num' => self::numberLabel($item['number'] ?? null),
            ])->render());
        }, $cleanHtml);
    }

    /**
     * @param  array{0: int, 1: int}|null  $number
     */
    public static function numberLabel(?array $number): string
    {
        if ($number === null) {
            return '?';
        }

        return $number[0] === $number[1] ? (string) $number[0] : $number[0].'-'.$number[1];
    }
}
