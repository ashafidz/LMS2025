<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\AssessmentPart;
use App\Services\Assessment\AudioUploads;
use App\Services\Assessment\Catalog;
use App\Services\Assessment\Numbering;
use App\Services\Assessment\Profiles;
use App\Services\Assessment\ScoreEstimator;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Kelola Soal Assessment: part (urutan, judul, menit), bundle dari Bank Soal Assessment per part, tabel konversi.
 * Hanya instructor pemilik kursus. Profil selain custom: judul dan section part terkunci, menit boleh diubah.
 */
class AssessmentPartController extends Controller
{
    /** Batas daftar bundle bank yang ditampilkan sekaligus. */
    private const BANK_LIMIT = 200;

    public function manage(Request $request, Assessment $assessment): View
    {
        $this->authorizeAssessment($assessment);

        $assessment->load(['parts.bundles' => fn ($q) => $q->with('items')->withCount('items'), 'lesson.module.course']);
        $profile = Profiles::find((string) $assessment->profile_key) ?? [];
        $isCustom = $this->isCustom($assessment);
        $profileExam = (string) ($profile['exam'] ?? Catalog::EXAM_CUSTOM);

        $parts = $assessment->parts;
        $target = $parts->firstWhere('id', (int) $request->query('part')) ?? $parts->first();
        $showAll = $request->boolean('all');

        $usedIn = [];
        foreach ($parts as $part) {
            foreach ($part->bundles as $bundle) {
                $usedIn[$bundle->id] = $part->title;
            }
        }

        $bankQuery = $this->ownBundles()->with('topic:id,name')->withCount('items');
        if (! $showAll && $target) {
            $bankQuery->where('section', $target->section);
            if ($profileExam !== Catalog::EXAM_CUSTOM) {
                $bankQuery->where('exam', $profileExam);
            }
        }
        ListQuery::applySearch($bankQuery, ['title']);
        $bank = $target ? $bankQuery->orderBy('title')->limit(self::BANK_LIMIT + 1)->get() : collect();
        $bankTruncated = $bank->count() > self::BANK_LIMIT;
        $bank = $bank->take(self::BANK_LIMIT);

        $numbers = Numbering::forAssessment($assessment);
        $partNumberCollisions = Numbering::partCollisions($assessment, $numbers);

        return view('instructor.assessments.manage', [
            'assessment' => $assessment,
            'profile' => $profile,
            'isCustom' => $isCustom,
            'profileExam' => $profileExam,
            'parts' => $parts,
            'target' => $target,
            'showAll' => $showAll,
            'bank' => $bank,
            'bankTruncated' => $bankTruncated,
            'usedIn' => $usedIn,
            'numbers' => $numbers,
            'partNumberCollisions' => $partNumberCollisions,
            'sections' => Catalog::sections(),
            'conversionSections' => $this->conversionSections($assessment),
            'sectionMax' => $this->sectionMaxPoints($assessment),
            'placementWarning' => $assessment->placementDurationWarning(),
        ]);
    }

    /**
     * Ganti isi satu part dengan daftar bundle berurutan (dipakai seret, urutkan, dan lepas).
     */
    public function syncBundles(Request $request, Assessment $assessment, AssessmentPart $part): JsonResponse
    {
        $this->authorizePart($assessment, $part);
        $this->abortIfHasAttempts($assessment);

        $validated = $request->validate([
            'bundle_ids' => 'present|array|max:100',
            'bundle_ids.*' => 'integer|distinct',
        ], [
            'bundle_ids.*.distinct' => 'Bundle yang sama tidak boleh dipasang dua kali.',
        ]);
        $ids = array_map('intval', $validated['bundle_ids']);

        // Bundle harus milik instructor ini, di topik bank assessment, dan belum dihapus (scope SoftDeletes).
        $found = $this->ownBundles()->whereIn('id', $ids)->pluck('id')->all();
        if (count($found) !== count($ids)) {
            throw ValidationException::withMessages([
                'bundle_ids' => 'Bundle tidak ditemukan di Bank Soal Assessment Anda.',
            ]);
        }

        // Satu bundle hanya sekali per assessment, lintas part (Numbering mengunci nomor per item_id).
        $elsewhere = DB::table('assessment_part_bundles')
            ->join('assessment_parts', 'assessment_parts.id', '=', 'assessment_part_bundles.part_id')
            ->where('assessment_parts.assessment_id', $assessment->id)
            ->where('assessment_parts.id', '!=', $part->id)
            ->whereIn('assessment_part_bundles.bundle_id', $ids)
            ->exists();
        if ($elsewhere) {
            throw ValidationException::withMessages([
                'bundle_ids' => 'Bundle ini sudah dipakai di part lain pada Assessment yang sama.',
            ]);
        }

        $sync = [];
        foreach ($ids as $i => $id) {
            $sync[$id] = ['position' => $i + 1];
        }
        $part->bundles()->sync($sync);

        return response()->json(['status' => 'success', 'message' => 'Susunan bundle disimpan.']);
    }

    public function storePart(Request $request, Assessment $assessment): RedirectResponse
    {
        $this->authorizeAssessment($assessment);
        abort_unless($this->isCustom($assessment), 403, 'Part profil ini mengikuti profil ujian.');
        $this->abortIfHasAttempts($assessment);

        $validated = $request->validate($this->partRules(true));

        $assessment->parts()->create([
            'section' => $validated['section'],
            'title' => $validated['title'],
            'time_limit_minutes' => $validated['time_limit_minutes'] ?? null,
            'position' => ((int) $assessment->parts()->max('position')) + 1,
        ]);

        return $this->backToManage($assessment, 'Part ditambahkan.');
    }

    public function updatePart(Request $request, Assessment $assessment, AssessmentPart $part): RedirectResponse
    {
        $this->authorizePart($assessment, $part);
        $isCustom = $this->isCustom($assessment);

        $validated = $request->validate($this->partRules($isCustom));

        $attributes = ['time_limit_minutes' => $validated['time_limit_minutes'] ?? null];
        $nextSection = $part->section;
        if ($isCustom && ! $assessment->attempts()->exists()) {
            $attributes['title'] = $validated['title'];
            $attributes['section'] = $validated['section'];
            $nextSection = $validated['section'];
        }

        $token = $validated['audio_token'] ?? null;
        if ($nextSection !== 'listening') {
            if ($part->audio_path) {
                $attributes['audio_path'] = null;
                $attributes['audio_duration_sec'] = null;
            }
        } elseif (is_string($token) && $token !== '') {
            $path = AudioUploads::pathForToken((int) Auth::id(), $token);
            if ($path === null) {
                throw ValidationException::withMessages([
                    'audio_token' => 'Audio belum selesai diunggah atau sudah kedaluwarsa. Pilih file lagi.',
                ]);
            }
            AudioUploads::forgetToken($token);
            $attributes['audio_path'] = $path;
            $duration = $validated['audio_duration_sec'] ?? null;
            $attributes['audio_duration_sec'] = $duration === null || $duration === '' ? null : (int) $duration;
        } elseif ($request->boolean('remove_audio')) {
            $attributes['audio_path'] = null;
            $attributes['audio_duration_sec'] = null;
        }

        $part->update($attributes);

        return $this->backToManage($assessment, 'Part diperbarui.', $part);
    }

    /**
     * Putar audio bersama milik part untuk instructor (pratinjau dan halaman Kelola Soal).
     */
    public function audio(Assessment $assessment, AssessmentPart $part): BinaryFileResponse
    {
        $this->authorizePart($assessment, $part);

        $path = $part->audio_path;
        $disk = Storage::disk(AudioUploads::DISK);
        abort_unless($path && $disk->exists($path), 404);

        $mime = str_ends_with(strtolower($path), '.m4a') ? 'audio/mp4' : 'audio/mpeg';
        $response = response()->file($disk->path($path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function destroyPart(Assessment $assessment, AssessmentPart $part): RedirectResponse
    {
        $this->authorizePart($assessment, $part);
        abort_unless($this->isCustom($assessment), 403, 'Part profil ini mengikuti profil ujian.');
        $this->abortIfHasAttempts($assessment);

        DB::transaction(function () use ($assessment, $part) {
            $part->delete();
            $this->renumberParts($assessment, $assessment->parts()->pluck('id')->all());
        });

        return $this->backToManage($assessment, 'Part dihapus. Bundle di dalamnya tetap ada di Bank Soal Assessment.');
    }

    public function reorderParts(Request $request, Assessment $assessment): JsonResponse
    {
        $this->authorizeAssessment($assessment);
        abort_unless($this->isCustom($assessment), 403, 'Urutan part profil ini mengikuti profil ujian.');
        $this->abortIfHasAttempts($assessment);

        $validated = $request->validate([
            'part_ids' => 'required|array',
            'part_ids.*' => 'integer|distinct',
        ]);
        $ids = array_map('intval', $validated['part_ids']);

        $own = $assessment->parts()->pluck('id')->sort()->values()->all();
        $sorted = $ids;
        sort($sorted);
        if ($sorted !== $own) {
            throw ValidationException::withMessages(['part_ids' => 'Daftar part tidak sesuai dengan Assessment ini.']);
        }

        DB::transaction(fn () => $this->renumberParts($assessment, $ids));

        return response()->json(['status' => 'success', 'message' => 'Urutan part disimpan.']);
    }

    /**
     * Simpan tabel konversi skor mentah -> nilai, dalam bentuk yang dibaca ScoreEstimator:
     * {"listening": [{"min": 39, "max": 40, "value": "9.0"}, ...]}. Baris kosong diabaikan; section kosong dihapus.
     */
    public function updateConversion(Request $request, Assessment $assessment): RedirectResponse
    {
        $this->authorizeAssessment($assessment);

        $scale = Profiles::find((string) $assessment->profile_key)['score'] ?? null;
        abort_if($scale === null, 404, 'Profil ini tidak memakai tabel konversi.');

        $sections = $this->conversionSections($assessment);
        $request->validate([
            'conversion' => 'nullable|array',
            'conversion.*' => 'array|max:60',
            'conversion.*.*' => 'array',
            'conversion.*.*.min' => 'nullable|numeric|min:0',
            'conversion.*.*.max' => 'nullable|numeric|min:0',
            'conversion.*.*.value' => 'nullable|numeric',
        ], [], ['conversion.*.*.min' => 'min', 'conversion.*.*.max' => 'max', 'conversion.*.*.value' => 'nilai']);

        $input = (array) $request->input('conversion', []);
        $isPercent = $assessment->isPlacement();
        $maxPoints = $isPercent ? [] : $this->sectionMaxPoints($assessment);
        $conversion = [];
        $errors = [];

        foreach ($sections as $section) {
            $sectionScale = Profiles::sectionScale($scale, $section);
            $ceiling = $isPercent ? 100.0 : ($maxPoints[$section] ?? 0.0);
            [$rows, $error] = $this->conversionRows((array) ($input[$section] ?? []), $sectionScale, $ceiling, $isPercent);
            if ($error !== null) {
                $errors["conversion.$section"] = Catalog::sectionLabel($section).': '.$error;
            } elseif ($rows !== []) {
                $conversion[$section] = ScoreEstimator::formatSectionTable($rows, $isPercent);
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $assessment->update(['conversion' => $conversion === [] ? null : $conversion]);

        return $this->backToManage($assessment, 'Tabel konversi disimpan.');
    }

    /**
     * Section yang memakai tabel konversi: section part yang dinilai otomatis (Writing dinilai dengan rubrik, Run 10).
     * Profil tanpa skala (custom) tidak punya tabel konversi.
     *
     * @return list<string>
     */
    private function conversionSections(Assessment $assessment): array
    {
        if ((Profiles::find((string) $assessment->profile_key)['score'] ?? null) === null) {
            return [];
        }

        return $assessment->parts()->pluck('section')
            ->reject(fn ($section) => $section === 'writing')
            ->unique()->values()->all();
    }

    /**
     * Skor maks per section dari bundle yang terpasang (sama dengan max Grader: multi_pick = choose, lainnya points).
     *
     * @return array<string, float>
     */
    private function sectionMaxPoints(Assessment $assessment): array
    {
        $assessment->loadMissing('parts.bundles.items');
        $max = [];

        foreach ($assessment->parts as $part) {
            $max[$part->section] ??= 0.0;
            foreach ($part->bundles as $bundle) {
                foreach ($bundle->items as $item) {
                    $max[$part->section] += $item->mechanism === AssessmentItem::MECHANISM_MULTI_PICK
                        ? (float) ($item->answer['choose'] ?? 0)
                        : (float) $item->points;
                }
            }
        }

        return $max;
    }

    /**
     * @param  array<int|string, mixed>  $input
     * @param  array{min: int|float, max: int|float, step: int|float}  $scale
     * @return array{0: list<array{min: int|float, max: int|float, value: string}>, 1: ?string}
     */
    private function conversionRows(array $input, array $scale, float $sectionMax, bool $isPercent = false): array
    {
        $rows = [];

        foreach ($input as $row) {
            $row = (array) $row;
            $filled = array_filter([$row['min'] ?? null, $row['max'] ?? null, $row['value'] ?? null], fn ($v) => $v !== null && $v !== '');
            if ($filled === []) {
                continue;
            }
            if (count($filled) < 3) {
                return [[], 'setiap baris harus berisi min, max, dan nilai.'];
            }

            $min = $row['min'] + 0;
            $max = $row['max'] + 0;
            $value = (float) $row['value'];

            if ($min > $max) {
                return [[], "min ($min) lebih besar dari max ($max)."];
            }
            if ($max > $sectionMax) {
                return [[], $isPercent ? "max $max melebihi 100%." : "max $max melebihi skor maks section ($sectionMax)."];
            }
            if ($value < $scale['min'] || $value > $scale['max'] || ! $this->onStep($value - $scale['min'], (float) $scale['step'])) {
                return [[], "nilai $value harus antara {$scale['min']} dan {$scale['max']} dengan langkah {$scale['step']}."];
            }

            $rows[] = ['min' => $min, 'max' => $max, 'value' => $this->formatValue($value, (float) $scale['step'])];
        }

        usort($rows, fn ($a, $b) => $b['min'] <=> $a['min']);

        for ($i = 1; $i < count($rows); $i++) {
            // Urut turun: rentang bawah harus berakhir sebelum rentang atas dimulai.
            if ($rows[$i]['max'] >= $rows[$i - 1]['min']) {
                return [[], "rentang {$rows[$i]['min']}-{$rows[$i]['max']} tumpang tindih dengan {$rows[$i - 1]['min']}-{$rows[$i - 1]['max']}."];
            }
        }

        return [$rows, null];
    }

    private function onStep(float $offset, float $step): bool
    {
        if ($step <= 0) {
            return true;
        }
        $n = $offset / $step;

        return abs($n - round($n)) < 1e-9;
    }

    private function formatValue(float $value, float $step): string
    {
        return floor($step) == $step ? (string) (int) round($value) : number_format($value, 1, '.', '');
    }

    /**
     * @return array<string, mixed>
     */
    private function partRules(bool $isCustom): array
    {
        $rules = [
            'time_limit_minutes' => 'nullable|integer|min:1|max:600',
            'audio_token' => 'nullable|string|max:64',
            'audio_duration_sec' => 'nullable|integer|min:1|max:86400',
            'remove_audio' => 'nullable|boolean',
        ];

        if ($isCustom) {
            $rules['title'] = 'required|string|max:100';
            $rules['section'] = ['required', Rule::in(Catalog::sections())];
        }

        return $rules;
    }

    /**
     * @param  list<int>  $ids
     */
    private function renumberParts(Assessment $assessment, array $ids): void
    {
        foreach (array_values($ids) as $i => $id) {
            AssessmentPart::where('assessment_id', $assessment->id)->whereKey($id)->update(['position' => $i + 1]);
        }
    }

    private function ownBundles()
    {
        return AssessmentBundle::query()->whereHas('topic', fn ($q) => $q->assessmentBank()->where('instructor_id', Auth::id()));
    }

    private function isCustom(Assessment $assessment): bool
    {
        return (Profiles::find((string) $assessment->profile_key)['exam'] ?? Catalog::EXAM_CUSTOM) === Catalog::EXAM_CUSTOM;
    }

    /**
     * Susunan soal (part, bundle, urutan) terkunci setelah ada attempt: nomor soal dan skor maks attempt lama
     * tidak boleh berubah. Menit part dan tabel konversi tetap boleh diubah (keputusan review Run 7).
     */
    private function abortIfHasAttempts(Assessment $assessment): void
    {
        abort_if(
            $assessment->attempts()->exists(),
            403,
            'Susunan soal tidak bisa diubah karena Assessment ini sudah dikerjakan siswa. Buat lesson Assessment baru untuk versi lain.'
        );
    }

    private function authorizeAssessment(Assessment $assessment): void
    {
        $course = $assessment->lesson?->module?->course;
        abort_if($course === null, 404);
        Gate::authorize('manage', $course);
    }

    private function authorizePart(Assessment $assessment, AssessmentPart $part): void
    {
        $this->authorizeAssessment($assessment);
        abort_unless($part->assessment_id === $assessment->id, 404);
    }

    private function backToManage(Assessment $assessment, string $message, ?AssessmentPart $part = null): RedirectResponse
    {
        $redirect = redirect()
            ->route('instructor.assessments.manage', array_filter(['assessment' => $assessment, 'part' => $part?->id]))
            ->with('success', $message);

        if ($warning = $assessment->placementDurationWarning()) {
            $redirect->with('warning', $warning);
        }

        return $redirect;
    }
}
