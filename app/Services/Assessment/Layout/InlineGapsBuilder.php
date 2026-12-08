<?php

namespace App\Services\Assessment\Layout;

use App\Services\Assessment\LayoutRenderer;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class InlineGapsBuilder extends LayoutBuilder
{
    public const MAX_BODY_BYTES = 204800;

    public function type(): string
    {
        return 'inline_gaps';
    }

    public function boxClass(): string
    {
        return 'rs-at__box--notes';
    }

    public function render(array $bundle): string
    {
        $layout = is_array($bundle['layout'] ?? null) ? $bundle['layout'] : [];
        $items = array_values((array) ($bundle['items'] ?? []));
        $cleanHtml = HtmlSanitizer::clean($this->scalarString($layout['body'] ?? null));
        $inner = $cleanHtml === '' ? '' : LayoutRenderer::replaceTokens($cleanHtml, $items);

        return '<div class="rs-rich rs-at__box-body">'.$inner.'</div>';
    }

    public function rules(): array
    {
        return $this->baseRules() + [
            'layout.body' => ['required', 'string', 'max:'.self::MAX_BODY_BYTES],
        ];
    }

    public function validate(Validator $validator, array $rawLayout, int $itemCount, int $maxItems): void
    {
        $rawBody = $this->scalarString($rawLayout['body'] ?? null);
        if (strlen($rawBody) > self::MAX_BODY_BYTES) {
            $validator->errors()->add('layout.body', 'Teks isi celah terlalu besar (maksimal 200 KB).');
        }
        if (self::hasDataImage($rawBody)) {
            $validator->errors()->add('layout.body', 'Gambar base64 tidak diperbolehkan pada kotak/catatan.');
        }

        preg_match_all('/\{\{(\d+)\}\}/', HtmlSanitizer::clean($rawBody), $matches);
        $this->validateTokensBijection(
            $validator,
            $matches[1],
            $itemCount,
            $maxItems,
            'layout.body',
            'Sisipkan minimal satu kotak kosong (celah) di dalam teks.',
        );
    }

    public function normalize(array $rawLayout): array
    {
        $rawBody = $this->scalarString($rawLayout['body'] ?? null);

        return [
            'type' => $this->type(),
            'title' => $this->normalizedTitle($rawLayout),
            'body' => HtmlSanitizer::clean($rawBody),
        ];
    }

    /**
     * Buat cuplikan konteks otomatis <= 255 karakter dari teks sekitar token {{i}} untuk kolom prompt.
     */
    public function defaultPrompt(array $normalizedLayout, int $index): ?string
    {
        $cleanBody = (string) ($normalizedLayout['body'] ?? '');
        $text = preg_replace('/<\/(?:p|div|li|h[1-6]|tr)>|<br\s*\/?>/i', "\n", $cleanBody) ?? $cleanBody;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $token = '{{'.$index.'}}';

        foreach (preg_split('/\r?\n+/', $text) ?: [] as $line) {
            if (! str_contains($line, $token)) {
                continue;
            }
            $normalized = trim((string) preg_replace('/[ \t]+/', ' ', $line));
            $withBlank = trim((string) preg_replace('/\{\{\d+\}\}/', '___', str_replace($token, '___', $normalized)));

            if (mb_strlen($withBlank) <= 255) {
                return $withBlank;
            }

            $pos = mb_strpos($normalized, $token);
            $start = $pos === false ? 0 : max(0, $pos - 90);
            $slice = mb_substr($normalized, $start, 220);
            $snippet = trim((string) preg_replace('/\{\{\d+\}\}/', '___', $slice));

            return Str::limit($snippet, 255, '');
        }

        return 'Celah '.($index + 1).': ___';
    }

    public function sample(string $catalogKey): array
    {
        if (str_contains($catalogKey, 'form_completion')) {
            $layout = [
                'type' => $this->type(),
                'title' => 'Library Membership Form',
                'body' => '<p>Applicant name: {{0}}</p><p>Preferred branch: {{1}} (open daily)</p>',
            ];
        } elseif (str_contains($catalogKey, 'summary_completion')) {
            $layout = [
                'type' => $this->type(),
                'title' => 'Early Farming Changes',
                'body' => '<p>In the early 1900s, local farmers adopted {{0}} to save time, although transporting goods to the coast remained costly until the {{1}} opened.</p>',
            ];
        } else {
            $layout = [
                'type' => $this->type(),
                'title' => 'Community Centre Notes',
                'body' => '<ul><li>Opening time on weekdays: {{0}}</li><li>Leave large bags at the {{1}}</li></ul>',
            ];
        }

        return [
            'layout' => $layout,
            'item_count' => 2,
        ];
    }
}
