<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAssessmentBundleRequest;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\QuestionTopic;
use App\Services\Assessment\AudioUploads;
use App\Services\Assessment\Catalog;
use App\Services\Assessment\ImageUploads;
use App\Services\Media\ImageOptimizer;
use App\Support\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Bundle (kelompok soal satu stimulus) di Bank Soal Assessment: daftar, buat 3 langkah, edit, gandakan, hapus.
 * Bundle yang dipakai assessment aktif terkunci (pola Question::activeQuizzes).
 */
class AssessmentBundleController extends Controller
{
    public function index(Request $request, QuestionTopic $topic): View
    {
        $this->authorizeTopic($topic);

        $query = $topic->bundles()
            ->withCount('items')
            ->withExists(['activeParts as is_locked']);

        $exam = $request->query('exam');
        $section = $request->query('section');
        if (is_string($exam) && $exam !== '') {
            $query->where('exam', $exam);
        }
        if (is_string($section) && $section !== '') {
            $query->where('section', $section);
        }

        ListQuery::applySearch($query, ['title']);
        $bundles = $query->latest()->paginate(ListQuery::perPage())->withQueryString();

        $exams = $topic->bundles()->distinct()->orderBy('exam')->pluck('exam');
        $sections = $topic->bundles()->distinct()->orderBy('section')->pluck('section');

        return view('instructor.assessment_bank.bundles.index', compact('topic', 'bundles', 'exams', 'sections'));
    }

    /**
     * Buat bundle 3 langkah lewat query string: ?exam= -> ?section= -> ?type= (lalu editor).
     */
    public function create(Request $request, QuestionTopic $topic): View
    {
        $this->authorizeTopic($topic);

        $exam = $this->pick($request->query('exam'), Catalog::editorExams());
        $section = $exam ? $this->pick($request->query('section'), Catalog::editorSections($exam)) : null;
        $editableTypes = $exam && $section ? Catalog::editableFor($exam, $section) : [];
        $types = $exam && $section ? Catalog::pickerFor($exam, $section) : [];
        $row = $editableTypes[(string) $request->query('type')] ?? null;

        if ($row === null) {
            return view('instructor.assessment_bank.bundles.pick', compact('topic', 'exam', 'section', 'types'));
        }

        return view('instructor.assessment_bank.bundles.form', [
            'topic' => $topic,
            'bundle' => null,
            'row' => $row,
            'exam' => $exam,
            'section' => $section,
            'locked' => null,
            'formState' => $this->formState(null, $row),
        ]);
    }

    public function store(StoreAssessmentBundleRequest $request, QuestionTopic $topic): RedirectResponse
    {
        $bundle = DB::transaction(function () use ($request, $topic) {
            $attributes = $request->bundleAttributes() + ['topic_id' => $topic->id];
            $attributes['image_path'] = $this->storeImage($request, null, $request->row());
            $attributes += $this->audioAttributes($request, null);

            $bundle = AssessmentBundle::create($attributes);
            $bundle->items()->createMany($request->itemRows($bundle->settings ?? []));

            return $bundle;
        });

        return $this->savedRedirect($bundle, 'Bundle berhasil dibuat.');
    }

    public function edit(AssessmentBundle $bundle): View
    {
        $topic = $this->authorizeBundle($bundle);
        $row = Catalog::find($bundle->catalog_key);
        abort_if($row === null || ! in_array($row['mechanism'], Catalog::EDITABLE_MECHANISMS, true), 404);

        $bundle->load('items');

        return view('instructor.assessment_bank.bundles.form', [
            'topic' => $topic,
            'bundle' => $bundle,
            'row' => $row,
            'exam' => $bundle->exam,
            'section' => $bundle->section,
            'locked' => $this->lockedBy($bundle),
            'formState' => $this->formState($bundle, $row),
        ]);
    }

    public function update(StoreAssessmentBundleRequest $request, AssessmentBundle $bundle): RedirectResponse
    {
        if ($locked = $this->lockedBy($bundle)) {
            return redirect()->route('instructor.assessment-bank.bundles.index', $bundle->topic)
                ->with('error', $this->lockedMessage($locked, 'diubah'));
        }

        DB::transaction(function () use ($request, $bundle) {
            $attributes = $request->bundleAttributes();

            if ($request->boolean('remove_image') || $request->hasFile('image') || $request->imagePath() !== null) {
                $attributes['image_path'] = $this->storeImage($request, $bundle->image_path, $request->row());
            }
            $attributes += $this->audioAttributes($request, $bundle);

            $bundle->update($attributes);

            // Hapus-tulis butir. Soft delete: jawaban attempt lama tetap bisa merujuk butirnya.
            $bundle->items()->delete();
            $bundle->items()->createMany($request->itemRows($bundle->settings ?? []));
        });

        return $this->savedRedirect($bundle->refresh(), 'Bundle berhasil diperbarui.');
    }

    public function duplicate(AssessmentBundle $bundle): RedirectResponse
    {
        $topic = $this->authorizeBundle($bundle);

        $copy = DB::transaction(function () use ($bundle) {
            $copy = $bundle->replicate(['created_at', 'updated_at', 'deleted_at']);
            $copy->title = mb_substr($bundle->title.' (salinan)', 0, 255);
            $copy->save();

            foreach ($bundle->items as $item) {
                $copy->items()->create($item->replicate(['bundle_id', 'created_at', 'updated_at', 'deleted_at'])->toArray());
            }

            return $copy;
        });

        return redirect()->route('instructor.assessment-bank.bundles.edit', $copy)
            ->with('success', 'Bundle berhasil digandakan. Anda sedang mengedit salinannya.');
    }

    public function destroy(AssessmentBundle $bundle): RedirectResponse
    {
        $topic = $this->authorizeBundle($bundle);

        if ($locked = $this->lockedBy($bundle)) {
            return redirect()->route('instructor.assessment-bank.bundles.index', $topic)
                ->with('error', $this->lockedMessage($locked, 'dihapus'));
        }

        $bundle->delete();

        return redirect()->route('instructor.assessment-bank.bundles.index', $topic)
            ->with('success', 'Bundle berhasil dihapus.');
    }

    /**
     * Putar audio bundle di editor dan pratinjau: pemilik topik, atau pengelola kursus yang memakai bundle (Run 9b).
     * File di disk local, tidak bisa dibuka lewat URL langsung.
     */
    public function audio(Request $request, AssessmentBundle $bundle): BinaryFileResponse
    {
        abort_unless(AssessmentPreviewController::canPreviewBundle($bundle), 403);

        $path = $bundle->audio_path;
        abort_if(blank($path) || ! Storage::disk(AudioUploads::DISK)->exists($path), 404);

        // BinaryFileResponse mendukung Range, jadi pemutar bisa melompat tanpa mengunduh ulang seluruh file.
        $mime = str_ends_with(strtolower($path), '.m4a') ? 'audio/mp4' : 'audio/mpeg';
        $response = response()->file(Storage::disk(AudioUploads::DISK)->path($path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function authorizeTopic(QuestionTopic $topic): void
    {
        abort_unless($topic->instructor_id === Auth::id(), 403);
        abort_unless($topic->isAssessmentBank(), 404);
    }

    private function authorizeBundle(AssessmentBundle $bundle): QuestionTopic
    {
        $topic = $bundle->topic;
        abort_if($topic === null, 404);
        $this->authorizeTopic($topic);

        return $topic;
    }

    /**
     * Judul assessment aktif yang memakai bundle, atau null bila tidak terkunci.
     */
    private function lockedBy(AssessmentBundle $bundle): ?string
    {
        $part = $bundle->activeParts()->with('assessment')->first();

        return $part ? ($part->assessment->title ?? 'aktif') : null;
    }

    private function lockedMessage(string $assessment, string $action): string
    {
        return 'Bundle ini dipakai Assessment "'.$assessment.'" di kursus aktif, jadi tidak bisa '.$action.'. Gandakan bundle untuk membuat versi baru.';
    }

    private function savedRedirect(AssessmentBundle $bundle, string $message): RedirectResponse
    {
        $redirect = redirect()->route('instructor.assessment-bank.bundles.edit', $bundle)->with('success', $message);

        // Peringatan, bukan blokir (K-6): heading lebih sedikit dari butir padahal huruf tidak boleh dipakai ulang.
        $settings = $bundle->settings ?? [];
        $row = Catalog::find($bundle->catalog_key);
        $expectedOptions = $row['default_settings']['expected_options'] ?? null;

        if ($bundle->items()->where('mechanism', AssessmentItem::MECHANISM_MATCH)->exists()
            && empty($settings['options_reusable'])
            && count($bundle->pool ?? []) < $bundle->items()->count()) {
            $redirect->with('warning', 'Daftar pilihan bersama lebih sedikit dari jumlah butir, padahal huruf tidak boleh dipakai lebih dari sekali. Periksa lagi kuncinya.');
        } elseif ($expectedOptions !== null) {
            $mismatch = $bundle->items()->get()->contains(
                fn (AssessmentItem $item) => count((array) ($item->options ?? [])) !== (int) $expectedOptions,
            );
            if ($mismatch) {
                $redirect->with('warning', self::expectedOptionsWarning((int) $expectedOptions));
            }
        }

        return $redirect;
    }

    public static function expectedOptionsWarning(int $expected): string
    {
        $lastLetter = chr(64 + max(1, min($expected, 26)));

        return "Tipe soal ini biasanya memakai tepat {$expected} pilihan (A-{$lastLetter}). Periksa lagi jumlah pilihan.";
    }

    /**
     * Simpan gambar stimulus baru (atau hapus) untuk tipe yang memakai gambar. Mengembalikan path baru.
     */
    private function storeImage(StoreAssessmentBundleRequest $request, ?string $currentPath, array $row): ?string
    {
        if (! StoreAssessmentBundleRequest::usesImage($row)) {
            return null;
        }

        if ($request->hasFile('image')) {
            if ($request->filled('image_token')) {
                ImageUploads::forgetToken((string) $request->input('image_token'), true);
            }

            return ImageOptimizer::storeOptimized($request->file('image'), 'assessment-images/'.Auth::id(), 'public');
        }

        if ($request->imagePath() !== null) {
            return ImageUploads::promoteToPublic((int) Auth::id(), (string) $request->input('image_token'));
        }

        return $request->boolean('remove_image') ? null : $currentPath;
    }

    /**
     * audio_path dan durasi dari token unggahan (milik user ini, sudah dicek Form Request) atau hapus audio.
     * Tipe tanpa audio selalu kosong. Token dipakai sekali.
     */
    private function audioAttributes(StoreAssessmentBundleRequest $request, ?AssessmentBundle $bundle): array
    {
        if (! StoreAssessmentBundleRequest::usesAudio($request->row())) {
            return $bundle ? [] : ['audio_path' => null, 'audio_duration_sec' => null];
        }

        $path = $request->audioPath();
        if ($path !== null) {
            AudioUploads::forgetToken((string) $request->input('audio_token'));
            $duration = $request->input('audio_duration_sec');

            return ['audio_path' => $path, 'audio_duration_sec' => $duration === null || $duration === '' ? null : (int) $duration];
        }

        if ($bundle && $request->boolean('remove_audio')) {
            return ['audio_path' => null, 'audio_duration_sec' => null];
        }

        return [];
    }

    private function pick(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    /**
     * Isi awal editor (JS): dari old() setelah validasi gagal, dari bundle saat edit, atau kosong.
     */
    private function formState(?AssessmentBundle $bundle, array $row): array
    {
        $settings = $bundle?->settings ?? $row['default_settings'];

        $items = $bundle
            ? $bundle->items->map(function (AssessmentItem $item) {
                $sequence = is_array($item->answer['sequence'] ?? null) ? array_values($item->answer['sequence']) : [];
                $shownPrefix = $item->answer['shown_prefix'] ?? null;

                return [
                    'prompt' => $item->prompt,
                    'explanation' => $item->explanation,
                    'options' => $item->mechanism === AssessmentItem::MECHANISM_ORDER
                        ? array_values((array) ($item->options ?? []))
                        : array_column($item->options ?? [], 'text'),
                    'correct' => $item->answer['correct'] ?? null,
                    'choose' => $item->answer['choose'] ?? null,
                    'keys' => implode("\n", $item->answer['keys'] ?? []),
                    'word' => $item->answer['word'] ?? '',
                    'prefix_length' => is_string($shownPrefix) ? mb_strlen($shownPrefix) : null,
                    'sequence' => $sequence,
                    'distractors' => $item->mechanism === AssessmentItem::MECHANISM_ORDER
                        ? self::extractDistractors((array) ($item->options ?? []), $sequence)
                        : [],
                ];
            })->all()
            : [];

        $stagedImageToken = old('image_token');
        $stagedImageUrl = is_string($stagedImageToken) && $stagedImageToken !== ''
            && ImageUploads::pathForToken((int) Auth::id(), $stagedImageToken) !== null
            ? route('instructor.assessment-images.uploads.staged', ['token' => $stagedImageToken])
            : null;

        return [
            'mechanism' => $row['mechanism'],
            'builder' => Catalog::builderOf($row),
            'preset' => $row['default_settings']['preset'] ?? null,
            'presetOptions' => isset($row['default_settings']['preset']) ? Catalog::PRESET_OPTIONS[$row['default_settings']['preset']] : null,
            'expectedOptions' => $row['default_settings']['expected_options'] ?? null,
            'expectedOptionsWarning' => isset($row['default_settings']['expected_options'])
                ? self::expectedOptionsWarning((int) $row['default_settings']['expected_options'])
                : null,
            'promptOptional' => (bool) ($row['default_settings']['prompt_optional'] ?? false),
            'highlightSegments' => (bool) ($row['default_settings']['highlight_segments'] ?? false),
            'layout' => old('layout', $bundle?->layout),
            'imageUrl' => $stagedImageUrl ?? ($bundle?->image_path ? Storage::disk('public')->url($bundle->image_path) : null),
            'items' => old('items', $items),
            'pool' => old('pool', array_column($bundle?->pool ?? [], 'text')),
            'poolMode' => old('settings.pool_mode', $settings['pool_mode'] ?? 'text'),
            'poolCount' => (int) old('pool_count', count($bundle?->pool ?? []) ?: (($settings['pool_mode'] ?? 'text') === 'letters' ? 8 : 3)),
            'poolLabel' => (string) old('settings.pool_label', $settings['pool_label'] ?? ''),
            'optionsReusable' => (bool) old('settings.options_reusable', $settings['options_reusable'] ?? false),
        ];
    }

    /**
     * Pisahkan pengecoh dari options mechanism `order` (multiset diff terhadap sequence).
     *
     * @param  list<string>  $options
     * @param  list<string>  $sequence
     * @return list<string>
     */
    private static function extractDistractors(array $options, array $sequence): array
    {
        $remaining = $sequence;
        $distractors = [];

        foreach ($options as $chunk) {
            if (! is_string($chunk)) {
                continue;
            }
            $idx = array_search($chunk, $remaining, true);
            if ($idx !== false) {
                unset($remaining[$idx]);
            } else {
                $distractors[] = $chunk;
            }
        }

        return $distractors;
    }
}
