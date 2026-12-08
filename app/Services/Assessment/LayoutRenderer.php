<?php

namespace App\Services\Assessment;

use App\Services\Assessment\Layout\LayoutBuilders;

/**
 * Merender blok tata letak visual bundle (K-19) lewat registri LayoutBuilders serta helper celah inline bersama.
 */
class LayoutRenderer
{
    public static function boxClass(?string $type): ?string
    {
        return LayoutBuilders::for($type)?->boxClass();
    }

    /**
     * Render badan konten layout sesuai tipe yang terdaftar di LayoutBuilders.
     *
     * @param  array<string, mixed>  $bundle
     */
    public static function render(array $bundle): string
    {
        $layout = is_array($bundle['layout'] ?? null) ? $bundle['layout'] : null;
        $type = is_string($layout['type'] ?? null) ? $layout['type'] : null;

        return LayoutBuilders::for($type)?->render($bundle) ?? '';
    }

    /**
     * Render layout `table` secara langsung (dipertahankan untuk pemanggil langsung dan tes).
     *
     * @param  array<string, mixed>  $bundle
     */
    public static function renderTable(array $bundle): string
    {
        return LayoutBuilders::for('table')?->render($bundle) ?? '';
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

    public static function scalarString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Escape teks polos, ubah baris baru menjadi <br>, lalu ganti token {{i}} dengan partial `_inline_gap`.
     *
     * @param  list<array<string, mixed>>  $items
     */
    public static function renderPlainWithGaps(string $text, array $items): string
    {
        $escaped = str_replace(["\r\n", "\r", "\n"], '<br>', e($text));

        return self::replaceTokens($escaped, $items);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public static function replaceTokens(string $safeHtml, array $items): string
    {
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
        }, $safeHtml);
    }
}
