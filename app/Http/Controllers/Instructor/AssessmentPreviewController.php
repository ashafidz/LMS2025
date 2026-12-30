<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAssessmentBundleRequest;
use App\Models\Assessment;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\QuestionTopic;
use App\Services\Assessment\BundleView;
use App\Services\Assessment\Grader;
use App\Services\Assessment\Numbering;
use App\Services\Assessment\Profiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use LogicException;

/**
 * Pratinjau soal Assessment untuk instructor (Run 9b, K-6). Tampilan memakai partial siswa
 * `student.assessments.partials._bundle`, jadi yang dilihat instructor sama dengan yang dilihat siswa.
 * Jawaban coba dinilai Grader dan tidak pernah disimpan: tidak ada penulisan database atau file di sini.
 *
 * - POST bundles.preview (editor, data form belum disimpan): divalidasi StoreAssessmentBundleRequest (pemilik topik,
 *   HTML disanitasi). Tanpa `responses`: {"html"}. Dengan `responses[<n>]`: {"results", "score", "max"}.
 * - GET/POST bundles.preview.show/grade (bundle tersimpan): pemilik topik, atau pengelola kursus yang memakai bundle.
 * - GET/POST instructor.assessments.preview(.grade): seluruh Assessment dengan nomor akhir, pengelola kursus.
 *
 * Kunci jawaban ada di HTML pratinjau (tersembunyi sampai "Tampilkan kunci"), hanya untuk instructor.
 */
class AssessmentPreviewController extends Controller
{
    /** Batas jumlah jawaban coba per request. */
    private const MAX_RESPONSES = 300;

    public function draft(StoreAssessmentBundleRequest $request, QuestionTopic $topic): JsonResponse
    {
        $attributes = $request->bundleAttributes();
        $bundle = new AssessmentBundle($attributes);
        $bundle->id = 0;

        $items = [];
        foreach ($request->itemRows($bundle->settings ?? []) as $i => $row) {
            $item = new AssessmentItem($row);
            $item->id = $i + 1;
            $items[] = $item;
        }

        $saved = $this->savedBundleOf($request, $topic);
        // Media pratinjau menggantikan nilai bundle kosong (belum ada file tersimpan).
        $view = array_merge(
            BundleView::bundle($bundle, $items, Numbering::forItems($items, Numbering::startNumberOf($bundle) ?? 1)),
            $this->draftMedia($request, $saved),
        );

        if ($request->has('responses')) {
            return response()->json($this->grade(array_map(fn ($item) => [$item, $bundle], $items), $request->input('responses')));
        }

        return response()->json([
            'html' => $this->panel([['title' => null, 'bundles' => [$view]]], $this->keys($items), route('instructor.assessment-bank.bundles.preview', $topic), draft: true),
        ]);
    }

    public function showBundle(AssessmentBundle $bundle): JsonResponse
    {
        $this->authorizeBundle($bundle);
        $bundle->load('items');
        $items = $bundle->items->all();

        $view = BundleView::bundle($bundle, $items, Numbering::forItems($items, Numbering::startNumberOf($bundle) ?? 1)) + $this->savedMedia($bundle);

        return response()->json([
            'title' => $bundle->title,
            'html' => $this->panel([['title' => null, 'bundles' => [$view]]], $this->keys($items), route('instructor.assessment-bank.bundles.preview.grade', $bundle)),
        ]);
    }

    public function gradeBundle(Request $request, AssessmentBundle $bundle): JsonResponse
    {
        $this->authorizeBundle($bundle);
        $responses = $this->validatedResponses($request);
        $bundle->load('items');

        return response()->json($this->grade($bundle->items->map(fn ($item) => [$item, $bundle])->all(), $responses));
    }

    public function showAssessment(Assessment $assessment): View
    {
        $this->authorizeAssessment($assessment);
        $assessment->load(['parts.bundles.items', 'lesson.module.course']);
        $numbers = Numbering::forAssessment($assessment);

        $parts = [];
        $items = [];
        $seen = [];
        foreach ($assessment->parts as $i => $part) {
            $partHasAudio = (bool) $part->audio_path;
            $bundles = [];
            foreach ($part->bundles as $bundle) {
                $own = [];
                foreach ($bundle->items as $item) {
                    if (! isset($seen[$item->id])) {
                        $seen[$item->id] = true;
                        $own[] = $item;
                        $items[] = $item;
                    }
                }
                $view = BundleView::bundle($bundle, $own, $numbers) + $this->savedMedia($bundle);
                if ($partHasAudio) {
                    $view['has_audio'] = false;
                    $view['audio_url'] = null;
                    $view['audio_note'] = null;
                }
                $bundles[] = $view;
            }
            $parts[] = [
                'title' => 'Part '.($i + 1).': '.$part->title.' ('.($part->time_limit_minutes ? $part->time_limit_minutes.' menit' : 'tanpa batas waktu').')',
                'has_audio' => $partHasAudio,
                'audio_url' => $partHasAudio ? route('instructor.assessments.parts.audio', [$assessment, $part]) : null,
                'bundles' => $bundles,
            ];
        }

        return view('instructor.assessments.preview.show', [
            'assessment' => $assessment,
            'profile' => Profiles::find((string) $assessment->profile_key),
            'panel' => $this->panel($parts, $this->keys($items), route('instructor.assessments.preview.grade', $assessment), $assessment->kind === Assessment::KIND_EXAM ? 'exam' : 'practice'),
        ]);
    }

    public function gradeAssessment(Request $request, Assessment $assessment): JsonResponse
    {
        $this->authorizeAssessment($assessment);
        $responses = $this->validatedResponses($request);
        $assessment->load('parts.bundles.items');

        $pairs = [];
        $seen = [];
        foreach ($assessment->parts as $part) {
            foreach ($part->bundles as $bundle) {
                foreach ($bundle->items as $item) {
                    if (! isset($seen[$item->id])) {
                        $seen[$item->id] = true;
                        $pairs[] = [$item, $bundle];
                    }
                }
            }
        }

        return response()->json($this->grade($pairs, $responses));
    }

    /**
     * Pemilik topik bank, atau pengelola kursus yang assessment aktifnya memakai bundle ini.
     */
    public static function canPreviewBundle(AssessmentBundle $bundle): bool
    {
        $topic = $bundle->topic;
        if ($topic === null || ! $topic->isAssessmentBank()) {
            return false;
        }
        if ($topic->instructor_id === Auth::id()) {
            return true;
        }

        foreach ($bundle->activeParts()->with('assessment.lesson.module.course')->get() as $part) {
            $course = $part->assessment?->lesson?->module?->course;
            if ($course !== null && Gate::allows('manage', $course)) {
                return true;
            }
        }

        return false;
    }

    private function authorizeBundle(AssessmentBundle $bundle): void
    {
        abort_unless(self::canPreviewBundle($bundle), 403);
    }

    private function authorizeAssessment(Assessment $assessment): void
    {
        $course = $assessment->lesson?->module?->course;
        abort_if($course === null, 404);
        Gate::authorize('manage', $course);
    }

    /**
     * Bundle tersimpan di topik yang sama yang sedang diedit (untuk audio/gambar yang sudah ada), atau null.
     */
    private function savedBundleOf(StoreAssessmentBundleRequest $request, QuestionTopic $topic): ?AssessmentBundle
    {
        $id = $request->input('preview_bundle');

        return is_numeric($id) ? AssessmentBundle::where('topic_id', $topic->id)->find((int) $id) : null;
    }

    /**
     * Audio/gambar pratinjau editor. File baru belum punya alamat (tidak disimpan saat pratinjau), jadi diberi catatan.
     *
     * @return array<string, mixed>
     */
    private function draftMedia(StoreAssessmentBundleRequest $request, ?AssessmentBundle $saved): array
    {
        $row = $request->row();
        $media = ['has_audio' => false, 'audio_url' => null, 'audio_note' => null, 'image_url' => null, 'image_note' => null];

        if (StoreAssessmentBundleRequest::usesAudio($row)) {
            if ($request->filled('audio_token') && $request->audioPath() !== null) {
                $media['has_audio'] = true;
                $media['audio_url'] = route('instructor.assessment-audio.uploads.staged', ['token' => (string) $request->input('audio_token')]);
            } elseif ($saved?->audio_path && ! $request->boolean('remove_audio')) {
                $media['has_audio'] = true;
                $media['audio_url'] = route('instructor.assessment-bank.bundles.audio', $saved);
            } else {
                $media['audio_note'] = 'Bundle ini belum punya audio.';
            }
        }

        if (StoreAssessmentBundleRequest::usesImage($row)) {
            if ($request->filled('image_token') && $request->imagePath() !== null) {
                $media['image_url'] = route('instructor.assessment-images.uploads.staged', ['token' => (string) $request->input('image_token')]);
            } elseif ($request->boolean('image_selected')) {
                $media['image_note'] = 'Gambar baru tampil di pratinjau setelah bundle disimpan.';
            } elseif ($saved?->image_path && ! $request->boolean('remove_image')) {
                $media['image_url'] = Storage::disk('public')->url($saved->image_path);
            }
        }

        return $media;
    }

    /**
     * @return array<string, mixed>
     */
    private function savedMedia(AssessmentBundle $bundle): array
    {
        return [
            'audio_url' => $bundle->audio_path ? route('instructor.assessment-bank.bundles.audio', $bundle) : null,
            'audio_note' => null,
        ];
    }

    /**
     * @param  list<AssessmentItem>  $items
     * @return array<int, array{text: string, explanation: ?string}>
     */
    private function keys(array $items): array
    {
        $keys = [];
        foreach ($items as $item) {
            $keys[$item->id] = [
                'text' => BundleView::keyText($item->mechanism, (array) ($item->answer ?? [])),
                'explanation' => $item->explanation,
            ];
        }

        return $keys;
    }

    /**
     * @param  list<array{title: ?string, bundles: list<array<string, mixed>>}>  $parts
     */
    private function panel(array $parts, array $keys, string $gradeUrl, string $mode = 'practice', bool $draft = false): string
    {
        return view('instructor.assessments.preview._panel', compact('parts', 'keys', 'gradeUrl', 'mode', 'draft'))->render();
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedResponses(Request $request): array
    {
        $request->validate(['responses' => ['nullable', 'array', 'max:'.self::MAX_RESPONSES]]);

        return (array) $request->input('responses', []);
    }

    /**
     * Nilai jawaban coba. Jawaban tidak disimpan.
     *
     * @param  list<array{0: AssessmentItem, 1: AssessmentBundle}>  $pairs
     * @return array{results: array<int, array<string, mixed>>, score: float, max: float}
     */
    private function grade(array $pairs, mixed $responses): array
    {
        $responses = is_array($responses) ? array_slice($responses, 0, self::MAX_RESPONSES, true) : [];
        $results = [];
        $score = 0.0;
        $max = 0.0;

        foreach ($pairs as [$item, $bundle]) {
            $response = $responses[$item->id] ?? null;
            if (! is_string($response) && ! is_array($response)) {
                $response = null;
            }
            if (is_array($response)) {
                $response = array_values(array_filter($response, 'is_string'));
            }

            try {
                $result = Grader::grade($item, $bundle, $response);
            } catch (LogicException) {
                continue;
            }

            $results[$item->id] = [
                'points' => $result->points,
                'max' => $result->max,
                'is_correct' => $result->isCorrect,
            ];
            if ($result->points !== null) {
                $score += $result->points;
                $max += $result->max;
            }
        }

        return ['results' => (object) $results, 'score' => round($score, 2), 'max' => round($max, 2)];
    }
}
