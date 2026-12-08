<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\QuestionTopic;
use App\Support\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Topik Bank Soal Assessment. Topik pribadi milik instruktur, tidak ditautkan ke kursus,
 * dan terpisah dari Bank Soal Kuis (kolom question_topics.bank).
 */
class AssessmentBankController extends Controller
{
    public function index(): View
    {
        $query = Auth::user()->questionTopics()
            ->assessmentBank()
            ->withCount('bundles')
            ->withExists(['bundles as is_locked' => fn ($q) => $q->whereHas('activeParts')]);

        ListQuery::applySearch($query, ['name', 'description']);
        $topics = $query->latest()->paginate(ListQuery::perPage())->withQueryString();

        return view('instructor.assessment_bank.topics.index', compact('topics'));
    }

    public function create(): View
    {
        return view('instructor.assessment_bank.topics.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateTopic($request);

        Auth::user()->questionTopics()->create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'available_for_all_courses' => false,
            'bank' => QuestionTopic::BANK_ASSESSMENT,
        ]);

        return redirect()->route('instructor.assessment-bank.topics.index')
            ->with('success', 'Topik assessment berhasil dibuat.');
    }

    public function edit(QuestionTopic $topic): View
    {
        $this->authorizeTopic($topic);

        return view('instructor.assessment_bank.topics.edit', compact('topic'));
    }

    public function update(Request $request, QuestionTopic $topic): RedirectResponse
    {
        $this->authorizeTopic($topic);

        $validated = $this->validateTopic($request);

        $topic->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
        ]);

        return redirect()->route('instructor.assessment-bank.topics.index')
            ->with('success', 'Topik assessment berhasil diperbarui.');
    }

    public function destroy(QuestionTopic $topic): RedirectResponse
    {
        $this->authorizeTopic($topic);

        if ($topic->bundles()->whereHas('activeParts')->exists()) {
            return redirect()->route('instructor.assessment-bank.topics.index')
                ->with('error', 'Topik ini tidak bisa dihapus karena soalnya dipakai di assessment yang aktif.');
        }

        $topic->delete();

        return redirect()->route('instructor.assessment-bank.topics.index')
            ->with('success', 'Topik assessment berhasil dihapus.');
    }

    private function authorizeTopic(QuestionTopic $topic): void
    {
        abort_unless($topic->instructor_id === Auth::id(), 403);
        abort_unless($topic->isAssessmentBank(), 404);
    }

    private function validateTopic(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
        ]);
    }
}
