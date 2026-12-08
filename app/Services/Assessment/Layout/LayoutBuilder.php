<?php

namespace App\Services\Assessment\Layout;

use App\Services\Assessment\LayoutRenderer;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Kontrak builder visual layout bundle di sisi server (K-19): validasi, normalisasi, render, prompt otomatis, dan contoh.
 */
abstract class LayoutBuilder
{
    abstract public function type(): string;

    abstract public function boxClass(): ?string;

    /**
     * Render badan konten layout untuk tampilan siswa dan pratinjau instructor.
     *
     * @param  array<string, mixed>  $bundle
     */
    abstract public function render(array $bundle): string;

    /**
     * @return array<string, mixed>
     */
    abstract public function rules(): array;

    /**
     * @param  array<string, mixed>  $rawLayout
     */
    abstract public function validate(Validator $validator, array $rawLayout, int $itemCount, int $maxItems): void;

    /**
     * @param  array<string, mixed>  $rawLayout
     * @return array<string, mixed>
     */
    abstract public function normalize(array $rawLayout): array;

    /**
     * Prompt otomatis bila instructor mengosongkan items.*.prompt, atau null bila tidak menghasilkan prompt otomatis.
     *
     * @param  array<string, mixed>  $normalizedLayout
     */
    abstract public function defaultPrompt(array $normalizedLayout, int $index): ?string;

    /**
     * Contoh statis untuk pemilih tipe soal.
     *
     * @return array{layout: array<string, mixed>, item_count: int}
     */
    abstract public function sample(string $catalogKey): array;

    /**
     * @return array<string, mixed>
     */
    protected function baseRules(): array
    {
        return [
            'layout' => ['required', 'array'],
            'layout.type' => ['required', 'string', Rule::in([$this->type()])],
            'layout.title' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @param  array<string, mixed>  $rawLayout
     */
    protected function normalizedTitle(array $rawLayout): ?string
    {
        $title = trim($this->scalarString($rawLayout['title'] ?? null));

        return $title === '' ? null : $title;
    }

    protected function scalarString(mixed $value): string
    {
        return LayoutRenderer::scalarString($value);
    }

    public static function hasDataImage(string $html): bool
    {
        return (bool) preg_match('/src\s*=\s*["\']?\s*data:/i', $html);
    }

    /**
     * @param  list<string>  $tokens
     */
    protected function validateTokensBijection(
        Validator $validator,
        array $tokens,
        int $itemCount,
        int $maxItems,
        string $field,
        string $emptyMessage,
    ): void {
        if (count($tokens) < 1) {
            $validator->errors()->add($field, $emptyMessage);

            return;
        }
        if (count($tokens) > $maxItems) {
            $validator->errors()->add($field, 'Satu bundle berisi paling banyak '.$maxItems.' kotak kosong.');

            return;
        }

        $expected = $itemCount > 0 ? array_map('strval', range(0, $itemCount - 1)) : [];
        if ($tokens !== $expected) {
            $validator->errors()->add($field, 'Urutan kotak kosong tidak cocok dengan daftar kunci jawaban (harus berurutan tanpa duplikat).');
        }
    }
}
