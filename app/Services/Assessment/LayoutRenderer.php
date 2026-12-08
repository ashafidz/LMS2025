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

        return self::replaceTokens($cleanHtml, $items);
    }

    /**
     * Render layout `table`: tabel responsif dengan teks sel ter-escape (e + <br>) dan celah inline.
     *
     * @param  array<string, mixed>  $bundle
     */
    public static function renderTable(array $bundle): string
    {
        $layout = is_array($bundle['layout'] ?? null) ? $bundle['layout'] : [];
        $items = array_values((array) ($bundle['items'] ?? []));
        $rows = array_values(array_filter((array) ($layout['rows'] ?? []), 'is_array'));
        if ($rows === []) {
            return '';
        }

        $hasHeader = ! empty($layout['has_header']);
        $html = '<div class="table-responsive"><table class="table table-bordered rs-at__table">';

        if ($hasHeader) {
            $headerRow = array_shift($rows);
            $html .= '<thead><tr>';
            foreach ($headerRow as $cell) {
                $html .= '<th>'.self::renderPlainWithGaps((string) ($cell ?? ''), $items).'</th>';
            }
            $html .= '</tr></thead>';
        }

        if ($rows !== []) {
            $html .= '<tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                foreach ($row as $cell) {
                    $html .= '<td>'.self::renderPlainWithGaps((string) ($cell ?? ''), $items).'</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody>';
        }

        return $html.'</table></div>';
    }

    /**
     * Render layout `flowchart`: kotak langkah vertikal dihubungkan panah bawah dengan teks ter-escape + celah inline.
     *
     * @param  array<string, mixed>  $bundle
     */
    public static function renderFlowchart(array $bundle): string
    {
        $layout = is_array($bundle['layout'] ?? null) ? $bundle['layout'] : [];
        $items = array_values((array) ($bundle['items'] ?? []));
        $steps = array_values(array_filter((array) ($layout['steps'] ?? []), 'is_array'));
        if ($steps === []) {
            return '';
        }

        $arrow = '<div class="rs-at__flow-arrow" aria-hidden="true">'
            .'<svg width="20" height="24" viewBox="0 0 20 24" fill="none" xmlns="http://www.w3.org/2000/svg">'
            .'<path d="M10 2V19M10 19L4 13M10 19L16 13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
            .'</svg></div>';

        $parts = [];
        foreach ($steps as $step) {
            $heading = trim((string) ($step['heading'] ?? ''));
            $body = (string) ($step['body'] ?? '');

            $box = '<div class="rs-at__flow-step">';
            if ($heading !== '') {
                $box .= '<div class="rs-at__flow-heading">'.e($heading).'</div>';
            }
            $box .= '<div class="rs-at__flow-body">'.self::renderPlainWithGaps($body, $items).'</div>';
            $box .= '</div>';

            $parts[] = $box;
        }

        return '<div class="rs-at__flow">'.implode($arrow, $parts).'</div>';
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

    /**
     * Escape teks polos, ubah baris baru menjadi <br>, lalu ganti token {{i}} dengan partial `_inline_gap`.
     *
     * @param  list<array<string, mixed>>  $items
     */
    private static function renderPlainWithGaps(string $text, array $items): string
    {
        $escaped = str_replace(["\r\n", "\r", "\n"], '<br>', e($text));

        return self::replaceTokens($escaped, $items);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private static function replaceTokens(string $safeHtml, array $items): string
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
