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
            'items.*.prompt' => ['required', 'string', 'max:2000'],
            'items.*.explanation' => ['nullable', 'string', 'max:2000'],
        ];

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

            $poolLetters = self::letters(count((array) $this->input('pool', [])));

            foreach (array_values((array) $this->input('items', [])) as $i => $item) {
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

        $attributes = [
            'title' => trim($this->input('title')),
            'instructions' => $this->cleanOrNull($this->input('instructions')),
            'stimulus_type' => $row['stimulus'],
            'passage' => $passage,
            'pool' => $mechanism === AssessmentItem::MECHANISM_MATCH ? $this->letterRows((array) $this->input('pool')) : null,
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

            $rows[] = [
                'position' => $i + 1,
                'mechanism' => $mechanism,
                'prompt' => HtmlSanitizer::clean($item['prompt']),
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
