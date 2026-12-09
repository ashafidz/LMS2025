<?php

namespace App\Http\Controllers\Instructor;

use App\Exports\AssessmentResultsExport;
use App\Http\Controllers\Controller;
use App\Jobs\RegradeAssessmentAttempts;
use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentItem;
use App\Services\Assessment\AnswerNormalizer;
use App\Services\Assessment\AssessmentResultService;
use App\Services\Assessment\AttemptScoreRecalculator;
use App\Services\Assessment\AttemptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Hasil Assessment untuk instructor pemilik kursus:
 * rekap per siswa (attempt terbaik/terakhir), detail attempt per nomor soal,
 * koreksi butir isian (terima untuk siswa ini saja atau tambah sebagai kunci baru + nilai ulang),
 * dan ekspor Excel.
 */
class AssessmentResultController extends Controller
{
    public const MODE_BEST = AssessmentResultService::MODE_BEST;

    public const MODE_LATEST = AssessmentResultService::MODE_LATEST;

    public const WRITING_STATUS_LABELS = AssessmentResultService::WRITING_STATUS_LABELS;

    public function __construct(
        private readonly AssessmentResultService $results,
    ) {}

    public function index(Request $request, Assessment $assessment): View
    {
        $this->authorizeAssessment($assessment);
        $assessment->loadMissing(['lesson.module.course', 'parts.bundles.items']);

        $mode = AssessmentResultService::resolveMode($request->query('mode'));
        $recap = $this->results->buildRecap($assessment, $mode);

        return view('instructor.assessments.results.index', [
            'assessment' => $assessment,
            'mode' => $mode,
            'sections' => $recap['sections'],
            'rows' => $recap['rows'],
            'hasWriting' => $recap['has_writing'],
            'writingLabels' => AssessmentResultService::WRITING_STATUS_LABELS,
            'estimateLabel' => $this->results->estimateLabel($assessment),
        ]);
    }

    public function export(Request $request, Assessment $assessment): BinaryFileResponse
    {
        $this->authorizeAssessment($assessment);
        $assessment->loadMissing(['lesson.module.course', 'parts.bundles.items']);

        $mode = AssessmentResultService::resolveMode($request->query('mode'));
        $export = $this->results->buildExportData($assessment, $mode);
        $filename = 'hasil-assessment-'.$assessment->getRouteKey().'.xlsx';

        return Excel::download(new AssessmentResultsExport($export['headings'], $export['rows']), $filename);
    }

    public function show(Assessment $assessment, AssessmentAttempt $attempt): View
    {
        $this->authorizeAttempt($assessment, $attempt);
        $assessment->loadMissing(['lesson.module.course', 'parts.bundles.items']);
        $attempt->load(['student:id,name,email', 'answers']);

        $detail = $this->results->buildAttemptDetail($assessment, $attempt);

        $studentAttempts = AssessmentAttempt::query()
            ->where('assessment_id', $assessment->id)
            ->where('student_id', $attempt->student_id)
            ->where('status', AssessmentAttempt::STATUS_SUBMITTED)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();

        return view('instructor.assessments.results.show', [
            'assessment' => $assessment,
            'attempt' => $attempt,
            'sections' => $detail['sections'],
            'items' => $detail['items'],
            'studentAttempts' => $studentAttempts,
            'writingLabels' => AssessmentResultService::WRITING_STATUS_LABELS,
            'estimateLabel' => $this->results->estimateLabel($assessment),
        ]);
    }

    public function acceptFillAnswer(
        Request $request,
        Assessment $assessment,
        AssessmentAttempt $attempt,
        AssessmentAnswer $answer,
    ): RedirectResponse {
        $this->authorizeAttempt($assessment, $attempt);
        $assessment->loadMissing('parts.bundles.items');

        abort_unless($answer->attempt_id === $attempt->id, 404);

        $item = $answer->item;
        $placement = AttemptService::itemPlacement($assessment);

        abort_unless(
            $item !== null
                && isset($placement[$item->id])
                && $item->mechanism === AssessmentItem::MECHANISM_FILL,
            404
        );

        $validated = $request->validate([
            'scope' => ['required', 'in:student,key'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $responseText = is_string($answer->response) ? trim($answer->response) : '';
        if (AnswerNormalizer::normalize($responseText) === '') {
            return redirect()
                ->route('instructor.assessments.results.show', [$assessment, $attempt])
                ->withErrors(['response' => 'Jawaban siswa kosong sehingga tidak bisa diterima.']);
        }

        if ($validated['scope'] === 'student') {
            $maxPoints = (float) $answer->max_points > 0
                ? (float) $answer->max_points
                : ((float) $item->points > 0 ? (float) $item->points : 1.0);
            $note = isset($validated['note']) && trim((string) $validated['note']) !== ''
                ? trim((string) $validated['note'])
                : null;

            $answer->update([
                'override_points' => $maxPoints,
                'override_by' => Auth::id(),
                'override_note' => $note,
            ]);

            AttemptScoreRecalculator::recalculateAttempt($attempt, $assessment);

            return redirect()
                ->route('instructor.assessments.results.show', [$assessment, $attempt])
                ->with('success', 'Jawaban siswa diterima untuk attempt ini dan skor telah dihitung ulang.');
        }

        // Scope 'key': tambah ke answer.keys item (bundle boleh diubah walau terkunci, hanya kunci isian)
        // lalu nilai ulang semua attempt assessment ini via job sinkron per 200 baris.
        $itemAnswer = is_array($item->answer) ? $item->answer : [];
        $bundle = $item->bundle;
        $maxWords = $itemAnswer['max_words'] ?? ($bundle?->settings['max_words'] ?? null);

        if ($maxWords !== null && AnswerNormalizer::wordCount($responseText) > (int) $maxWords) {
            return redirect()
                ->route('instructor.assessments.results.show', [$assessment, $attempt])
                ->withErrors([
                    'scope' => 'Jawaban melebihi batas '.$maxWords.' kata sehingga tidak bisa dijadikan kunci otomatis. Gunakan opsi "Untuk siswa ini saja".',
                ]);
        }

        $existingKeys = array_values(array_filter((array) ($itemAnswer['keys'] ?? []), 'is_string'));
        $normalizedExisting = array_map(fn (string $k) => AnswerNormalizer::normalize($k), $existingKeys);
        $normalizedCandidate = AnswerNormalizer::normalize($responseText);

        if (! in_array($normalizedCandidate, $normalizedExisting, true)) {
            $existingKeys[] = $responseText;
            $itemAnswer['keys'] = $existingKeys;
            $item->update(['answer' => $itemAnswer]);
        }

        RegradeAssessmentAttempts::dispatchSync($assessment->id, $item->id);

        return redirect()
            ->route('instructor.assessments.results.show', [$assessment, $attempt])
            ->with('success', 'Kunci jawaban baru ditambahkan dan semua attempt assessment ini telah dinilai ulang.');
    }

    private function authorizeAssessment(Assessment $assessment): void
    {
        $course = $assessment->lesson?->module?->course;
        abort_if($course === null, 404);
        Gate::authorize('manage', $course);
    }

    private function authorizeAttempt(Assessment $assessment, AssessmentAttempt $attempt): void
    {
        $this->authorizeAssessment($assessment);

        abort_unless(
            $attempt->assessment_id === $assessment->id
                && $attempt->status === AssessmentAttempt::STATUS_SUBMITTED,
            404
        );
    }
}
