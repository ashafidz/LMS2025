<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Jobs\OptimizeUploadedPdf;
use App\Models\Assessment;
use App\Models\Lesson;
use App\Models\LessonArticle;
use App\Models\LessonAssignment;
// Diperbarui: Menggunakan LessonDocument
use App\Models\LessonDocument;
use App\Models\LessonLinkCollection;
use App\Models\LessonVideo;
use App\Models\Module;
use App\Models\Quiz;
use App\Services\Assessment\Profiles;
use App\Services\CourseMediaCleanupService;
use App\Services\PointLedger;
use App\Support\HtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LessonController extends Controller
{
    /**
     * Menampilkan daftar pelajaran untuk modul tertentu.
     */
    public function index(Module $module)
    {
        Gate::authorize('manage', $module->course);

        $lessons = $module->lessons()->orderBy('order')->get();
        $is_preview = false;

        return view('instructor.lessons.index', compact('module', 'lessons', 'is_preview'));
    }

    /**
     * Menampilkan form pembuatan yang sesuai berdasarkan tipe pelajaran.
     */
    public function create(Request $request, Module $module)
    {
        Gate::authorize('manage', $module->course);

        $type = $request->query('type');
        // Diperbarui: Mengganti 'powerpoint' menjadi 'document'
        $validTypes = ['article', 'video', 'quiz', 'assessment', 'assignment', 'document', 'link', 'lessonpoin', 'polling', 'wordcloud'];

        if (! in_array($type, $validTypes)) {
            abort(404, 'Tipe pelajaran tidak valid.');
        }

        $viewName = "instructor.lessons.create-{$type}";
        $data = compact('module');
        if ($type === 'assessment') {
            $data['assessmentForm'] = $this->assessmentFormData(null);
        }

        return view($viewName, $data);
    }

    /**
     * Menyimpan pelajaran baru ke database.
     */
    public function store(Request $request, Module $module)
    {
        Gate::authorize('manage', $module->course);

        $request->validate([
            'title' => 'required|string|max:255',
            // Diperbarui: Mengganti 'powerpoint' menjadi 'document'
            'lesson_type' => 'required|in:article,video,quiz,assessment,assignment,document,link,lessonpoin,polling,wordcloud',
        ]);

        $lessonType = $request->input('lesson_type');
        $documentFile = null;
        $documentDedupKey = null;

        if ($lessonType === 'document') {
            $validatedDocument = $request->validate([
                'document_file' => 'required|file|mimes:pdf|max:20480',
            ]);
            $documentFile = $validatedDocument['document_file'];
            $documentHash = hash_file('sha1', $documentFile->getRealPath());
            $titleHash = md5($request->input('title'));
            $documentDedupKey = 'lesson_document:'.Auth::id().':'.$module->id.':'.$documentHash.':'.$titleHash;

            if (! Cache::add($documentDedupKey, true, now()->addSeconds(30))) {
                return redirect()
                    ->route('instructor.modules.lessons.index', $module)
                    ->with('warning', 'Pelajaran sedang diproses atau sudah dibuat. Silakan cek daftar pelajaran.');
            }
        }

        $lessonable = null;
        $warning = null;
        try {
            DB::transaction(function () use ($request, $module, $lessonType, $documentFile, &$lessonable, &$warning) {
                switch ($lessonType) {
                    case 'article':
                        $validated = $request->validate(['content' => 'required|string']);
                        $validated['content'] = HtmlSanitizer::clean($validated['content']);
                        $lessonable = LessonArticle::create($validated);
                        break;

                    case 'video':
                        $validated = $request->validate([
                            'source_type' => 'required|in:upload,youtube',
                            'video_file' => 'required_if:source_type,upload|file|mimes:mp4,mov,avi,wmv|max:102400',
                            'video_path' => 'required_if:source_type,youtube|url',
                        ]);
                        $sourceType = $validated['source_type'];
                        $path = ($sourceType === 'upload') ? $validated['video_file']->store('lesson_videos', 'public') : $validated['video_path'];
                        $lessonable = LessonVideo::create(['source_type' => $sourceType, 'video_path' => $path]);
                        break;

                    case 'quiz':
                        $validated = $request->validate([
                            'quiz_title' => 'required|string|max:255',
                            'quiz_description' => 'nullable|string',
                            'pass_mark' => 'required|integer|min:0|max:100',
                            'time_limit' => 'nullable|integer|min:1',
                            'allow_exceed_time_limit' => 'required|boolean',
                            'reveal_answers' => 'required|boolean',
                            'max_attempts' => 'nullable|integer|min:1',
                            'available_from' => 'nullable|date', // Tambahkan validasi
                            'available_to' => 'nullable|date|after_or_equal:available_from', // Tambahkan validasi
                        ]);

                        // --- LOGIKA BARU DITAMBAHKAN DI SINI ---
                        if (! empty($validated['available_from'])) {
                            // 1. Ambil timezone instruktur (dari data user yang login)
                            $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');

                            // 2. Konversi waktu ke timezone instruktur
                            $availableFrom = Carbon::parse($validated['available_from'], $instructorTimezone)->utc();

                            // 3. Simpan waktu yang telah dikonversi
                            $validated['available_from'] = $availableFrom;
                        }

                        if (! empty($validated['available_to'])) {
                            // 1. Ambil timezone instruktur (dari data user yang login)
                            $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');

                            $availableTo = Carbon::parse($validated['available_to'], $instructorTimezone)->utc();
                            $validated['available_to'] = $availableTo;
                        }
                        // --- LOGIKA BARU DITAMBAHKAN DI SINI ---

                        $lessonable = Quiz::create([
                            'title' => $validated['quiz_title'],
                            'description' => $validated['quiz_description'],
                            'pass_mark' => $validated['pass_mark'],
                            'time_limit' => $validated['time_limit'],
                            'allow_exceed_time_limit' => $validated['allow_exceed_time_limit'],
                            'reveal_answers' => $validated['reveal_answers'],
                            'max_attempts' => $validated['max_attempts'],
                            'available_from' => $validated['available_from'], // Tambahkan validasi
                            'available_to' => $validated['available_to'], // Tambahkan validasi

                        ]);
                        break;

                    case 'assessment':
                        $lessonable = Assessment::create(
                            ['title' => $request->input('title')] + $this->assessmentAttributes($request)
                        );
                        Profiles::makeParts($lessonable, $this->placementPartMinutes($request));
                        $warning = $lessonable->placementDurationWarning();
                        break;

                    case 'assignment':
                        $validated = $request->validate(['instructions' => 'required|string', 'due_date' => 'nullable|date', 'pass_mark' => 'required|integer|min:0|max:100']);

                        // --- LOGIKA BARU DITAMBAHKAN DI SINI ---
                        if (! empty($validated['due_date'])) {
                            // 1. Ambil timezone instruktur (dari data user yang login)
                            $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');

                            // 2. Parse input sebagai waktu lokal, lalu konversi ke UTC untuk disimpan
                            $validated['due_date'] = Carbon::parse($validated['due_date'], $instructorTimezone)->utc();
                        }
                        // --- AKHIR LOGIKA BARU ---

                        $lessonable = LessonAssignment::create($validated);
                        break;

                    case 'document': // Diperbarui dari 'powerpoint'
                        $path = $documentFile->store('lesson_documents', 'local'); // Disk privat, dibuka lewat FileDownloadController
                        $lessonable = LessonDocument::create(['file_path' => $path]);
                        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf') {
                            try {
                                OptimizeUploadedPdf::dispatch('local', $path)->afterCommit();
                            } catch (\Throwable $e) {
                                Log::warning('Gagal mengantrekan optimasi PDF dokumen materi.', [
                                    'path' => $path,
                                    'message' => $e->getMessage(),
                                ]);
                            }
                        }
                        break;

                    case 'link':
                        $validated = $request->validate([
                            'links' => 'required|array|min:1',
                            'links.*.title' => 'required|string|max:255',
                            'links.*.url' => 'required|url',
                        ]);
                        $lessonable = LessonLinkCollection::create(['links' => $validated['links']]);
                        break;
                    case 'lessonpoin':
                        $validated = $request->validate([
                            'lessonpoin_title' => 'required|string|max:255',
                            'lessonpoin_description' => 'nullable|string',
                        ]);
                        $lessonable = \App\Models\LessonPoint::create([
                            'title' => $validated['lessonpoin_title'],
                            'description' => $validated['lessonpoin_description'],
                        ]);
                        break;
                    case 'polling':
                        $validated = $request->validate([
                            'polling_question' => 'required|string|max:255',
                            'polling_description' => 'nullable|string',
                            'polling_options' => 'required|array|min:2',
                            'polling_options.*' => 'required|string|max:255',
                            'allow_multiple' => 'boolean',
                            'max_choices' => 'nullable|integer|min:2',
                            'is_active' => 'boolean',
                            'start_time' => 'nullable|date',
                            'end_time' => 'nullable|date|after_or_equal:start_time',
                            'show_voters' => 'boolean',
                            'show_results' => 'boolean',
                        ]);

                        $allowMultiple = $request->has('allow_multiple');
                        $maxChoices = $allowMultiple ? $request->input('max_choices') : null;
                        $isActive = $request->has('is_active');
                        $showVoters = $request->has('show_voters');
                        $showResults = $request->has('show_results');
                        $startTime = null;
                        $endTime = null;

                        if (! empty($validated['start_time'])) {
                            $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');
                            $startTime = Carbon::parse($validated['start_time'], $instructorTimezone)->utc();
                        }
                        if (! empty($validated['end_time'])) {
                            $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');
                            $endTime = Carbon::parse($validated['end_time'], $instructorTimezone)->utc();
                        }

                        $lessonable = \App\Models\LessonPolling::create([
                            'question' => $validated['polling_question'],
                            'description' => $validated['polling_description'],
                            'allow_multiple' => $allowMultiple,
                            'max_choices' => $maxChoices,
                            'is_active' => $isActive,
                            'start_time' => $startTime,
                            'end_time' => $endTime,
                            'show_voters' => $showVoters,
                            'show_results' => $showResults,
                        ]);

                        foreach ($validated['polling_options'] as $index => $optionText) {
                            $lessonable->options()->create([
                                'text' => $optionText,
                                'order' => $index,
                            ]);
                        }
                        break;
                    case 'wordcloud':
                        $validated = $request->validate([
                            'wordcloud_question' => 'required|string|max:255',
                            'wordcloud_description' => 'nullable|string',
                            'max_words' => 'required|integer|min:1|max:3',
                            'is_active' => 'boolean',
                            'start_time' => 'nullable|date',
                            'end_time' => 'nullable|date|after_or_equal:start_time',
                        ]);

                        $isActive = $request->has('is_active');
                        $startTime = null;
                        $endTime = null;

                        if (! empty($validated['start_time'])) {
                            $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');
                            $startTime = Carbon::parse($validated['start_time'], $instructorTimezone)->utc();
                        }
                        if (! empty($validated['end_time'])) {
                            $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');
                            $endTime = Carbon::parse($validated['end_time'], $instructorTimezone)->utc();
                        }

                        $lessonable = \App\Models\LessonWordcloud::create([
                            'question' => $validated['wordcloud_question'],
                            'description' => $validated['wordcloud_description'],
                            'max_words' => $validated['max_words'],
                            'is_active' => $isActive,
                            'start_time' => $startTime,
                            'end_time' => $endTime,
                        ]);
                        break;
                }

                $lastOrder = $module->lessons()->max('order') ?? 0;
                $lessonable->lesson()->create([
                    'module_id' => $module->id,
                    'title' => $request->input('title'),
                    'order' => $lastOrder + 1,
                ]);
            });
        } catch (\Throwable $e) {
            if ($documentDedupKey) {
                Cache::forget($documentDedupKey);
            }
            throw $e;
        }

        $redirect = redirect()->route('instructor.modules.lessons.index', $module)->with('success', 'Pelajaran berhasil dibuat.');
        if ($warning !== null) {
            $redirect->with('warning', $warning);
        }

        return $redirect;
    }

    /**
     * Menampilkan form edit yang sesuai berdasarkan tipe pelajaran.
     */
    public function edit(Lesson $lesson)
    {
        Gate::authorize('manage', $lesson->module->course);

        $lesson->load('lessonable');
        $type = $lesson->lessonable_type;
        $shortType = strtolower(class_basename($type));

        $viewName = "instructor.lessons.edit-{$shortType}";
        $data = compact('lesson');
        if ($shortType === 'assessment') {
            $assessment = $lesson->lessonable instanceof Assessment ? $lesson->lessonable : null;
            $data['assessmentForm'] = $this->assessmentFormData($assessment);
        }

        return view($viewName, $data);
    }

    /**
     * Memperbarui pelajaran yang ada di database.
     */
    public function update(Request $request, Lesson $lesson)
    {
        Gate::authorize('manage', $lesson->module->course);

        $request->validate(['title' => 'required|string|max:255']);

        $warning = null;

        DB::transaction(function () use ($request, $lesson, &$warning) {
            $lesson->update(['title' => $request->input('title')]);
            $lessonable = $lesson->lessonable;
            $shortType = strtolower(class_basename($lessonable));

            switch ($shortType) {
                case 'lessonarticle':
                    $validated = $request->validate(['content' => 'required|string']);
                    $validated['content'] = HtmlSanitizer::clean($validated['content']);
                    $lessonable->update($validated);
                    break;

                case 'lessonvideo':
                    $validated = $request->validate([
                        'source_type' => 'required|in:upload,youtube',
                        'video_file' => 'nullable|required_if:source_type,upload|file|mimes:mp4,mov,avi|max:102400',
                        'video_path' => 'nullable|required_if:source_type,youtube|url',
                    ]);
                    $sourceType = $validated['source_type'];
                    $oldVideoPath = $lessonable->source_type === 'upload' ? $lessonable->video_path : null;
                    $path = $lessonable->video_path;
                    if ($sourceType === 'upload' && $request->hasFile('video_file')) {
                        $path = $validated['video_file']->store('lesson_videos', 'public');
                    } elseif ($sourceType === 'youtube') {
                        $path = $validated['video_path'];
                    }
                    $lessonable->update(['source_type' => $sourceType, 'video_path' => $path]);
                    if ($oldVideoPath && $oldVideoPath !== $path) {
                        app(CourseMediaCleanupService::class)->deleteVideoPathIfUnused($oldVideoPath, $lessonable->id);
                    }
                    break;

                case 'quiz':
                    $validated = $request->validate([
                        'quiz_title' => 'required|string|max:255',
                        'quiz_description' => 'nullable|string',
                        'pass_mark' => 'required|integer|min:0|max:100',
                        'time_limit' => 'nullable|integer|min:1',
                        'allow_exceed_time_limit' => 'required|boolean',
                        'reveal_answers' => 'required|boolean',
                        'max_attempts' => 'nullable|integer|min:1',
                        'available_from' => 'nullable|date', // Tambahkan validasi
                        'available_to' => 'nullable|date|after_or_equal:available_from',
                    ]);

                    // --- LOGIKA BARU DITAMBAHKAN DI SINI ---
                    if (! empty($validated['available_from'])) {
                        // 1. Ambil timezone instruktur (dari data user yang login)
                        $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');

                        // 2. Konversi waktu ke timezone instruktur
                        $availableFrom = Carbon::parse($validated['available_from'], $instructorTimezone)->utc();

                        // 3. Simpan waktu yang telah dikonversi
                        $validated['available_from'] = $availableFrom;
                    }

                    if (! empty($validated['available_to'])) {
                        // 1. Ambil timezone instruktur (dari data user yang login)
                        $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');

                        $availableTo = Carbon::parse($validated['available_to'], $instructorTimezone)->utc();
                        $validated['available_to'] = $availableTo;
                    }
                    // --- LOGIKA BARU DITAMBAHKAN DI SINI ---

                    $lessonable->update([
                        'title' => $validated['quiz_title'],
                        'description' => $validated['quiz_description'],
                        'pass_mark' => $validated['pass_mark'],
                        'time_limit' => $validated['time_limit'],
                        'allow_exceed_time_limit' => $validated['allow_exceed_time_limit'],
                        'reveal_answers' => $validated['reveal_answers'],
                        'max_attempts' => $validated['max_attempts'],
                        'available_from' => $validated['available_from'],
                        'available_to' => $validated['available_to'],

                    ]);
                    break;

                case 'assessment':
                    $attributes = $this->assessmentAttributes($request, $lessonable);
                    $profileChanged = $attributes['profile_key'] !== $lessonable->profile_key;
                    $placementToggled = ($attributes['kind'] === Assessment::KIND_PLACEMENT) !== $lessonable->isPlacement();
                    $lessonable->update(['title' => $request->input('title')] + $attributes);
                    $partMinutes = $this->placementPartMinutes($request);

                    // Profil baru (hanya bila belum ada attempt): part dan tabel konversi lama tidak berlaku lagi.
                    if ($profileChanged) {
                        $lessonable->parts()->delete();
                        $lessonable->update(['conversion' => null]);
                        Profiles::makeParts($lessonable, $partMinutes);
                    } else {
                        // Ganti jenis ke/dari placement mengubah mode konversi (raw <-> persen), jadi tabel lama dikosongkan.
                        if ($placementToggled) {
                            $lessonable->update(['conversion' => null]);
                        }
                        if ($lessonable->isPlacement() && $request->has('part_minutes')) {
                            foreach ($lessonable->parts()->get() as $part) {
                                $part->update([
                                    'time_limit_minutes' => $partMinutes[$part->section] ?? null,
                                ]);
                            }
                        }
                    }
                    $warning = $lessonable->placementDurationWarning();
                    break;

                case 'lessonassignment':
                    $validated = $request->validate(['instructions' => 'required|string', 'due_date' => 'nullable|date', 'pass_mark' => 'required|integer|min:0|max:100']);

                    // --- LOGIKA BARU DITAMBAHKAN DI SINI ---
                    if (! empty($validated['due_date'])) {
                        // 1. Ambil timezone instruktur
                        $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');

                        // 2. Parse input sebagai waktu lokal, lalu konversi ke UTC
                        $validated['due_date'] = Carbon::parse($validated['due_date'], $instructorTimezone)->utc();
                    }
                    // --- AKHIR LOGIKA BARU ---

                    $lessonable->update($validated);
                    break;

                case 'lessondocument': // Diperbarui dari 'lessonpowerpoint'
                    $validated = $request->validate(['document_file' => 'nullable|file|mimes:pdf|max:20480']);
                    if ($request->hasFile('document_file')) {
                        $oldPath = $lessonable->file_path;
                        $path = $validated['document_file']->store('lesson_documents', 'local');
                        $lessonable->update(['file_path' => $path]);
                        if ($oldPath && $oldPath !== $path) {
                            app(CourseMediaCleanupService::class)->deleteDocumentPathIfUnused($oldPath, $lessonable->id);
                        }
                        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf') {
                            try {
                                OptimizeUploadedPdf::dispatch('local', $path)->afterCommit();
                            } catch (\Throwable $e) {
                                Log::warning('Gagal mengantrekan optimasi PDF dokumen materi.', [
                                    'path' => $path,
                                    'message' => $e->getMessage(),
                                ]);
                            }
                        }
                    }
                    break;

                case 'lessonlinkcollection':
                    $validated = $request->validate([
                        'links' => 'required|array|min:1',
                        'links.*.title' => 'required|string|max:255',
                        'links.*.url' => 'required|url',
                    ]);
                    $lessonable->update(['links' => $validated['links']]);
                    break;
                case 'lessonpoint': // Nama kelas setelah strtolower()
                    $validated = $request->validate([
                        'lessonpoin_title' => 'required|string|max:255',
                        'lessonpoin_description' => 'nullable|string',
                    ]);
                    $lessonable->update([
                        'title' => $validated['lessonpoin_title'],
                        'description' => $validated['lessonpoin_description'],
                    ]);
                    break;
                case 'lessonpolling':
                    $validated = $request->validate([
                        'polling_question' => 'required|string|max:255',
                        'polling_description' => 'nullable|string',
                        'polling_options' => 'required|array|min:2',
                        'polling_options.*' => 'required|string|max:255',
                        'allow_multiple' => 'boolean',
                        'max_choices' => 'nullable|integer|min:2',
                        'is_active' => 'boolean',
                        'start_time' => 'nullable|date',
                        'end_time' => 'nullable|date|after_or_equal:start_time',
                        'show_voters' => 'boolean',
                        'show_results' => 'boolean',
                    ]);

                    $allowMultiple = $request->has('allow_multiple');
                    $maxChoices = $allowMultiple ? $request->input('max_choices') : null;
                    $isActive = $request->has('is_active');
                    $showVoters = $request->has('show_voters');
                    $showResults = $request->has('show_results');
                    $startTime = null;
                    $endTime = null;

                    if (! empty($validated['start_time'])) {
                        $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');
                        $startTime = Carbon::parse($validated['start_time'], $instructorTimezone)->utc();
                    }
                    if (! empty($validated['end_time'])) {
                        $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');
                        $endTime = Carbon::parse($validated['end_time'], $instructorTimezone)->utc();
                    }

                    $lessonable->update([
                        'question' => $validated['polling_question'],
                        'description' => $validated['polling_description'],
                        'allow_multiple' => $allowMultiple,
                        'max_choices' => $maxChoices,
                        'is_active' => $isActive,
                        'start_time' => $startTime,
                        'end_time' => $endTime,
                        'show_voters' => $showVoters,
                        'show_results' => $showResults,
                    ]);

                    $existingOptions = $lessonable->options()->orderBy('order')->pluck('text')->toArray();
                    $newOptions = $validated['polling_options'];

                    if ($existingOptions !== $newOptions) {
                        $lessonable->options()->delete();
                        foreach ($newOptions as $index => $optionText) {
                            $lessonable->options()->create([
                                'text' => $optionText,
                                'order' => $index,
                            ]);
                        }
                    }
                    break;
                case 'lessonwordcloud':
                    $validated = $request->validate([
                        'wordcloud_question' => 'required|string|max:255',
                        'wordcloud_description' => 'nullable|string',
                        'max_words' => 'required|integer|min:1|max:3',
                        'is_active' => 'boolean',
                        'start_time' => 'nullable|date',
                        'end_time' => 'nullable|date|after_or_equal:start_time',
                    ]);

                    $isActive = $request->has('is_active');
                    $startTime = null;
                    $endTime = null;

                    if (! empty($validated['start_time'])) {
                        $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');
                        $startTime = Carbon::parse($validated['start_time'], $instructorTimezone)->utc();
                    }
                    if (! empty($validated['end_time'])) {
                        $instructorTimezone = Auth::user()->timezone ?? config('app.timezone');
                        $endTime = Carbon::parse($validated['end_time'], $instructorTimezone)->utc();
                    }

                    $lessonable->update([
                        'question' => $validated['wordcloud_question'],
                        'description' => $validated['wordcloud_description'],
                        'max_words' => $validated['max_words'],
                        'is_active' => $isActive,
                        'start_time' => $startTime,
                        'end_time' => $endTime,
                    ]);
                    break;
            }
        });

        $redirect = redirect()->route('instructor.modules.lessons.index', $lesson->module)->with('success', 'Pelajaran berhasil diperbarui.');
        if ($warning !== null) {
            $redirect->with('warning', $warning);
        }

        return $redirect;
    }

    /**
     * Menghapus pelajaran dari database.
     */
    public function destroy(Lesson $lesson)
    {
        Gate::authorize('manage', $lesson->module->course);

        DB::transaction(function () use ($lesson) {
            // Points from this lesson are removed with it (history rows cascade); rebuild the course totals
            $courseId = (int) $lesson->module->course_id;
            $userIds = PointLedger::usersWithPointsIn([$lesson->id]);

            app(CourseMediaCleanupService::class)->cleanupLessonAndDeleteLessonable($lesson);
            $lesson->delete();

            PointLedger::recalculateMany($userIds, $courseId);
        });

        return back()->with('success', 'Pelajaran berhasil dihapus.');
    }

    /**
     * Atribut Assessment dari form create/edit (judul = judul pelajaran). Profil terkunci setelah ada attempt.
     *
     * @return array<string, mixed>
     */
    private function assessmentAttributes(Request $request, ?Assessment $assessment = null): array
    {
        $validated = $request->validate([
            'description' => 'nullable|string|max:5000',
            'profile_key' => ['required', 'string', Rule::in(array_keys(Profiles::profiles()))],
            'kind' => ['required', Rule::in(Assessment::KINDS)],
            'writing_visibility' => ['nullable', Rule::in(Assessment::WRITING_VISIBILITIES)],
            'max_attempts' => 'nullable|integer|min:1|max:1000',
            'part_minutes' => 'nullable|array',
            'part_minutes.*' => 'nullable|integer|min:1|max:600',
            'available_from' => 'nullable|date',
            'available_to' => 'nullable|date|after_or_equal:available_from',
            'reveal_answers' => 'required|boolean',
            'tab_detection' => 'required|boolean',
        ]);

        unset($validated['part_minutes']);

        if ($assessment && $validated['profile_key'] !== $assessment->profile_key && $assessment->attempts()->exists()) {
            throw ValidationException::withMessages([
                'profile_key' => 'Profil tidak bisa diganti karena Assessment ini sudah dikerjakan siswa.',
            ]);
        }

        $timezone = Auth::user()->timezone ?? config('app.timezone');
        foreach (['available_from', 'available_to'] as $field) {
            $validated[$field] = empty($validated[$field]) ? null : Carbon::parse($validated[$field], $timezone)->utc();
        }

        $validated['writing_visibility'] ??= Assessment::defaultWritingVisibility($validated['kind']);
        $validated['description'] ??= null;
        $validated['max_attempts'] = $validated['kind'] === Assessment::KIND_PLACEMENT
            ? null
            : ($validated['max_attempts'] ?? null);

        return $validated;
    }

    /**
     * Menit per section dari form untuk Tes Awal (placement).
     *
     * @return array<string, int|null>
     */
    private function placementPartMinutes(Request $request): array
    {
        $raw = $request->input('part_minutes', []);
        if (! is_array($raw)) {
            return [];
        }

        $minutes = [];
        foreach ($raw as $section => $value) {
            if (! is_string($section)) {
                continue;
            }
            $minutes[$section] = ($value === null || $value === '') ? null : (int) $value;
        }

        return $minutes;
    }

    /**
     * Memperbarui urutan pelajaran.
     */
    public function reorder(Request $request, Module $module)
    {
        Gate::authorize('manage', $module->course);

        $request->validate([
            'lesson_ids' => 'required|array',
            'lesson_ids.*' => 'exists:lessons,id',
        ]);

        $moduleLessonCount = $module->lessons()->whereIn('id', $request->lesson_ids)->count();
        if ($moduleLessonCount !== count($request->lesson_ids)) {
            abort(403, 'Pelajaran tidak valid untuk modul ini.');
        }

        foreach ($request->lesson_ids as $index => $lessonId) {
            Lesson::where('id', $lessonId)
                ->where('module_id', $module->id)
                ->update(['order' => $index + 1]);
        }

        return response()->json(['status' => 'success', 'message' => 'Urutan pelajaran diperbarui.']);
    }

    public function pollingResults(Lesson $lesson)
    {
        Gate::authorize('manage', $lesson->module->course);

        $polling = $lesson->lessonable;

        if (get_class($polling) !== 'App\Models\LessonPolling') {
            abort(404);
        }

        $options = $polling->options()->with(['responses.user.studentProfile'])->withCount('responses')->get();
        $totalResponses = $polling->responses()->count();
        $totalVoters = $polling->responses()->distinct('user_id')->count('user_id');

        $chartLabels = $options->pluck('text')->toArray();
        $chartData = $options->pluck('responses_count')->toArray();

        return view('instructor.lessons.polling-results', compact('lesson', 'polling', 'options', 'totalResponses', 'totalVoters', 'chartLabels', 'chartData'));
    }

    public function wordcloudResults(Lesson $lesson)
    {
        Gate::authorize('manage', $lesson->module->course);

        $wordcloud = $lesson->lessonable;

        if (get_class($wordcloud) !== 'App\Models\LessonWordcloud') {
            abort(404);
        }

        // Get word frequencies
        $wordCounts = $wordcloud->responses()
            ->select('word', DB::raw('count(*) as count'))
            ->groupBy('word')
            ->orderByDesc('count')
            ->pluck('count', 'word')
            ->toArray();

        $totalResponses = $wordcloud->responses()->count();
        $responsesGrouped = $wordcloud->responses()->with('user.studentProfile')->get()->groupBy('word');

        // Format for wordcloud2.js: [['word1', 12], ['word2', 8]]
        $wordCloudList = [];
        foreach ($wordCounts as $word => $count) {
            $wordCloudList[] = [$word, $count];
        }

        return view('instructor.lessons.wordcloud-results', compact('lesson', 'wordcloud', 'wordCounts', 'totalResponses', 'wordCloudList', 'responsesGrouped'));
    }

    public function togglePollingStatus(Request $request, Lesson $lesson)
    {
        Gate::authorize('manage', $lesson->module->course);

        $polling = $lesson->lessonable;

        if (get_class($polling) !== 'App\Models\LessonPolling') {
            abort(404);
        }

        $polling->is_active = ! $polling->is_active;
        $polling->save();

        $status = $polling->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->back()->with('success', "Polling berhasil {$status}.");
    }

    public function toggleWordcloudStatus(Request $request, Lesson $lesson)
    {
        Gate::authorize('manage', $lesson->module->course);

        $wordcloud = $lesson->lessonable;

        if (get_class($wordcloud) !== 'App\Models\LessonWordcloud') {
            abort(404);
        }

        $wordcloud->is_active = ! $wordcloud->is_active;
        $wordcloud->save();

        $status = $wordcloud->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->back()->with('success', "Word Cloud berhasil {$status}.");
    }

    /**
     * Data tampilan untuk form lesson Assessment (menghindari query DB di Blade).
     *
     * @return array<string, mixed>
     */
    private function assessmentFormData(?Assessment $assessment): array
    {
        $profiles = Profiles::profiles();
        $profilePartsMeta = [];
        foreach ($profiles as $pKey => $pData) {
            $profilePartsMeta[$pKey] = array_map(
                fn (array $p) => ['section' => $p['section'], 'title' => $p['title']],
                $pData['parts'] ?? [],
            );
        }

        return [
            'profiles' => $profiles,
            'profilePartsMeta' => $profilePartsMeta,
            'hasAttempts' => $assessment ? $assessment->attempts()->exists() : false,
            'existingPartMinutes' => $assessment
                ? $assessment->parts()->pluck('time_limit_minutes', 'section')->all()
                : [],
            'placementMinMinutes' => Assessment::PLACEMENT_MIN_MINUTES,
            'placementMaxMinutes' => Assessment::PLACEMENT_MAX_MINUTES,
        ];
    }
}
