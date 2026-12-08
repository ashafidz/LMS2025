<?php

namespace App\Services\Assessment\Layout;

use App\Services\Assessment\LayoutRenderer;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class TableBuilder extends LayoutBuilder
{
    public const MAX_ROWS = 15;

    public const MAX_COLS = 8;

    public const MAX_CELL_CHARS = 1000;

    public function type(): string
    {
        return 'table';
    }

    public function boxClass(): string
    {
        return 'rs-at__box--table';
    }

    public function render(array $bundle): string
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
                $html .= '<th>'.LayoutRenderer::renderPlainWithGaps($this->scalarString($cell), $items).'</th>';
            }
            $html .= '</tr></thead>';
        }

        if ($rows !== []) {
            $html .= '<tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                foreach ($row as $cell) {
                    $html .= '<td>'.LayoutRenderer::renderPlainWithGaps($this->scalarString($cell), $items).'</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody>';
        }

        return $html.'</table></div>';
    }

    public function rules(): array
    {
        return $this->baseRules() + [
            'layout.has_header' => ['nullable', 'boolean'],
            'layout.rows' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
            'layout.rows.*' => ['required', 'array', 'min:1', 'max:'.self::MAX_COLS],
            'layout.rows.*.*' => ['nullable', 'string', 'max:'.self::MAX_CELL_CHARS],
        ];
    }

    public function validate(Validator $validator, array $rawLayout, int $itemCount, int $maxItems): void
    {
        $rows = $this->normalizeRows($rawLayout);
        if ($rows === []) {
            $validator->errors()->add('layout.rows', 'Tabel harus memiliki minimal 1 baris.');

            return;
        }

        $expectedCols = count($rows[0]);
        foreach ($rows as $row) {
            if (count($row) !== $expectedCols) {
                $validator->errors()->add('layout.rows', 'Semua baris tabel harus memiliki jumlah kolom yang sama.');

                return;
            }
        }

        $tokens = [];
        foreach ($rows as $row) {
            foreach ($row as $cell) {
                preg_match_all('/\{\{(\d+)\}\}/', $cell, $matches);
                array_push($tokens, ...$matches[1]);
            }
        }

        $this->validateTokensBijection(
            $validator,
            $tokens,
            $itemCount,
            $maxItems,
            'layout.rows',
            'Sisipkan minimal satu kotak kosong (celah) di dalam sel tabel.',
        );
    }

    public function normalize(array $rawLayout): array
    {
        return [
            'type' => $this->type(),
            'title' => $this->normalizedTitle($rawLayout),
            'has_header' => filter_var($rawLayout['has_header'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'rows' => $this->normalizeRows($rawLayout),
        ];
    }

    public function defaultPrompt(array $normalizedLayout, int $index): ?string
    {
        $rows = (array) ($normalizedLayout['rows'] ?? []);
        $token = '{{'.$index.'}}';

        foreach ($rows as $rIdx => $row) {
            if (! is_array($row)) {
                continue;
            }
            foreach ($row as $cIdx => $cell) {
                $text = $this->scalarString($cell);
                if (! str_contains($text, $token)) {
                    continue;
                }
                $normalized = trim((string) preg_replace('/\s+/', ' ', $text));
                $withBlank = trim((string) preg_replace('/\{\{\d+\}\}/', '___', $normalized));

                if ($withBlank === '' || $withBlank === '___') {
                    return 'Baris '.($rIdx + 1).', Kolom '.($cIdx + 1);
                }

                return Str::limit($withBlank, 255, '');
            }
        }

        return 'Celah '.($index + 1).': ___';
    }

    public function sample(string $catalogKey): array
    {
        return [
            'layout' => [
                'type' => $this->type(),
                'title' => 'Community Facilities',
                'has_header' => true,
                'rows' => [
                    ['Facility', 'Opening hours', 'Main feature'],
                    ['Library', '9am - {{0}}', 'Quiet study rooms'],
                    ['Sports hall', '7am - 10pm', 'New {{1}} and {{2}}'],
                ],
            ],
            'item_count' => 3,
        ];
    }

    /**
     * @param  array<string, mixed>  $rawLayout
     * @return list<list<string>>
     */
    private function normalizeRows(array $rawLayout): array
    {
        $rows = [];
        foreach (array_values((array) ($rawLayout['rows'] ?? [])) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $rows[] = array_map(
                fn ($cell) => $this->scalarString($cell),
                array_values($row),
            );
        }

        return $rows;
    }
}
