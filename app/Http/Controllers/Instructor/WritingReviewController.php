<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Jobs\EvaluateWriting;
use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentItem;
use App\Models\WritingEvaluation;
use App\Services\Writing\AttemptWritingUpdater;
use App\Services\Writing\BandCalculator;
use App\Services\Writing\CorrectionHighlighter;
use App\Services\Writing\EvaluationResolver;
use App\Services\Writing\Rubrics;
use App\Services\Writing\RuleChecker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Layar Koreksi Writing untuk instructor pemilik kursus:
 * daftar jawaban writing per assessment (filter status), layar koreksi dua kolom,
 * setujui nilai instructor (nilai AI tetap disimpan), jalur manual tanpa AI, dan nilai ulang AI.
 */
class WritingReviewController extends Controller
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Menunggu AI',
        self::STATUS_READY => 'Siap dicek',
        self::STATUS_FAILED => 'Gagal AI',
        self::STATUS_APPROVED => 'Disetujui',
    ];

    public function index(Request $request, Assessment $assessment): View
    {
        $this->authorizeAssessment($assessment);
        $assessment->loadMissing('lesson.module.course');

        $status = (string) $request->query('status', '');
        if (! array_key_exists($status, self::STATUS_LABELS)) {
            $status = '';
        }

        $base = $this->baseWritingQuery($assessment);
        $counts = [
            'all' => (clone $base)->count(),
            self::STATUS_PENDING => $this->applyStatusFilter(clone $base, self::STATUS_PENDING)->count(),
            self::STATUS_READY => $this->applyStatusFilter(clone $base, self::STATUS_READY)->count(),
            self::STATUS_FAILED => $this->applyStatusFilter(clone $base, self::STATUS_FAILED)->count(),
            self::STATUS_APPROVED => $this->applyStatusFilter(clone $base, self::STATUS_APPROVED)->count(),
        ];

        $query = clone $base;
        if ($status !== '') {
            $this->applyStatusFilter($query, $status);
        }

        $answers = $query
            ->with([
                'attempt.student:id,name,email',
                'item.bundle:id,title,catalog_key,exam,settings',
                'writingEvaluations',
            ])
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $rowSummaries = [];
        foreach ($answers as $answer) {
            $evals = $answer->writingEvaluations;
            $rowStatus = self::resolveAnswerStatus($evals);
            $set = EvaluationResolver::latestSet($evals);
            $refEval = $set['reference'];
            $instEval = $set['instructor'];

            $rowSummaries[$answer->id] = [
                'status' => $rowStatus,
                'status_label' => self::STATUS_LABELS[$rowStatus] ?? $rowStatus,
                'badge_class' => match ($rowStatus) {
                    self::STATUS_APPROVED => 'badge-success',
                    self::STATUS_READY => 'badge-primary',
                    self::STATUS_FAILED => 'badge-danger',
                    default => 'badge-warning',
                },
                'ref_score' => $refEval?->task_score !== null
                    ? number_format((float) $refEval->task_score, 1, '.', '')
                    : null,
                'ref_is_rule' => $refEval?->source === WritingEvaluation::SOURCE_RULE,
                'is_failed' => $rowStatus === self::STATUS_FAILED,
                'instructor_score' => $instEval?->task_score !== null
                    ? number_format((float) $instEval->task_score, 1, '.', '')
                    : null,
                'action_label' => $rowStatus === self::STATUS_APPROVED ? 'Lihat / Ubah' : 'Koreksi',
            ];
        }

        $waitingCount = $counts[self::STATUS_PENDING]
            + $counts[self::STATUS_READY]
            + $counts[self::STATUS_FAILED];

        return view('instructor.assessments.writing.index', [
            'assessment' => $assessment,
            'answers' => $answers,
            'rowSummaries' => $rowSummaries,
            'status' => $status,
            'counts' => $counts,
            'waitingCount' => $waitingCount,
            'statusLabels' => self::STATUS_LABELS,
        ]);
    }

    public function show(Assessment $assessment, AssessmentAnswer $answer): View
    {
        $this->authorizeAnswer($assessment, $answer);
        $assessment->loadMissing('lesson.module.course');
        $answer->load(['attempt.student:id,name,email', 'item.bundle', 'writingEvaluations.approvedBy:id,name']);

        $bundle = $answer->item->bundle;
        $rubricKey = Rubrics::resolveKeyForBundle($bundle);
        $rubric = Rubrics::get($rubricKey);
        $evals = $answer->writingEvaluations;
        $set = EvaluationResolver::latestSet($evals);
        $instructorEval = $set['instructor'];
        $aiEval = $set['ai'];
        $aiDoneEval = $set['ai_done'];
        $ruleEval = $set['rule'];
        $referenceEval = $set['reference'];

        $essay = is_string($answer->response) ? $answer->response : '';
        $wordCount = EvaluationResolver::wordCount($evals, $essay);
        $minWords = isset($bundle->settings['min_words']) && is_numeric($bundle->settings['min_words'])
            ? (int) $bundle->settings['min_words']
            : null;

        $corrections = EvaluationResolver::corrections($instructorEval, $aiDoneEval);

        $highlightedEssay = CorrectionHighlighter::highlight($essay, $corrections);

        $defaultCriteria = $instructorEval?->criteria ?? $referenceEval?->criteria ?? [];
        $selectedCriteria = [];
        foreach (array_keys($rubric['criteria']) as $code) {
            $oldVal = old("criteria.{$code}");
            if ($oldVal !== null && $oldVal !== '') {
                $selectedCriteria[$code] = (int) $oldVal;
            } elseif (isset($defaultCriteria[$code]) && is_numeric($defaultCriteria[$code])) {
                $selectedCriteria[$code] = (int) $defaultCriteria[$code];
            } else {
                $selectedCriteria[$code] = null;
            }
        }

        $allSelected = ! in_array(null, $selectedCriteria, true);
        $liveScore = $allSelected
            ? BandCalculator::taskScore($rubricKey, $selectedCriteria)
            : null;

        return view('instructor.assessments.writing.show', [
            'assessment' => $assessment,
            'answer' => $answer,
            'bundle' => $bundle,
            'rubricKey' => $rubricKey,
            'rubric' => $rubric,
            'answerStatus' => self::resolveAnswerStatus($evals),
            'statusLabels' => self::STATUS_LABELS,
            'instructorEval' => $instructorEval,
            'aiEval' => $aiEval,
            'aiDoneEval' => $aiDoneEval,
            'ruleEval' => $ruleEval,
            'referenceEval' => $referenceEval,
            'essay' => $essay,
            'highlightedEssay' => $highlightedEssay,
            'corrections' => $corrections,
            'wordCount' => $wordCount,
            'minWords' => $minWords,
            'selectedCriteria' => $selectedCriteria,
            'liveScore' => $liveScore,
            'feedbackText' => (string) old('feedback', $instructorEval?->feedback ?? $referenceEval?->feedback ?? ''),
        ]);
    }

    public function approve(Request $request, Assessment $assessment, AssessmentAnswer $answer): RedirectResponse
    {
        $this->authorizeAnswer($assessment, $answer);
        $answer->load(['item.bundle', 'writingEvaluations']);

        $bundle = $answer->item->bundle;
        $rubricKey = Rubrics::resolveKeyForBundle($bundle);
        $criteriaKeys = Rubrics::criteriaKeys($rubricKey);
        $scale = Rubrics::scale($rubricKey);

        $rules = [
            'criteria' => 'required|array',
            'feedback' => 'nullable|string|max:5000',
        ];
        foreach ($criteriaKeys as $code) {
            $rules["criteria.{$code}"] = ['required', 'integer', "min:{$scale['min']}", "max:{$scale['max']}"];
        }

        $validated = $request->validate($rules);

        $criteria = [];
        foreach ($criteriaKeys as $code) {
            $criteria[$code] = (int) $validated['criteria'][$code];
        }

        $taskScore = BandCalculator::taskScore($rubricKey, $criteria);
        $essay = is_string($answer->response) ? $answer->response : '';
        $evals = $answer->writingEvaluations;
        $existingInstructor = EvaluationResolver::latest($evals, WritingEvaluation::SOURCE_INSTRUCTOR);
        $aiDone = EvaluationResolver::latest($evals, WritingEvaluation::SOURCE_AI, WritingEvaluation::STATUS_DONE);

        $wordCount = EvaluationResolver::wordCount($evals, $essay);
        $corrections = EvaluationResolver::corrections($existingInstructor, $aiDone);

        WritingEvaluation::updateOrCreate(
            [
                'answer_id' => $answer->id,
                'source' => WritingEvaluation::SOURCE_INSTRUCTOR,
            ],
            [
                'status' => WritingEvaluation::STATUS_DONE,
                'provider' => null,
                'model' => null,
                'rubric_version' => Rubrics::version(),
                'prompt_version' => null,
                'criteria' => $criteria,
                'task_score' => $taskScore,
                'feedback' => trim((string) ($validated['feedback'] ?? '')),
                'corrections' => $corrections,
                'word_count' => $wordCount,
                'tries' => 0,
                'error' => null,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ],
        );

        AttemptWritingUpdater::sync($answer->attempt_id);

        return redirect()
            ->route('instructor.assessments.writing.show', [$assessment, $answer])
            ->with('success', 'Nilai Writing disetujui dan disimpan.');
    }

    public function retryAi(Assessment $assessment, AssessmentAnswer $answer): RedirectResponse
    {
        $this->authorizeAnswer($assessment, $answer);

        $hasRuleEval = $answer->writingEvaluations()
            ->where('source', WritingEvaluation::SOURCE_RULE)
            ->where('status', WritingEvaluation::STATUS_DONE)
            ->exists();

        if ($hasRuleEval) {
            return redirect()
                ->route('instructor.assessments.writing.show', [$assessment, $answer])
                ->with('info', 'Jawaban ini dinilai otomatis oleh aturan server dan tidak memerlukan penilaian ulang AI.');
        }

        $essay = is_string($answer->response) ? $answer->response : '';

        WritingEvaluation::updateOrCreate(
            [
                'answer_id' => $answer->id,
                'source' => WritingEvaluation::SOURCE_AI,
            ],
            [
                'status' => WritingEvaluation::STATUS_QUEUED,
                'word_count' => RuleChecker::countWords($essay),
                'tries' => 0,
                'error' => null,
            ],
        );

        AttemptWritingUpdater::sync($answer->attempt_id);
        EvaluateWriting::dispatch($answer->id)->onQueue('ai');

        return redirect()
            ->route('instructor.assessments.writing.show', [$assessment, $answer])
            ->with('info', 'Penilaian ulang AI dijadwalkan.');
    }

    /**
     * Tentukan status koreksi satu jawaban writing dari daftar evaluasinya.
     *
     * @param  Collection<int, WritingEvaluation>  $evals
     */
    public static function resolveAnswerStatus(Collection $evals): string
    {
        if ($evals->contains(fn (WritingEvaluation $e) => $e->source === WritingEvaluation::SOURCE_INSTRUCTOR && $e->status === WritingEvaluation::STATUS_DONE)) {
            return self::STATUS_APPROVED;
        }

        if ($evals->contains(fn (WritingEvaluation $e) => in_array($e->source, [WritingEvaluation::SOURCE_AI, WritingEvaluation::SOURCE_RULE], true) && $e->status === WritingEvaluation::STATUS_DONE)) {
            return self::STATUS_READY;
        }

        if ($evals->contains(fn (WritingEvaluation $e) => $e->source === WritingEvaluation::SOURCE_AI && $e->status === WritingEvaluation::STATUS_FAILED)) {
            return self::STATUS_FAILED;
        }

        return self::STATUS_PENDING;
    }

    /**
     * @return Builder<AssessmentAnswer>
     */
    private function baseWritingQuery(Assessment $assessment): Builder
    {
        return AssessmentAnswer::query()
            ->whereHas('attempt', fn (Builder $q) => $q
                ->where('assessment_id', $assessment->id)
                ->where('status', AssessmentAttempt::STATUS_SUBMITTED))
            ->whereHas('item', fn (Builder $q) => $q->where('mechanism', AssessmentItem::MECHANISM_WRITING));
    }

    /**
     * @param  Builder<AssessmentAnswer>  $query
     * @return Builder<AssessmentAnswer>
     */
    private function applyStatusFilter(Builder $query, string $status): Builder
    {
        $hasInstructorDone = fn (Builder $q) => $q
            ->where('source', WritingEvaluation::SOURCE_INSTRUCTOR)
            ->where('status', WritingEvaluation::STATUS_DONE);

        $hasAiOrRuleDone = fn (Builder $q) => $q
            ->whereIn('source', [WritingEvaluation::SOURCE_AI, WritingEvaluation::SOURCE_RULE])
            ->where('status', WritingEvaluation::STATUS_DONE);

        $hasAiFailed = fn (Builder $q) => $q
            ->where('source', WritingEvaluation::SOURCE_AI)
            ->where('status', WritingEvaluation::STATUS_FAILED);

        return match ($status) {
            self::STATUS_APPROVED => $query->whereHas('writingEvaluations', $hasInstructorDone),
            self::STATUS_READY => $query
                ->whereDoesntHave('writingEvaluations', $hasInstructorDone)
                ->whereHas('writingEvaluations', $hasAiOrRuleDone),
            self::STATUS_FAILED => $query
                ->whereDoesntHave('writingEvaluations', $hasInstructorDone)
                ->whereDoesntHave('writingEvaluations', $hasAiOrRuleDone)
                ->whereHas('writingEvaluations', $hasAiFailed),
            self::STATUS_PENDING => $query
                ->whereDoesntHave('writingEvaluations', $hasInstructorDone)
                ->whereDoesntHave('writingEvaluations', $hasAiOrRuleDone)
                ->whereDoesntHave('writingEvaluations', $hasAiFailed),
            default => $query,
        };
    }

    private function authorizeAssessment(Assessment $assessment): void
    {
        $course = $assessment->lesson?->module?->course;
        abort_if($course === null, 404);
        Gate::authorize('manage', $course);
    }

    private function authorizeAnswer(Assessment $assessment, AssessmentAnswer $answer): void
    {
        $this->authorizeAssessment($assessment);
        $answer->loadMissing(['attempt', 'item.bundle']);

        abort_unless(
            $answer->attempt !== null
                && $answer->attempt->assessment_id === $assessment->id
                && $answer->attempt->status === AssessmentAttempt::STATUS_SUBMITTED
                && $answer->item !== null
                && $answer->item->bundle !== null
                && $answer->item->mechanism === AssessmentItem::MECHANISM_WRITING,
            404
        );
    }
}
