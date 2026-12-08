<?php

namespace App\Services\Assessment\Layout;

use App\Services\Assessment\LayoutRenderer;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class FlowchartBuilder extends LayoutBuilder
{
    public const MAX_STEPS = 15;

    public const MAX_HEADING_CHARS = 150;

    public const MAX_BODY_CHARS = 1000;

    public function type(): string
    {
        return 'flowchart';
    }

    public function boxClass(): string
    {
        return 'rs-at__box--flowchart';
    }

    public function render(array $bundle): string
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
            $heading = trim($this->scalarString($step['heading'] ?? null));
            $body = $this->scalarString($step['body'] ?? null);

            $box = '<div class="rs-at__flow-step">';
            if ($heading !== '') {
                $box .= '<div class="rs-at__flow-heading">'.e($heading).'</div>';
            }
            $box .= '<div class="rs-at__flow-body">'.LayoutRenderer::renderPlainWithGaps($body, $items).'</div>';
            $box .= '</div>';

            $parts[] = $box;
        }

        return '<div class="rs-at__flow">'.implode($arrow, $parts).'</div>';
    }

    public function rules(): array
    {
        return $this->baseRules() + [
            'layout.steps' => ['required', 'array', 'min:1', 'max:'.self::MAX_STEPS],
            'layout.steps.*' => ['required', 'array'],
            'layout.steps.*.heading' => ['nullable', 'string', 'max:'.self::MAX_HEADING_CHARS],
            'layout.steps.*.body' => ['required', 'string', 'max:'.self::MAX_BODY_CHARS],
        ];
    }

    public function validate(Validator $validator, array $rawLayout, int $itemCount, int $maxItems): void
    {
        $steps = $this->normalizeSteps($rawLayout);
        $tokens = [];
        foreach ($steps as $step) {
            preg_match_all('/\{\{(\d+)\}\}/', $step['body'], $matches);
            array_push($tokens, ...$matches[1]);
        }

        $this->validateTokensBijection(
            $validator,
            $tokens,
            $itemCount,
            $maxItems,
            'layout.steps',
            'Sisipkan minimal satu kotak kosong (celah) di dalam langkah diagram alur.',
        );
    }

    public function normalize(array $rawLayout): array
    {
        return [
            'type' => $this->type(),
            'title' => $this->normalizedTitle($rawLayout),
            'steps' => $this->normalizeSteps($rawLayout),
        ];
    }

    public function defaultPrompt(array $normalizedLayout, int $index): ?string
    {
        $steps = (array) ($normalizedLayout['steps'] ?? []);
        $token = '{{'.$index.'}}';

        foreach ($steps as $sIdx => $step) {
            if (! is_array($step)) {
                continue;
            }
            $body = $this->scalarString($step['body'] ?? null);
            if (! str_contains($body, $token)) {
                continue;
            }
            $heading = $this->scalarString($step['heading'] ?? null);
            $normalized = trim((string) preg_replace('/\s+/', ' ', $body));
            $withBlank = trim((string) preg_replace('/\{\{\d+\}\}/', '___', $normalized));
            $prefix = $heading !== '' ? $heading.': ' : '';

            if ($withBlank === '' || $withBlank === '___') {
                return $heading !== '' ? Str::limit($heading.': ___', 255, '') : 'Langkah '.($sIdx + 1);
            }

            return Str::limit($prefix.$withBlank, 255, '');
        }

        return 'Langkah '.($index + 1).': ___';
    }

    public function sample(string $catalogKey): array
    {
        return [
            'layout' => [
                'type' => $this->type(),
                'title' => 'Paper Recycling Process',
                'steps' => [
                    ['heading' => 'Stage 1: Collection', 'body' => 'Used paper is gathered from local {{0}} every week.'],
                    ['heading' => 'Stage 2: Sorting', 'body' => 'Workers separate paper by grade and remove {{1}}.'],
                    ['heading' => 'Stage 3: Pulping', 'body' => 'Clean sheets are mixed with warm water to form {{2}}.'],
                ],
            ],
            'item_count' => 3,
        ];
    }

    /**
     * @param  array<string, mixed>  $rawLayout
     * @return list<array{heading: ?string, body: string}>
     */
    private function normalizeSteps(array $rawLayout): array
    {
        $steps = [];
        foreach (array_values((array) ($rawLayout['steps'] ?? [])) as $step) {
            if (! is_array($step)) {
                continue;
            }
            $heading = trim($this->scalarString($step['heading'] ?? null));
            $steps[] = [
                'heading' => $heading === '' ? null : $heading,
                'body' => $this->scalarString($step['body'] ?? null),
            ];
        }

        return $steps;
    }
}
