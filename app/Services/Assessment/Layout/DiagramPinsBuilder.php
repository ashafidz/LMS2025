<?php

namespace App\Services\Assessment\Layout;

use App\Http\Requests\StoreAssessmentBundleRequest;
use App\Services\Assessment\LayoutRenderer;
use Illuminate\Validation\Validator;

class DiagramPinsBuilder extends LayoutBuilder
{
    public function type(): string
    {
        return 'diagram_pins';
    }

    public function boxClass(): ?string
    {
        return null;
    }

    public function render(array $bundle): string
    {
        $layout = is_array($bundle['layout'] ?? null) ? $bundle['layout'] : [];
        $pins = array_values(array_filter((array) ($layout['pins'] ?? []), 'is_array'));
        $items = array_values((array) ($bundle['items'] ?? []));
        $imageUrl = is_string($bundle['image_url'] ?? null) && $bundle['image_url'] !== ''
            ? $bundle['image_url']
            : null;
        $title = $this->scalarString($bundle['title'] ?? '');

        $imgAttrs = 'src="'.e($imageUrl ?? '').'" alt="'.e('Gambar soal '.$title).'" class="img-fluid rs-at__diagram-img" data-diagram-img';
        if ($imageUrl === null) {
            $imgAttrs .= ' hidden';
        }

        $html = '<div class="rs-at__diagram-wrap mb-3"><div class="rs-at__diagram"><img '.$imgAttrs.'>';

        foreach ($items as $i => $item) {
            if (! isset($pins[$i])) {
                continue;
            }
            $x = $this->clampCoord($pins[$i]['x'] ?? 0);
            $y = $this->clampCoord($pins[$i]['y'] ?? 0);
            $num = LayoutRenderer::numberLabel($item['number'] ?? null);
            $itemId = e($this->scalarString($item['id'] ?? ''));

            $html .= '<button type="button" class="rs-at__pin" data-pin-for="'.$itemId.'"'
                .' style="left: '.$x.'%; top: '.$y.'%"'
                .' aria-label="'.e('Ke soal nomor '.$num).'">'
                .e($num)
                .'</button>';
        }

        return $html.'</div></div>';
    }

    public function rules(): array
    {
        return $this->baseRules() + [
            'layout.pins' => ['required', 'array', 'min:1', 'max:'.StoreAssessmentBundleRequest::MAX_ITEMS],
            'layout.pins.*' => ['required', 'array'],
            'layout.pins.*.x' => ['required', 'numeric', 'between:0,100'],
            'layout.pins.*.y' => ['required', 'numeric', 'between:0,100'],
        ];
    }

    public function validate(Validator $validator, array $rawLayout, int $itemCount, int $maxItems): void
    {
        $pins = array_values(array_filter((array) ($rawLayout['pins'] ?? []), 'is_array'));

        if (count($pins) < 1) {
            $validator->errors()->add('layout.pins', 'Tambahkan minimal satu pin di atas gambar.');

            return;
        }
        if (count($pins) > $maxItems) {
            $validator->errors()->add('layout.pins', 'Jumlah pin maksimal '.$maxItems.'.');

            return;
        }
        if (count($pins) !== $itemCount) {
            $validator->errors()->add('layout.pins', 'Jumlah pin di gambar harus sama dengan jumlah butir soal.');
        }
    }

    public function normalize(array $rawLayout): array
    {
        $pins = [];
        foreach (array_values((array) ($rawLayout['pins'] ?? [])) as $pin) {
            if (! is_array($pin)) {
                continue;
            }
            $pins[] = [
                'x' => round((float) ($pin['x'] ?? 0), 2),
                'y' => round((float) ($pin['y'] ?? 0), 2),
            ];
        }

        return [
            'type' => $this->type(),
            'pins' => $pins,
        ];
    }

    public function defaultPrompt(array $normalizedLayout, int $index): ?string
    {
        return null;
    }

    public function sample(string $catalogKey): array
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 420 220" width="420" height="220">'
            .'<rect x="0" y="0" width="420" height="220" fill="#f8fafc"/>'
            .'<rect x="16" y="16" width="388" height="188" rx="6" fill="#ffffff" stroke="#94a3b8" stroke-width="2"/>'
            .'<rect x="36" y="34" width="140" height="72" rx="4" fill="#e0f2fe" stroke="#0284c7" stroke-width="1.5"/>'
            .'<text x="106" y="74" font-family="sans-serif" font-size="13" fill="#0f172a" text-anchor="middle">Main Hall</text>'
            .'<rect x="236" y="34" width="148" height="72" rx="4" fill="#fef3c7" stroke="#d97706" stroke-width="1.5"/>'
            .'<text x="310" y="74" font-family="sans-serif" font-size="13" fill="#0f172a" text-anchor="middle">North Wing</text>'
            .'<rect x="36" y="128" width="140" height="58" rx="4" fill="#dcfce7" stroke="#16a34a" stroke-width="1.5"/>'
            .'<text x="106" y="161" font-family="sans-serif" font-size="13" fill="#0f172a" text-anchor="middle">Courtyard</text>'
            .'<rect x="236" y="128" width="148" height="58" rx="4" fill="#f1f5f9" stroke="#64748b" stroke-width="1.5"/>'
            .'<text x="310" y="161" font-family="sans-serif" font-size="13" fill="#0f172a" text-anchor="middle">East Room</text>'
            .'<text x="206" y="122" font-family="sans-serif" font-size="11" fill="#475569" text-anchor="middle">Entrance</text>'
            .'</svg>';

        return [
            'layout' => [
                'type' => $this->type(),
                'pins' => [
                    ['x' => 25.0, 'y' => 32.0],
                    ['x' => 74.0, 'y' => 71.0],
                ],
            ],
            'item_count' => 2,
            'image_url' => 'data:image/svg+xml;charset=UTF-8,'.rawurlencode($svg),
            'prompts' => ['North-west area', 'South-east room'],
        ];
    }

    private function clampCoord(mixed $value): float
    {
        $n = is_numeric($value) ? (float) $value : 0.0;

        return round(max(0.0, min(100.0, $n)), 2);
    }
}
