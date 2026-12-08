<?php

namespace App\Http\Requests;

use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\QuestionTopic;
use App\Services\Assessment\AnswerNormalizer;
use App\Services\Assessment\AudioUploads;
use App\Services\Assessment\Catalog;
use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Simpan atau ubah bundle Bank Soal Assessment. Aturan butir mengikuti mechanism tipe di katalog.
 * Dipakai untuk store (topik dari route, tipe dari input) dan update (tipe dari bundle, tidak bisa diganti).
 */
class StoreAssessmentBundleRequest extends FormRequest
{
    public const MAX_PASSAGE_BYTES = 1048576;

    public const MAX_LAYOUT_BODY_BYTES = 204800;

    public const MAX_TABLE_ROWS = 15;

    public const MAX_TABLE_COLS = 8;

    public const MAX_CELL_CHARS = 1000;

    public const MAX_FLOW_STEPS = 15;

    public const MAX_FLOW_HEADING_CHARS = 150;

    public const MAX_FLOW_BODY_CHARS = 1000;

    public const MAX_ITEMS = 50;

    private ?array $catalogRow = null;

    private ?string $cleanLayoutBodyCache = null;

    public function authorize(): bool
    {
        $topic = $this->topic();

        abort_if($topic === null, 404);
        abort_unless($topic->instructor_id === $this->user()->id, 403);
        abort_unless($topic->isAssessmentBank(), 404);

        return true;
    }

    public function rules(): array
    {
        $row = $this->row();

        $rules = $this->bundle() ? [] : [
            'exam' => ['required', Rule::in(Catalog::editorExams())],
            'section' => ['required', 'string'],
            'catalog_key' => ['required', Rule::in(array_keys($this->allowedTypes()))],
        ];

        if ($row === null) {
            return $rules;
        }

        $mechanism = $row['mechanism'];
        $preset = $row['default_settings']['preset'] ?? null;
        $builder = $this->builder($row);

        $rules += [
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'passage' => [$row['stimulus'] === AssessmentBundle::STIMULUS_PASSAGE ? 'required' : 'nullable', 'string'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,gif', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'audio_token' => ['nullable', 'string', 'max:64'],
            'audio_duration_sec' => ['nullable', 'integer', 'min:0', 'max:36000'],
            'remove_audio' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*' => ['array'],
            'items.*.prompt' => [$builder !== null ? 'nullable' : 'required', 'string', 'max:2000'],
            'items.*.explanation' => ['nullable', 'string', 'max:2000'],
        ];

        if ($builder === 'inline_gaps') {
            $rules += [
                'layout' => ['required', 'array'],
                'layout.type' => ['required', 'string', Rule::in(['inline_gaps'])],
                'layout.title' => ['nullable', 'string', 'max:255'],
                'layout.body' => ['required', 'string', 'max:'.self::MAX_LAYOUT_BODY_BYTES],
            ];
        } elseif ($builder === 'table') {
            $rules += [
                'layout' => ['required', 'array'],
                'layout.type' => ['required', 'string', Rule::in(['table'])],
                'layout.title' => ['nullable', 'string', 'max:255'],
                'layout.has_header' => ['nullable', 'boolean'],
                'layout.rows' => ['required', 'array', 'min:1', 'max:'.self::MAX_TABLE_ROWS],
                'layout.rows.*' => ['required', 'array', 'min:1', 'max:'.self::MAX_TABLE_COLS],
                'layout.rows.*.*' => ['nullable', 'string', 'max:'.self::MAX_CELL_CHARS],
            ];
        } elseif ($builder === 'flowchart') {
            $rules += [
                'layout' => ['required', 'array'],
                'layout.type' => ['required', 'string', Rule::in(['flowchart'])],
                'layout.title' => ['nullable', 'string', 'max:255'],
                'layout.steps' => ['required', 'array', 'min:1', 'max:'.self::MAX_FLOW_STEPS],
                'layout.steps.*' => ['required', 'array'],
                'layout.steps.*.heading' => ['nullable', 'string', 'max:'.self::MAX_FLOW_HEADING_CHARS],
                'layout.steps.*.body' => ['required', 'string', 'max:'.self::MAX_FLOW_BODY_CHARS],
            ];
        }

        if ($mechanism === AssessmentItem::MECHANISM_FILL) {
            $rules += [
                'settings.max_words' => ['nullable', 'integer', 'min:1', 'max:20'],
                'settings.answer_format' => ['nullable', 'string', 'max:100'],
                'items.*.keys' => ['required', 'string', 'max:2000'],
            ];
        }

        if ($mechanism === AssessmentItem::MECHANISM_CHOICE && $preset === null) {
            $rules += [
                'items.*.options' => ['required', 'array', 'min:2', 'max:5'],
                'items.*.options.*' => ['required', 'string', 'max:500'],
                'items.*.correct' => ['required', 'string', 'size:1'],
            ];
        }

        if ($mechanism === AssessmentItem::MECHANISM_CHOICE && $preset !== null) {
            $rules += [
                'items.*.correct' => ['required', 'string', 'size:1'],
            ];
        }

        if ($mechanism === AssessmentItem::MECHANISM_MULTI_PICK) {
            $rules += [
                'items.*.options' => ['required', 'array', 'min:3', 'max:10'],
                'items.*.options.*' => ['required', 'string', 'max:500'],
                'items.*.choose' => ['required', 'integer', 'min:2', 'max:9'],
                'items.*.correct' => ['required', 'array'],
                'items.*.correct.*' => ['string', 'size:1'],
            ];
        }

        if ($mechanism === AssessmentItem::MECHANISM_MATCH) {
            $rules += [
                'settings.options_reusable' => ['nullable', 'boolean'],
                'pool' => ['required', 'array', 'min:2', 'max:26'],
                'pool.*' => ['required', 'string', 'max:500'],
                'items.*.correct' => ['required', 'string', 'size:1'],
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'catalog_key.required' => 'Pilih tipe soal terlebih dahulu.',
            'catalog_key.in' => 'Tipe soal tidak tersedia untuk ujian dan section ini.',
            'exam.in' => 'Ujian tidak dikenal.',
            'title.required' => 'Judul bundle wajib diisi.',
            'passage.required' => 'Teks bacaan wajib diisi.',
            'image.image' => 'Gambar harus berupa file gambar (JPG, PNG, atau GIF).',
            'image.mimes' => 'Format gambar harus JPG, PNG, atau GIF.',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
            'image.uploaded' => 'Gambar gagal diunggah. Ukuran gambar maksimal 2 MB.',
            'audio_duration_sec.integer' => 'Durasi audio tidak valid.',
            'items.required' => 'Tambahkan minimal satu butir soal.',
            'items.min' => 'Tambahkan minimal satu butir soal.',
            'items.max' => 'Satu bundle berisi paling banyak '.self::MAX_ITEMS.' butir.',
            'items.*.prompt.required' => 'Teks soal butir :position wajib diisi.',
            'items.*.keys.required' => 'Kunci jawaban butir :position wajib diisi.',
            'items.*.options.required' => 'Pilihan jawaban butir :position wajib diisi.',
            'items.*.options.min' => 'Butir :position perlu minimal :min pilihan.',
            'items.*.options.max' => 'Butir :position paling banyak :max pilihan.',
            'items.*.options.*.required' => 'Setiap pilihan jawaban harus diisi.',
            'items.*.correct.required' => 'Pilih jawaban benar untuk butir :position.',
            'items.*.choose.required' => 'Isi jumlah jawaban yang harus dipilih pada butir :position.',
            'items.*.choose.min' => 'Jumlah jawaban yang dipilih pada butir :position minimal :min.',
            'pool.required' => 'Isi daftar pilihan bersama (A, B, ...).',
            'pool.min' => 'Daftar pilihan bersama perlu minimal :min pilihan.',
            'pool.max' => 'Daftar pilihan bersama paling banyak :max pilihan.',
            'pool.*.required' => 'Setiap pilihan di daftar bersama harus diisi.',
            'settings.max_words.integer' => 'Batas kata harus berupa angka.',
            'settings.max_words.min' => 'Batas kata minimal :min.',
            'settings.max_words.max' => 'Batas kata maksimal :max.',
            'layout.required' => 'Isi kotak/catatan wajib diisi.',
            'layout.type.in' => 'Tipe tata letak tidak sesuai.',
            'layout.title.max' => 'Judul kotak/catatan maksimal :max karakter.',
            'layout.body.required' => 'Teks isi celah wajib diisi.',
            'layout.body.max' => 'Teks isi celah terlalu besar (maksimal 200 KB).',
            'layout.rows.required' => 'Tabel harus memiliki minimal 1 baris.',
            'layout.rows.min' => 'Tabel harus memiliki minimal :min baris.',
            'layout.rows.max' => 'Tabel maksimal memiliki :max baris.',
            'layout.rows.*.required' => 'Setiap baris tabel harus memiliki minimal 1 kolom.',
            'layout.rows.*.min' => 'Setiap baris tabel harus memiliki minimal :min kolom.',
            'layout.rows.*.max' => 'Tabel maksimal memiliki :max kolom.',
            'layout.rows.*.*.max' => 'Isi setiap sel tabel maksimal :max karakter.',
            'layout.steps.required' => 'Diagram alur harus memiliki minimal 1 langkah.',
            'layout.steps.min' => 'Diagram alur harus memiliki minimal :min langkah.',
            'layout.steps.max' => 'Diagram alur maksimal memiliki :max langkah.',
            'layout.steps.*.heading.max' => 'Label tahap maksimal :max karakter.',
            'layout.steps.*.body.required' => 'Isi setiap langkah diagram alur wajib diisi.',
            'layout.steps.*.body.max' => 'Isi setiap langkah diagram alur maksimal :max karakter.',
        ];
    }

    public function attributes(): array
    {
        return ['title' => 'judul', 'instructions' => 'instruksi', 'passage' => 'teks bacaan'];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $row = $this->row();
            if ($row === null || $validator->errors()->isNotEmpty()) {
                return;
            }

            $passage = (string) $this->input('passage', '');
            if (strlen($passage) > self::MAX_PASSAGE_BYTES) {
                $validator->errors()->add('passage', 'Teks bacaan terlalu besar (maksimal 1 MB).');
            }
            if ($this->filled('audio_token') && self::usesAudio($row) && $this->audioPath() === null) {
                $validator->errors()->add('audio_token', 'Audio tidak ditemukan atau sudah kedaluwarsa. Unggah ulang audionya.');
            }
            if ($this->hasDataImage($passage)) {
                $validator->errors()->add('passage', 'Gambar harus diunggah lewat tombol gambar di editor, bukan ditempel langsung.');
            }
            if ($row['stimulus'] === AssessmentBundle::STIMULUS_PASSAGE && trim(strip_tags(HtmlSanitizer::clean($passage), '<img><table>')) === '') {
                $validator->errors()->add('passage', 'Teks bacaan wajib diisi.');
            }

            $items = array_values((array) $this->input('items', []));
            $builder = $this->builder($row);
            if ($builder === 'inline_gaps') {
                $rawBody = (string) $this->input('layout.body', '');
                if (strlen($rawBody) > self::MAX_LAYOUT_BODY_BYTES) {
                    $validator->errors()->add('layout.body', 'Teks isi celah terlalu besar (maksimal 200 KB).');
                }
                if ($this->hasDataImage($rawBody)) {
                    $validator->errors()->add('layout.body', 'Gambar base64 tidak diperbolehkan pada kotak/catatan.');
                }
                $this->validateInlineGapTokens($validator, $this->cleanLayoutBody(), count($items));
            } elseif ($builder === 'table') {
                $this->validateTableLayout($validator, $this->normalizedTableRows(), count($items));
            } elseif ($builder === 'flowchart') {
                $this->validateFlowchartLayout($validator, $this->normalizedFlowchartSteps(), count($items));
            }

            $poolLetters = self::letters(count((array) $this->input('pool', [])));

            foreach ($items as $i => $item) {
                $n = $i + 1;

                switch ($row['mechanism']) {
                    case AssessmentItem::MECHANISM_FILL:
                        if (AnswerNormalizer::keysFromText($item['keys'] ?? '') === []) {
                            $validator->errors()->add("items.$i.keys", "Kunci jawaban butir $n wajib diisi.");
                        }
                        break;

                    case AssessmentItem::MECHANISM_CHOICE:
                        $preset = $row['default_settings']['preset'] ?? null;
                        $count = $preset ? count(Catalog::PRESET_OPTIONS[$preset]) : count((array) ($item['options'] ?? []));
                        if (! in_array($item['correct'] ?? null, self::letters($count), true)) {
                            $validator->errors()->add("items.$i.correct", "Jawaban benar butir $n harus salah satu pilihan.");
                        }
                        break;

                    case AssessmentItem::MECHANISM_MULTI_PICK:
                        $letters = self::letters(count((array) ($item['options'] ?? [])));
                        $correct = array_values(array_unique((array) ($item['correct'] ?? [])));
                        $choose = (int) ($item['choose'] ?? 0);
                        if (array_diff($correct, $letters) !== []) {
                            $validator->errors()->add("items.$i.correct", "Jawaban benar butir $n harus dari daftar pilihan.");
                        } elseif (count($correct) !== $choose) {
                            $validator->errors()->add("items.$i.correct", "Butir $n: centang tepat $choose jawaban benar.");
                        } elseif ($choose >= count($letters)) {
                            $validator->errors()->add("items.$i.choose", "Butir $n: jumlah yang dipilih harus lebih sedikit dari jumlah pilihan.");
                        }
                        break;

                    case AssessmentItem::MECHANISM_MATCH:
                        if (! in_array($item['correct'] ?? null, $poolLetters, true)) {
                            $validator->errors()->add("items.$i.correct", "Jawaban benar butir $n harus huruf yang ada di daftar pilihan bersama.");
                        }
                        break;
                }
            }
        }];
    }

    /**
     * Baris katalog tipe bundle: dari bundle (update) atau dari input catalog_key yang diizinkan (store).
     */
    public function row(): ?array
    {
        if ($this->catalogRow !== null) {
            return $this->catalogRow;
        }

        $bundle = $this->bundle();
        $row = $bundle
            ? Catalog::find($bundle->catalog_key)
            : ($this->allowedTypes()[(string) $this->input('catalog_key')] ?? null);

        if ($row === null || ! in_array($row['mechanism'], Catalog::EDITABLE_MECHANISMS, true)) {
            return null;
        }

        return $this->catalogRow = $row;
    }

    /**
     * Kolom bundle yang disimpan (tanpa topic_id, image_path, dan pool/settings yang tidak berlaku).
     */
    public function bundleAttributes(): array
    {
        $row = $this->row();
        $bundle = $this->bundle();
        $mechanism = $row['mechanism'];

        $settings = (array) ($bundle?->settings ?? $row['default_settings']);
        if (isset($row['default_settings']['preset'])) {
            $settings['preset'] = $row['default_settings']['preset'];
        }
        if ($mechanism === AssessmentItem::MECHANISM_FILL) {
            $maxWords = $this->input('settings.max_words');
            $format = trim((string) $this->input('settings.answer_format', ''));
            $settings['max_words'] = $maxWords === null || $maxWords === '' ? null : (int) $maxWords;
            $settings['answer_format'] = $format === '' ? null : $format;
        }
        if ($mechanism === AssessmentItem::MECHANISM_MATCH) {
            $settings['options_reusable'] = $this->boolean('settings.options_reusable');
        }

        $passage = $row['stimulus'] === AssessmentBundle::STIMULUS_PASSAGE
            ? HtmlSanitizer::clean($this->input('passage'))
            : null;

        $layout = null;
        $builder = $this->builder($row);
        if ($builder === 'inline_gaps') {
            $layoutTitle = trim((string) $this->input('layout.title', ''));
            $layout = [
                'type' => 'inline_gaps',
                'title' => $layoutTitle === '' ? null : $layoutTitle,
                'body' => $this->cleanLayoutBody(),
            ];
        } elseif ($builder === 'table') {
            $layoutTitle = trim((string) $this->input('layout.title', ''));
            $layout = [
                'type' => 'table',
                'title' => $layoutTitle === '' ? null : $layoutTitle,
                'has_header' => $this->boolean('layout.has_header'),
                'rows' => $this->normalizedTableRows(),
            ];
        } elseif ($builder === 'flowchart') {
            $layoutTitle = trim((string) $this->input('layout.title', ''));
            $layout = [
                'type' => 'flowchart',
                'title' => $layoutTitle === '' ? null : $layoutTitle,
                'steps' => $this->normalizedFlowchartSteps(),
            ];
        }

        $attributes = [
            'title' => trim($this->input('title')),
            'instructions' => $this->cleanOrNull($this->input('instructions')),
            'stimulus_type' => $row['stimulus'],
            'passage' => $passage,
            'pool' => $mechanism === AssessmentItem::MECHANISM_MATCH ? $this->letterRows((array) $this->input('pool')) : null,
            'layout' => $layout,
            'settings' => $settings,
        ];

        if (! $bundle) {
            $attributes += [
                'catalog_key' => $row['key'],
                'exam' => $this->input('exam'),
                'section' => $this->input('section'),
            ];
        }

        return $attributes;
    }

    /**
     * Butir yang disimpan, berurutan. Bentuk answer per mechanism mengikuti skema Run 2.
     *
     * @return list<array<string, mixed>>
     */
    public function itemRows(array $settings): array
    {
        $row = $this->row();
        $mechanism = $row['mechanism'];
        $preset = $row['default_settings']['preset'] ?? null;
        $builder = $this->builder($row);
        $cleanLayoutBody = $builder === 'inline_gaps' ? $this->cleanLayoutBody() : '';
        $tableRows = $builder === 'table' ? $this->normalizedTableRows() : [];
        $flowSteps = $builder === 'flowchart' ? $this->normalizedFlowchartSteps() : [];
        $rows = [];

        foreach (array_values((array) $this->input('items')) as $i => $item) {
            $options = null;
            $points = 1;

            switch ($mechanism) {
                case AssessmentItem::MECHANISM_FILL:
                    $answer = [
                        'keys' => AnswerNormalizer::keysFromText($item['keys'] ?? ''),
                        'max_words' => $settings['max_words'] ?? null,
                    ];
                    break;

                case AssessmentItem::MECHANISM_CHOICE:
                    $options = $this->letterRows($preset ? Catalog::PRESET_OPTIONS[$preset] : (array) $item['options']);
                    $answer = ['correct' => $item['correct']];
                    break;

                case AssessmentItem::MECHANISM_MULTI_PICK:
                    $options = $this->letterRows((array) $item['options']);
                    $correct = array_values(array_unique((array) $item['correct']));
                    sort($correct);
                    $answer = ['correct' => $correct, 'choose' => (int) $item['choose']];
                    $points = (int) $item['choose'];
                    break;

                default: // match
                    $answer = ['correct' => $item['correct']];
            }

            $prompt = trim((string) ($item['prompt'] ?? ''));
            if ($prompt === '' && $builder === 'inline_gaps') {
                $cleanPrompt = e($this->inlineGapPrompt($cleanLayoutBody, $i));
            } elseif ($prompt === '' && $builder === 'table') {
                $cleanPrompt = e($this->tableGapPrompt($tableRows, $i));
            } elseif ($prompt === '' && $builder === 'flowchart') {
                $cleanPrompt = e($this->flowchartGapPrompt($flowSteps, $i));
            } else {
                $cleanPrompt = HtmlSanitizer::clean($prompt);
            }

            $rows[] = [
                'position' => $i + 1,
                'mechanism' => $mechanism,
                'prompt' => $cleanPrompt,
                'options' => $options,
                'answer' => $answer,
                'points' => $points,
                'explanation' => $this->cleanOrNull($item['explanation'] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * Path audio dari token unggahan, hanya bila token milik user ini (lihat AudioUploads).
     */
    public function audioPath(): ?string
    {
        return AudioUploads::pathForToken($this->user()->id, $this->input('audio_token'));
    }

    public static function usesAudio(array $row): bool
    {
        return in_array($row['stimulus'], [AssessmentBundle::STIMULUS_AUDIO, AssessmentBundle::STIMULUS_AUDIO_IMAGE], true);
    }

    /**
     * Huruf A, B, C, ... sebanyak $count.
     *
     * @return list<string>
     */
    public static function letters(int $count): array
    {
        return array_map(fn (int $i) => chr(65 + $i), range(0, max(0, min($count, 26)) - 1));
    }

    private function letterRows(array $texts): array
    {
        $texts = array_values($texts);

        return array_map(
            fn (string $letter, int $i) => ['letter' => $letter, 'text' => HtmlSanitizer::clean((string) $texts[$i])],
            self::letters(count($texts)),
            array_keys($texts),
        );
    }

    private function cleanOrNull(?string $html): ?string
    {
        $clean = HtmlSanitizer::clean($html);

        return $clean === '' ? null : $clean;
    }

    private function hasDataImage(string $html): bool
    {
        return (bool) preg_match('/src\s*=\s*["\']?\s*data:/i', $html);
    }

    private function builder(?array $row): ?string
    {
        return $row === null ? null : Catalog::builderOf($row);
    }

    private function cleanLayoutBody(): string
    {
        if ($this->cleanLayoutBodyCache === null) {
            $this->cleanLayoutBodyCache = HtmlSanitizer::clean((string) $this->input('layout.body', ''));
        }

        return $this->cleanLayoutBodyCache;
    }

    private function validateInlineGapTokens(Validator $validator, string $cleanBody, int $itemCount): void
    {
        preg_match_all('/\{\{(\d+)\}\}/', $cleanBody, $matches);
        $this->validateTokensBijection(
            $validator,
            $matches[1],
            $itemCount,
            'layout.body',
            'Sisipkan minimal satu kotak kosong (celah) di dalam teks.',
        );
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function validateTableLayout(Validator $validator, array $rows, int $itemCount): void
    {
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
            'layout.rows',
            'Sisipkan minimal satu kotak kosong (celah) di dalam sel tabel.',
        );
    }

    /**
     * @param  list<array{heading: ?string, body: string}>  $steps
     */
    private function validateFlowchartLayout(Validator $validator, array $steps, int $itemCount): void
    {
        $tokens = [];
        foreach ($steps as $step) {
            preg_match_all('/\{\{(\d+)\}\}/', $step['body'], $matches);
            array_push($tokens, ...$matches[1]);
        }

        $this->validateTokensBijection(
            $validator,
            $tokens,
            $itemCount,
            'layout.steps',
            'Sisipkan minimal satu kotak kosong (celah) di dalam langkah diagram alur.',
        );
    }

    /**
     * @param  list<string>  $tokens
     */
    private function validateTokensBijection(Validator $validator, array $tokens, int $itemCount, string $field, string $emptyMessage): void
    {
        if (count($tokens) < 1) {
            $validator->errors()->add($field, $emptyMessage);

            return;
        }
        if (count($tokens) > self::MAX_ITEMS) {
            $validator->errors()->add($field, 'Satu bundle berisi paling banyak '.self::MAX_ITEMS.' kotak kosong.');

            return;
        }

        $expected = $itemCount > 0 ? array_map('strval', range(0, $itemCount - 1)) : [];
        if ($tokens !== $expected) {
            $validator->errors()->add($field, 'Urutan kotak kosong tidak cocok dengan daftar kunci jawaban (harus berurutan tanpa duplikat).');
        }
    }

    /**
     * @return list<list<string>>
     */
    private function normalizedTableRows(): array
    {
        $rows = [];
        foreach (array_values((array) $this->input('layout.rows', [])) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $rows[] = array_map(fn ($cell) => (string) ($cell ?? ''), array_values($row));
        }

        return $rows;
    }

    /**
     * @return list<array{heading: ?string, body: string}>
     */
    private function normalizedFlowchartSteps(): array
    {
        $steps = [];
        foreach (array_values((array) $this->input('layout.steps', [])) as $step) {
            if (! is_array($step)) {
                continue;
            }
            $heading = trim((string) ($step['heading'] ?? ''));
            $steps[] = [
                'heading' => $heading === '' ? null : $heading,
                'body' => (string) ($step['body'] ?? ''),
            ];
        }

        return $steps;
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function tableGapPrompt(array $rows, int $index): string
    {
        $token = '{{'.$index.'}}';
        foreach ($rows as $rIdx => $row) {
            foreach ($row as $cIdx => $cell) {
                if (! str_contains($cell, $token)) {
                    continue;
                }
                $normalized = trim((string) preg_replace('/\s+/', ' ', $cell));
                $withBlank = trim((string) preg_replace('/\{\{\d+\}\}/', '___', $normalized));

                if ($withBlank === '' || $withBlank === '___') {
                    return 'Baris '.($rIdx + 1).', Kolom '.($cIdx + 1);
                }

                return Str::limit($withBlank, 255, '');
            }
        }

        return 'Celah '.($index + 1).': ___';
    }

    /**
     * @param  list<array{heading: ?string, body: string}>  $steps
     */
    private function flowchartGapPrompt(array $steps, int $index): string
    {
        $token = '{{'.$index.'}}';
        foreach ($steps as $sIdx => $step) {
            if (! str_contains($step['body'], $token)) {
                continue;
            }
            $normalized = trim((string) preg_replace('/\s+/', ' ', $step['body']));
            $withBlank = trim((string) preg_replace('/\{\{\d+\}\}/', '___', $normalized));
            $prefix = $step['heading'] ? $step['heading'].': ' : '';

            if ($withBlank === '' || $withBlank === '___') {
                return $step['heading'] ? Str::limit($step['heading'].': ___', 255, '') : 'Langkah '.($sIdx + 1);
            }

            return Str::limit($prefix.$withBlank, 255, '');
        }

        return 'Langkah '.($index + 1).': ___';
    }

    /**
     * Buat cuplikan konteks otomatis <= 255 karakter dari teks sekitar token {{i}} untuk kolom prompt.
     */
    private function inlineGapPrompt(string $cleanBody, int $index): string
    {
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

    /**
     * @return array<string, array<string, mixed>>
     */
    private function allowedTypes(): array
    {
        $exam = (string) $this->input('exam');
        $section = (string) $this->input('section');

        if (! in_array($exam, Catalog::editorExams(), true) || ! in_array($section, Catalog::editorSections($exam), true)) {
            return [];
        }

        return Catalog::editableFor($exam, $section);
    }

    private function bundle(): ?AssessmentBundle
    {
        $bundle = $this->route('bundle');

        return $bundle instanceof AssessmentBundle ? $bundle : null;
    }

    private function topic(): ?QuestionTopic
    {
        $topic = $this->route('topic');

        return $topic instanceof QuestionTopic ? $topic : $this->bundle()?->topic;
    }
}
