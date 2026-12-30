<?php

namespace App\Http\Requests;

use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\QuestionTopic;
use App\Services\Assessment\AnswerNormalizer;
use App\Services\Assessment\AudioUploads;
use App\Services\Assessment\Catalog;
use App\Services\Assessment\ImageUploads;
use App\Services\Assessment\Layout\LayoutBuilder;
use App\Services\Assessment\Layout\LayoutBuilders;
use App\Support\HtmlSanitizer;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Simpan atau ubah bundle Bank Soal Assessment. Aturan butir mengikuti mechanism tipe di katalog.
 * Dipakai untuk store (topik dari route, tipe dari input) dan update (tipe dari bundle, tidak bisa diganti).
 */
class StoreAssessmentBundleRequest extends FormRequest
{
    public const MAX_PASSAGE_BYTES = 1048576;

    public const MAX_ITEMS = 50;

    private ?array $catalogRow = null;

    /** @var array<string, mixed>|null */
    private ?array $normalizedLayoutCache = null;

    private bool $normalizedLayoutResolved = false;

    public function authorize(): bool
    {
        $topic = $this->topic();

        abort_if($topic === null, 404);
        abort_unless($topic->instructor_id === $this->user()->id, 403);
        abort_unless($topic->isAssessmentBank(), 404);

        return true;
    }

    protected function prepareForValidation(): void
    {
        $row = $this->row();
        if (
            $row !== null
            && $row['mechanism'] === AssessmentItem::MECHANISM_MATCH
            && $this->matchPoolMode() === 'letters'
            && ! $this->filled('pool_count')
            && is_array($this->input('pool'))
        ) {
            $this->merge(['pool_count' => count($this->input('pool'))]);
        }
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
        $layoutBuilder = $this->layoutBuilder($row);

        $promptMax = match (true) {
            $mechanism === AssessmentItem::MECHANISM_WRITING => 20000,
            $layoutBuilder?->type() === 'diagram_pins' => 255,
            default => 2000,
        };
        $maxItems = $mechanism === AssessmentItem::MECHANISM_WRITING ? 1 : self::MAX_ITEMS;

        $promptOptional = $layoutBuilder !== null
            || ! empty($row['default_settings']['prompt_optional'])
            || $mechanism === AssessmentItem::MECHANISM_LETTERS;

        $rules += [
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'passage' => [self::usesPassage($row) ? 'required' : 'nullable', 'string'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:2048'],
            'image_token' => ['nullable', 'string', 'max:64'],
            'remove_image' => ['nullable', 'boolean'],
            'audio_token' => ['nullable', 'string', 'max:64'],
            'audio_duration_sec' => ['nullable', 'integer', 'min:0', 'max:36000'],
            'remove_audio' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:'.$maxItems],
            'items.*' => ['array'],
            'items.*.prompt' => [$promptOptional ? 'nullable' : 'required', 'string', 'max:'.$promptMax],
            'items.*.explanation' => ['nullable', 'string', 'max:2000'],
            'settings.start_number' => ['nullable', 'integer', 'min:1', 'max:999'],
        ];

        if ($layoutBuilder !== null) {
            $rules += $layoutBuilder->rules();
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
            $poolMode = $this->matchPoolMode();
            $rules += [
                'settings.options_reusable' => ['nullable', 'boolean'],
                'settings.pool_mode' => ['nullable', Rule::in(['text', 'letters'])],
                'settings.pool_label' => ['nullable', 'string', 'max:100'],
                'items.*.correct' => ['required', 'string', 'size:1'],
            ];

            if ($poolMode === 'letters') {
                $rules += [
                    'pool_count' => ['required', 'integer', 'min:2', 'max:26'],
                ];
            } else {
                $rules += [
                    'pool' => ['required', 'array', 'min:2', 'max:26'],
                    'pool.*' => ['required', 'string', 'max:500'],
                ];
            }
        }

        if ($mechanism === AssessmentItem::MECHANISM_LETTERS) {
            $rules += [
                'items.*.word' => ['required', 'string', 'min:2', 'max:50'],
                'items.*.prefix_length' => ['required', 'integer', 'min:1', 'max:49'],
            ];
        }

        if ($mechanism === AssessmentItem::MECHANISM_ORDER) {
            $rules += [
                'items.*.sequence' => ['required', 'array', 'min:2', 'max:15'],
                'items.*.sequence.*' => ['required', 'string', 'max:200'],
                'items.*.distractors' => ['nullable', 'array', 'max:5'],
                'items.*.distractors.*' => ['nullable', 'string', 'max:200'],
            ];
        }

        if ($mechanism === AssessmentItem::MECHANISM_WRITING) {
            $taskKind = $row['default_settings']['task_kind'] ?? null;
            $rules += [
                'settings.min_words' => ['nullable', 'integer', 'min:1', 'max:5000'],
                'settings.key_points' => [$taskKind === 'task1_academic' ? 'required' : 'nullable', 'string', 'max:5000'],
                'settings.required_points' => ['nullable', 'array', 'max:10'],
                'settings.required_points.*' => ['nullable', 'string', 'max:500'],
                'settings.required_points_text' => ['nullable', 'string', 'max:5000'],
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
            'items.max' => 'Satu bundle berisi paling banyak :max butir.',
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
            'pool_count.required' => 'Pilih jumlah huruf pilihan bersama (minimal 2).',
            'pool_count.integer' => 'Jumlah huruf pilihan bersama harus berupa angka.',
            'pool_count.min' => 'Jumlah huruf pilihan bersama minimal :min.',
            'pool_count.max' => 'Jumlah huruf pilihan bersama maksimal :max.',
            'settings.pool_mode.in' => 'Mode daftar pilihan bersama tidak valid.',
            'settings.pool_label.max' => 'Judul daftar pilihan maksimal :max karakter.',
            'items.*.word.required' => 'Kata jawaban butir :position wajib diisi.',
            'items.*.word.min' => 'Kata jawaban butir :position minimal :min huruf.',
            'items.*.word.max' => 'Kata jawaban butir :position maksimal :max huruf.',
            'items.*.prefix_length.required' => 'Jumlah huruf awal butir :position wajib diisi.',
            'items.*.prefix_length.integer' => 'Jumlah huruf awal butir :position harus berupa angka.',
            'items.*.prefix_length.min' => 'Jumlah huruf awal butir :position minimal :min.',
            'items.*.sequence.required' => 'Potongan kalimat butir :position wajib diisi.',
            'items.*.sequence.min' => 'Butir :position perlu minimal :min potongan kalimat.',
            'items.*.sequence.max' => 'Butir :position paling banyak :max potongan kalimat.',
            'items.*.sequence.*.required' => 'Setiap potongan kalimat harus diisi.',
            'items.*.distractors.max' => 'Butir :position paling banyak :max potongan pengecoh.',
            'settings.start_number.integer' => 'Nomor awal soal harus berupa angka bulat.',
            'settings.start_number.min' => 'Nomor awal soal minimal :min.',
            'settings.start_number.max' => 'Nomor awal soal maksimal :max.',
            'settings.max_words.integer' => 'Batas kata harus berupa angka.',
            'settings.max_words.min' => 'Batas kata minimal :min.',
            'settings.max_words.max' => 'Batas kata maksimal :max.',
            'settings.min_words.integer' => 'Minimal kata harus berupa angka.',
            'settings.min_words.min' => 'Minimal kata paling sedikit :min.',
            'settings.min_words.max' => 'Minimal kata paling banyak :max.',
            'settings.key_points.required' => 'Poin kunci gambar wajib diisi untuk Writing Task 1 Academic (dikirim ke AI sebagai pengganti gambar).',
            'settings.key_points.max' => 'Poin kunci gambar maksimal :max karakter.',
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
            'layout.pins.required' => 'Tambahkan minimal satu pin di atas gambar.',
            'layout.pins.min' => 'Tambahkan minimal satu pin di atas gambar.',
            'layout.pins.max' => 'Jumlah pin maksimal :max.',
            'layout.pins.*.x.required' => 'Koordinat X setiap pin wajib diisi.',
            'layout.pins.*.x.numeric' => 'Koordinat X pin harus berupa angka.',
            'layout.pins.*.x.between' => 'Koordinat X pin harus di antara 0 sampai 100.',
            'layout.pins.*.y.required' => 'Koordinat Y setiap pin wajib diisi.',
            'layout.pins.*.y.numeric' => 'Koordinat Y pin harus berupa angka.',
            'layout.pins.*.y.between' => 'Koordinat Y pin harus di antara 0 sampai 100.',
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
            if ($this->filled('image_token') && self::usesImage($row) && ! $this->hasFile('image') && $this->imagePath() === null) {
                $validator->errors()->add('image_token', 'Gambar tidak ditemukan atau sudah kedaluwarsa. Unggah ulang gambarnya.');
            }
            if (LayoutBuilder::hasDataImage($passage)) {
                $validator->errors()->add('passage', 'Gambar harus diunggah lewat tombol gambar di editor, bukan ditempel langsung.');
            }
            if (self::usesPassage($row) && trim(strip_tags(HtmlSanitizer::clean($passage), '<img><table>')) === '') {
                $validator->errors()->add('passage', 'Teks bacaan wajib diisi.');
            }

            $items = array_values((array) $this->input('items', []));
            $layoutBuilder = $this->layoutBuilder($row);
            if ($layoutBuilder !== null) {
                $layoutBuilder->validate($validator, (array) $this->input('layout', []), count($items), self::MAX_ITEMS);
                if ($layoutBuilder->type() === 'diagram_pins' && ! $this->hasDiagramImage()) {
                    $validator->errors()->add('image', 'Gambar denah/diagram wajib diunggah untuk tipe soal ini.');
                }
            }

            $poolCount = ($row['mechanism'] === AssessmentItem::MECHANISM_MATCH && $this->matchPoolMode() === 'letters')
                ? (int) $this->input('pool_count', 0)
                : count((array) $this->input('pool', []));
            $poolLetters = self::letters($poolCount);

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

                    case AssessmentItem::MECHANISM_LETTERS:
                        $word = trim((string) ($item['word'] ?? ''));
                        $prefixLen = (int) ($item['prefix_length'] ?? 0);
                        $wordLen = mb_strlen($word);
                        if ($wordLen < 2) {
                            $validator->errors()->add("items.$i.word", "Kata jawaban butir $n minimal 2 huruf.");
                        } elseif ($prefixLen < 1 || $prefixLen >= $wordLen) {
                            $validator->errors()->add("items.$i.prefix_length", "Butir $n: jumlah huruf awal harus lebih kecil dari panjang kata ($wordLen huruf).");
                        }
                        break;

                    case AssessmentItem::MECHANISM_ORDER:
                        $seq = $this->cleanStringList($item['sequence'] ?? []);
                        if (count($seq) < 2) {
                            $validator->errors()->add("items.$i.sequence", "Butir $n perlu minimal 2 potongan kalimat.");
                        }
                        break;

                    case AssessmentItem::MECHANISM_WRITING:
                        $writingPrompt = (string) ($item['prompt'] ?? '');
                        if (LayoutBuilder::hasDataImage($writingPrompt)) {
                            $validator->errors()->add("items.$i.prompt", 'Gambar harus diunggah lewat tombol gambar di editor, bukan ditempel langsung.');
                        }
                        if (trim(strip_tags(HtmlSanitizer::clean($writingPrompt), '<img><table>')) === '') {
                            $validator->errors()->add("items.$i.prompt", 'Teks soal writing wajib diisi.');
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
        $startNumber = $this->input('settings.start_number');
        $settings['start_number'] = $startNumber === null || $startNumber === '' ? null : (int) $startNumber;
        if (isset($row['default_settings']['preset'])) {
            $settings['preset'] = $row['default_settings']['preset'];
        }
        if (isset($row['default_settings']['highlight_segments'])) {
            $settings['highlight_segments'] = (bool) $row['default_settings']['highlight_segments'];
        }
        if (isset($row['default_settings']['options_audio_only'])) {
            $settings['options_audio_only'] = (bool) $row['default_settings']['options_audio_only'];
        }
        if ($mechanism === AssessmentItem::MECHANISM_FILL) {
            $maxWords = $this->input('settings.max_words');
            $format = trim((string) $this->input('settings.answer_format', ''));
            $settings['max_words'] = $maxWords === null || $maxWords === '' ? null : (int) $maxWords;
            $settings['answer_format'] = $format === '' ? null : $format;
        }
        if ($mechanism === AssessmentItem::MECHANISM_MATCH) {
            $poolMode = $this->matchPoolMode();
            $settings['options_reusable'] = $this->boolean('settings.options_reusable');
            $settings['pool_mode'] = $poolMode;
            $poolLabel = trim((string) $this->input('settings.pool_label', ''));
            $settings['pool_label'] = $poolLabel === '' ? null : $poolLabel;
        }
        if ($mechanism === AssessmentItem::MECHANISM_WRITING) {
            $minWords = $this->input('settings.min_words');
            $settings['min_words'] = $minWords === null || $minWords === ''
                ? ($row['default_settings']['min_words'] ?? null)
                : (int) $minWords;
            $keyPoints = trim((string) $this->input('settings.key_points', ''));
            $settings['key_points'] = $keyPoints === '' ? null : $keyPoints;

            if ($this->has('settings.required_points') && is_array($this->input('settings.required_points'))) {
                $points = array_values(array_filter(
                    array_map(fn ($p) => is_string($p) ? trim($p) : '', $this->input('settings.required_points')),
                    fn (string $p) => $p !== '',
                ));
                $settings['required_points'] = $points === [] ? null : $points;
            } elseif ($this->has('settings.required_points_text')) {
                $lines = preg_split('/\R/u', (string) $this->input('settings.required_points_text', '')) ?: [];
                $points = array_values(array_filter(array_map('trim', $lines), fn (string $p) => $p !== ''));
                $settings['required_points'] = $points === [] ? null : $points;
            }
        }

        $passage = self::usesPassage($row)
            ? HtmlSanitizer::clean($this->input('passage'))
            : null;

        $layout = $this->normalizedLayout($row);

        $pool = null;
        if ($mechanism === AssessmentItem::MECHANISM_MATCH) {
            $pool = $this->matchPoolMode() === 'letters'
                ? array_map(
                    fn (string $letter) => ['letter' => $letter, 'text' => ''],
                    self::letters((int) $this->input('pool_count', 0)),
                )
                : $this->letterRows((array) $this->input('pool'));
        }

        $attributes = [
            'title' => trim($this->input('title')),
            'instructions' => $this->cleanOrNull($this->input('instructions')),
            'stimulus_type' => $row['stimulus'],
            'passage' => $passage,
            'pool' => $pool,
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
        $layoutBuilder = $this->layoutBuilder($row);
        $normalizedLayout = $this->normalizedLayout($row);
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

                case AssessmentItem::MECHANISM_WRITING:
                    $answer = [];
                    $points = 0;
                    break;

                case AssessmentItem::MECHANISM_LETTERS:
                    $word = trim((string) ($item['word'] ?? ''));
                    $prefixLen = (int) ($item['prefix_length'] ?? 1);
                    $answer = [
                        'word' => $word,
                        'shown_prefix' => mb_substr($word, 0, $prefixLen),
                    ];
                    break;

                case AssessmentItem::MECHANISM_ORDER:
                    $sequence = $this->cleanStringList($item['sequence'] ?? []);
                    $distractors = $this->cleanStringList($item['distractors'] ?? []);
                    $options = array_merge($sequence, $distractors);
                    usort($options, fn (string $a, string $b) => strcasecmp($a, $b) ?: strcmp($a, $b));
                    $answer = ['sequence' => $sequence];
                    break;

                default: // match
                    $answer = ['correct' => $item['correct']];
            }

            $prompt = trim((string) ($item['prompt'] ?? ''));
            if ($prompt === '' && $layoutBuilder !== null && $normalizedLayout !== null) {
                $generated = $layoutBuilder->defaultPrompt($normalizedLayout, $i);
                $cleanPrompt = $generated !== null ? e($generated) : null;
            } else {
                $cleanPrompt = $this->cleanOrNull($prompt);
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

    /**
     * Path gambar sementara dari token unggahan, hanya bila token milik user ini (lihat ImageUploads).
     */
    public function imagePath(): ?string
    {
        return ImageUploads::pathForToken($this->user()->id, $this->input('image_token'));
    }

    protected function failedValidation(ValidatorContract $validator): void
    {
        $row = $this->row();
        if (
            ! $this->expectsJson()
            && $row !== null
            && self::usesImage($row)
            && $this->hasFile('image')
            && ! $validator->errors()->has('image')
            && ! $this->filled('image_token')
            && $this->user() !== null
        ) {
            $file = $this->file('image');
            if ($file !== null && $file->isValid()) {
                $token = ImageUploads::storeStaged($this->user()->id, $file);
                $this->merge(['image_token' => $token]);
                request()->merge(['image_token' => $token]);
            }
        }

        parent::failedValidation($validator);
    }

    public static function usesAudio(array $row): bool
    {
        return in_array($row['stimulus'], [AssessmentBundle::STIMULUS_AUDIO, AssessmentBundle::STIMULUS_AUDIO_IMAGE], true);
    }

    public static function usesPassage(array $row): bool
    {
        return in_array($row['stimulus'], [AssessmentBundle::STIMULUS_PASSAGE, AssessmentBundle::STIMULUS_PASSAGE_IMAGE], true);
    }

    public static function usesImage(array $row): bool
    {
        return in_array($row['stimulus'], [
            AssessmentBundle::STIMULUS_IMAGE,
            AssessmentBundle::STIMULUS_AUDIO_IMAGE,
            AssessmentBundle::STIMULUS_PASSAGE_IMAGE,
        ], true);
    }

    private function hasDiagramImage(): bool
    {
        $isDraftPreview = $this->routeIs('instructor.assessment-bank.bundles.preview');
        if ($this->hasFile('image') || $this->imagePath() !== null || ($isDraftPreview && $this->boolean('image_selected'))) {
            return true;
        }

        $existing = $this->bundle();
        if ($existing === null && $isDraftPreview && is_numeric($this->input('preview_bundle'))) {
            $topic = $this->topic();
            if ($topic !== null) {
                $existing = AssessmentBundle::where('topic_id', $topic->id)->find((int) $this->input('preview_bundle'));
            }
        }

        return $existing !== null && filled($existing->image_path) && ! $this->boolean('remove_image');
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

    /**
     * @return list<string>
     */
    private function cleanStringList(mixed $values): array
    {
        return array_values(array_filter(
            array_map(fn ($s) => is_string($s) ? trim($s) : '', (array) $values),
            fn (string $s) => $s !== '',
        ));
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

    private function matchPoolMode(): string
    {
        return $this->input('settings.pool_mode') === 'letters' ? 'letters' : 'text';
    }

    private function layoutBuilder(?array $row): ?LayoutBuilder
    {
        return $row === null ? null : LayoutBuilders::for(Catalog::builderOf($row));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizedLayout(?array $row): ?array
    {
        if ($this->normalizedLayoutResolved) {
            return $this->normalizedLayoutCache;
        }

        $this->normalizedLayoutResolved = true;
        $layoutBuilder = $this->layoutBuilder($row);

        return $this->normalizedLayoutCache = $layoutBuilder?->normalize((array) $this->input('layout', []));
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
