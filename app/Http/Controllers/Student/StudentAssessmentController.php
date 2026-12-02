<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentAudioPlay;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\AssessmentPart;
use App\Models\Lesson;
use App\Services\Assessment\AttemptException;
use App\Services\Assessment\AttemptService;
use App\Services\Assessment\AudioGate;
use App\Services\Assessment\AudioUploads;
use App\Services\Assessment\Numbering;
use App\Services\Assessment\Profiles;
use App\Services\LessonAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pengerjaan Assessment oleh siswa (Run 8a: server). Semua aksi: attempt milik siswa, lesson bisa diakses
 * (LessonAccess), dan status `in_progress` untuk aksi tulis. Server penentu waktu, kunci part, dan putar audio.
 *
 * Tampilan dan JS (public/js/assessment-take.js): Run 8b.
 *
 * Endpoint JSON untuk JS (header `Accept: application/json`, `X-CSRF-TOKEN`). Bentuk "state" yang dipakai bersama:
 *   {
 *     "status": "in_progress"|"submitted",
 *     "current_part_id": 12|null,
 *     "part_deadlines": {"12": "2026-12-01T10:30:00+00:00", "13": null},   // kunci ada = part sudah dimasuki; null = tanpa batas
 *     "effective_deadlines": {"12": ISO, "13": null, "14": ISO},   // ujian: + part belum dimasuki, berantai dari deadline
 *                                                                   // part sebelumnya (tanpa jeda); latihan = part_deadlines
 *     "locked_part_ids": [11],
 *     "server_now": "2026-12-01T10:00:00+00:00",
 *     "server_now_ms": 1764583200000
 *   }
 *
 * PATCH answers      body {"answers": {"<item_id>": response|null}}; response: string (fill, choice, match, writing)
 *                    atau array string (multi_pick). Maks 200 butir per request.
 *                    200 {"saved": [ids], "rejected": {}, "server_now": ISO}
 *                    409 {"message", "saved": [ids], "rejected": {"<item_id>": "locked"|"not_entered"|"expired"}, "server_now"}
 *                        (butir lain di request yang sama tetap tersimpan)
 *                    422 {"message", "errors"?}: butir bukan milik assessment ini (tidak ada yang disimpan) atau format salah
 *                    409 {"message", "redirect"}: attempt sudah dikirim
 * POST part.enter    200 state + {"part_id", "deadline": ISO|null}; 409 {"message"} part terkunci; 404 part lain
 * POST part.finish   200 state + {"part_id", "next_part_id": id|null} (part berikut yang belum terkunci)
 * POST audio.start   200 {"url": signed URL, "expires_at": ISO}; 409 {"message": "Audio sudah diputar."} (ujian),
 *                    juga part terkunci/belum dimasuki/lewat waktu; 404 bundle tanpa audio atau bukan milik assessment
 * POST submit        200 {"status": "submitted", "submitted_by", "redirect": URL hasil}; idempoten (kirim ulang = 200 sama).
 *                    Tanpa header JSON: redirect ke hasil.
 * GET  audio.play    file audio (dukung Range), hanya lewat URL bertanda tangan dari audio.start.
 * POST tab_violation (Run 9, hanya bila `tab_detection`; JSON atau form sendBeacon dengan `_token`)
 *                    200 {"tab_violations": n}; 403 deteksi tidak aktif; 409 {"message"} attempt sudah dikirim.
 *                    Throttle 30/menit seperti kuis.
 */
class StudentAssessmentController extends Controller
{
    private const MODULE_LOCKED_MESSAGE = 'Modul ini masih terkunci. Kumpulkan poin yang dibutuhkan untuk membukanya.';

    /** Batas panjang satu jawaban (teks writing). */
    private const MAX_RESPONSE_CHARS = 20000;

    public function start(Assessment $assessment): View|RedirectResponse
    {
        $lesson = $this->authorizeAssessment($assessment);
        if (! LessonAccess::isModuleUnlocked(Auth::user(), $lesson->module)) {
            return redirect()->route('student.courses.show', $lesson->module->course->slug)->with('error', self::MODULE_LOCKED_MESSAGE);
        }

        $assessment->load('parts');
        $attempts = $assessment->attempts()->where('student_id', Auth::id())->latest('id')->get();

        return view('student.assessments.start', [
            'assessment' => $assessment,
            'lesson' => $lesson,
            'profile' => Profiles::find((string) $assessment->profile_key),
            'attempts' => $attempts,
            'ongoing' => $attempts->firstWhere('status', AssessmentAttempt::STATUS_IN_PROGRESS),
            'attemptsLeft' => $assessment->max_attempts ? max(0, $assessment->max_attempts - $attempts->count()) : null,
        ]);
    }

    public function begin(Assessment $assessment): RedirectResponse
    {
        $lesson = $this->authorizeAssessment($assessment);
        if (! LessonAccess::isModuleUnlocked(Auth::user(), $lesson->module)) {
            return redirect()->route('student.courses.show', $lesson->module->course->slug)->with('error', self::MODULE_LOCKED_MESSAGE);
        }

        try {
            $attempt = AttemptService::begin($assessment, Auth::user());
        } catch (AttemptException $e) {
            return redirect()->route('student.assessment.start', $assessment)->with('error', $e->getMessage());
        }

        return redirect()->route('student.assessment.take', $attempt);
    }

    public function take(AssessmentAttempt $attempt): View|RedirectResponse
    {
        $assessment = $this->authorizeAttempt($attempt);

        if ($attempt->status !== AssessmentAttempt::STATUS_IN_PROGRESS) {
            return redirect()->route('student.assessment.result', $attempt);
        }

        return view('student.assessments.take', [
            'attempt' => $attempt,
            'assessment' => $assessment,
            'payload' => $this->takePayload($attempt, $assessment),
        ]);
    }

    public function saveAnswers(Request $request, AssessmentAttempt $attempt): JsonResponse
    {
        $this->authorizeAttempt($attempt);

        $data = $request->validate([
            'answers' => ['required', 'array', 'max:200'],
            'answers.*' => ['nullable', function (string $attribute, mixed $value, \Closure $fail) {
                if (! $this->validResponse($value)) {
                    $fail('Format jawaban tidak valid.');
                }
            }],
        ]);

        try {
            $result = AttemptService::saveAnswers($attempt, $data['answers']);
        } catch (AttemptException $e) {
            return $this->jsonError($e, $attempt);
        }

        $body = [
            'saved' => $result['saved'],
            'rejected' => (object) $result['rejected'],
            'server_now' => now()->utc()->toIso8601String(),
        ];

        if ($result['rejected'] !== []) {
            return response()->json(['message' => 'Sebagian jawaban tidak disimpan karena part sudah ditutup atau waktunya habis.'] + $body, 409);
        }

        return response()->json($body);
    }

    public function enterPart(AssessmentAttempt $attempt, AssessmentPart $part): JsonResponse
    {
        $this->authorizeAttempt($attempt);

        try {
            $attempt = AttemptService::enterPart($attempt, $part);
        } catch (AttemptException $e) {
            return $this->jsonError($e, $attempt);
        }

        return response()->json($this->state($attempt) + [
            'part_id' => $part->id,
            'deadline' => ($attempt->part_deadlines ?? [])[$part->id] ?? null,
        ]);
    }

    public function finishPart(AssessmentAttempt $attempt, AssessmentPart $part): JsonResponse
    {
        $this->authorizeAttempt($attempt);

        try {
            $attempt = AttemptService::finishPart($attempt, $part);
        } catch (AttemptException $e) {
            return $this->jsonError($e, $attempt);
        }

        $lockedIds = AttemptService::lockedIds($attempt);
        $next = $attempt->assessment->parts
            ->first(fn (AssessmentPart $p) => $p->position > $part->position && ! in_array($p->id, $lockedIds, true));

        return response()->json($this->state($attempt) + [
            'part_id' => $part->id,
            'next_part_id' => $next?->id,
        ]);
    }

    public function startAudio(AssessmentAttempt $attempt, AssessmentBundle $bundle): JsonResponse
    {
        $this->authorizeAttempt($attempt);

        try {
            return response()->json(AudioGate::start($attempt, $bundle));
        } catch (AttemptException $e) {
            return $this->jsonError($e, $attempt);
        }
    }

    /**
     * File audio bundle (route bertanda tangan). Range ditangani BinaryFileResponse.
     */
    public function playAudio(AssessmentAttempt $attempt, AssessmentBundle $bundle): BinaryFileResponse
    {
        $this->authorizeAttempt($attempt);
        abort_unless($attempt->status === AssessmentAttempt::STATUS_IN_PROGRESS, 403);
        abort_unless(AudioGate::canStream($attempt, $bundle), 404);

        $disk = Storage::disk(AudioUploads::DISK);
        abort_unless($disk->exists($bundle->audio_path), 404);

        $mime = str_ends_with(strtolower($bundle->audio_path), '.m4a') ? 'audio/mp4' : 'audio/mpeg';
        $response = response()->file($disk->path($bundle->audio_path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
        // BinaryFileResponse bawaannya "public"; audio ujian tidak boleh disimpan cache bersama.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function submit(Request $request, AssessmentAttempt $attempt): JsonResponse|RedirectResponse
    {
        $this->authorizeAttempt($attempt);

        [$attempt] = AttemptService::submit($attempt, AssessmentAttempt::SUBMITTED_BY_STUDENT);
        $redirect = route('student.assessment.result', $attempt);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => $attempt->status,
                'submitted_by' => $attempt->submitted_by,
                'redirect' => $redirect,
            ]);
        }

        return redirect($redirect);
    }

    /**
     * Pindah tab (Run 9, pola logTabViolation kuis tanpa kamera dan tanpa batas blokir): hanya menambah
     * `tab_violations`. Increment dengan syarat status di query, jadi attempt yang baru dikirim tidak berubah.
     */
    public function logTabViolation(AssessmentAttempt $attempt): JsonResponse
    {
        $assessment = $this->authorizeAttempt($attempt);
        abort_unless($assessment->tab_detection, 403, 'Deteksi pindah tab tidak aktif.');

        $updated = AssessmentAttempt::whereKey($attempt->getKey())
            ->where('status', AssessmentAttempt::STATUS_IN_PROGRESS)
            ->increment('tab_violations');

        if ($updated === 0) {
            return response()->json(['message' => 'Assessment ini sudah dikirim.'], 409);
        }

        return response()->json(['tab_violations' => (int) $attempt->fresh()->tab_violations]);
    }

    public function result(AssessmentAttempt $attempt): View|RedirectResponse
    {
        $assessment = $this->authorizeAttempt($attempt);

        if ($attempt->status === AssessmentAttempt::STATUS_IN_PROGRESS) {
            return redirect()->route('student.assessment.take', $attempt);
        }

        return view('student.assessments.result', [
            'attempt' => $attempt,
            'assessment' => $assessment,
            'result' => $this->resultData($attempt, $assessment),
        ]);
    }

    /**
     * Data halaman pengerjaan untuk JS 8b. Tanpa kunci jawaban (`answer`) dan pembahasan; hanya `choose`
     * (multi_pick) dan `max_words` (fill) yang diambil dari `answer` karena tampil di soal.
     *
     * @return array<string, mixed>
     */
    private function takePayload(AssessmentAttempt $attempt, Assessment $assessment): array
    {
        $assessment->loadMissing('parts.bundles.items');
        $numbers = Numbering::forAssessment($assessment);
        $responses = $attempt->answers()->pluck('response', 'item_id');
        $played = $assessment->kind === Assessment::KIND_EXAM
            ? AssessmentAudioPlay::where('attempt_id', $attempt->id)->pluck('bundle_id')->all()
            : [];
        $seen = [];

        $parts = $assessment->parts->map(function (AssessmentPart $part) use ($attempt, $numbers, $played, &$seen) {
            $bundles = $part->bundles->map(function (AssessmentBundle $bundle) use ($attempt, $numbers, $played, &$seen) {
                $items = [];
                foreach ($bundle->items as $item) {
                    if (isset($seen[$item->id])) {
                        continue;
                    }
                    $seen[$item->id] = true;
                    $items[] = $this->itemPayload($item, $bundle, $numbers[$item->id] ?? null);
                }

                return [
                    'id' => $bundle->id,
                    'title' => $bundle->title,
                    'instructions' => $bundle->instructions,
                    'stimulus_type' => $bundle->stimulus_type,
                    'passage' => $bundle->passage,
                    'image_url' => $bundle->image_path ? Storage::disk('public')->url($bundle->image_path) : null,
                    'has_audio' => (bool) $bundle->audio_path,
                    'audio_start_url' => $bundle->audio_path ? route('student.assessment.audio.start', [$attempt, $bundle]) : null,
                    'audio_played' => in_array($bundle->id, $played),
                    'pool' => $bundle->pool,
                    'settings' => array_intersect_key((array) ($bundle->settings ?? []), array_flip([
                        'options_reusable', 'max_words', 'answer_format', 'options_audio_only', 'preset', 'task_kind', 'min_words',
                    ])),
                    'items' => $items,
                ];
            })->values()->all();

            return [
                'id' => $part->id,
                'section' => $part->section,
                'title' => $part->title,
                'position' => $part->position,
                'time_limit_minutes' => $part->time_limit_minutes,
                'enter_url' => route('student.assessment.part.enter', [$attempt, $part->id]),
                'finish_url' => route('student.assessment.part.finish', [$attempt, $part->id]),
                'bundles' => $bundles,
            ];
        })->values()->all();

        return [
            'attempt_id' => $attempt->getRouteKey(),
            'kind' => $assessment->kind,
            'answers_url' => route('student.assessment.answers', $attempt),
            'submit_url' => route('student.assessment.submit', $attempt),
            'result_url' => route('student.assessment.result', $attempt),
            'tab_violation_url' => $assessment->tab_detection ? route('student.assessment.tab_violation', $attempt) : null,
            'state' => $this->state($attempt),
            'responses' => (object) $responses->all(),
            'parts' => $parts,
        ];
    }

    /**
     * @param  array{0: int, 1: int}|null  $number
     * @return array<string, mixed>
     */
    private function itemPayload(AssessmentItem $item, AssessmentBundle $bundle, ?array $number): array
    {
        $answer = (array) ($item->answer ?? []);

        return [
            'id' => $item->id,
            'number' => $number,
            'mechanism' => $item->mechanism,
            'prompt' => $item->prompt,
            'options' => in_array($item->mechanism, [AssessmentItem::MECHANISM_CHOICE, AssessmentItem::MECHANISM_MULTI_PICK], true) ? $item->options : null,
            'choose' => $item->mechanism === AssessmentItem::MECHANISM_MULTI_PICK ? (int) ($answer['choose'] ?? 1) : null,
            'max_words' => $item->mechanism === AssessmentItem::MECHANISM_FILL
                ? ($answer['max_words'] ?? ($bundle->settings['max_words'] ?? null))
                : null,
        ];
    }

    /**
     * Data hasil: skor mentah per section, perkiraan, dan per nomor soal benar/salah.
     * Kunci dan pembahasan hanya bila `reveal_answers`.
     *
     * @return array<string, mixed>
     */
    private function resultData(AssessmentAttempt $attempt, Assessment $assessment): array
    {
        $reveal = (bool) $assessment->reveal_answers;
        $numbers = Numbering::forAssessment($assessment);
        $placement = AttemptService::itemPlacement($assessment);
        $answers = $attempt->answers()->get()->keyBy('item_id');

        $items = [];
        foreach ($placement as $itemId => [$item, $part]) {
            $answer = $answers->get($itemId);
            $row = [
                'item_id' => $itemId,
                'number' => $numbers[$itemId] ?? null,
                'section' => $part->section,
                'mechanism' => $item->mechanism,
                'response' => $answer?->response,
                'points' => $answer?->points_awarded === null ? null : (float) $answer->points_awarded,
                'max_points' => (float) ($answer?->max_points ?? $item->points),
                'is_correct' => $answer?->is_correct,
            ];
            if ($reveal) {
                $row['answer'] = $item->answer;
                $row['explanation'] = $item->explanation;
            }
            $items[] = $row;
        }

        return [
            'raw_scores' => $attempt->raw_scores,
            'estimated' => $attempt->estimated,
            'total_points' => $attempt->total_points === null ? null : (float) $attempt->total_points,
            'max_points' => $attempt->max_points === null ? null : (float) $attempt->max_points,
            'writing_status' => $attempt->writing_status,
            'reveal_answers' => $reveal,
            'items' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function state(AssessmentAttempt $attempt): array
    {
        return [
            'status' => $attempt->status,
            'current_part_id' => $attempt->current_part_id ? (int) $attempt->current_part_id : null,
            'part_deadlines' => (object) ($attempt->part_deadlines ?? []),
            'effective_deadlines' => (object) AttemptService::effectiveDeadlines($attempt),
            'locked_part_ids' => AttemptService::lockedIds($attempt),
            'server_now' => now()->utc()->toIso8601String(),
            'server_now_ms' => now()->getTimestampMs(),
        ];
    }

    private function jsonError(AttemptException $e, AssessmentAttempt $attempt): JsonResponse
    {
        $body = ['message' => $e->getMessage()];
        if ($attempt->fresh()?->status === AssessmentAttempt::STATUS_SUBMITTED) {
            $body['redirect'] = route('student.assessment.result', $attempt);
        }

        return response()->json($body, $e->status);
    }

    private function validResponse(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_string($value)) {
            return mb_strlen($value) <= self::MAX_RESPONSE_CHARS;
        }
        if (is_array($value)) {
            return array_is_list($value) && count($value) <= 26
                && collect($value)->every(fn ($v) => is_string($v) && mb_strlen($v) <= 255);
        }

        return false;
    }

    /**
     * Lesson Assessment yang boleh dibuka user ini (terdaftar atau pengelola kursus).
     */
    private function authorizeAssessment(Assessment $assessment): Lesson
    {
        $lesson = $assessment->lesson;
        $course = $lesson?->module?->course;
        abort_if($course === null, 404);
        abort_unless(LessonAccess::canViewCourse(Auth::user(), $course), 403, 'Anda tidak terdaftar di kursus ini.');

        return $lesson;
    }

    /**
     * Attempt milik siswa ini dan lesson-nya masih bisa diakses.
     */
    private function authorizeAttempt(AssessmentAttempt $attempt): Assessment
    {
        abort_unless((int) $attempt->student_id === (int) Auth::id(), 403);

        $assessment = $attempt->assessment;
        $lesson = $assessment?->lesson;
        abort_if($lesson?->module?->course === null, 404);
        abort_unless(LessonAccess::canAccessLesson(Auth::user(), $lesson), 403);

        return $assessment;
    }
}
