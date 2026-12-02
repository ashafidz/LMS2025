<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AssessmentAttempt;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\PointHistory;
use App\Services\Assessment\Profiles;
use App\Services\BadgeService;
use App\Services\LessonAccess;
use App\Services\PointService;
use App\Services\StudentWriteLock;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CourseController extends Controller
{
    private const MODULE_LOCKED_MESSAGE = 'Modul ini masih terkunci. Kumpulkan poin yang dibutuhkan untuk membukanya.';

    /**
     * Menampilkan halaman detail kursus, baik untuk siswa maupun pratinjau.
     */
    public function show(Request $request, Course $course)
    {
        $user = Auth::user();
        $is_preview = false;

        $currentPointEarned = 0;
        if ($user) {
            $courseUserPivot = $user->coursePoints()->where('course_id', $course->id)->first();
            $currentPointEarned = $courseUserPivot ? $courseUserPivot->pivot->points_earned : 0;
        }

        // Pratinjau hanya untuk pemilik kursus atau admin, bukan semua instruktur
        if ($request->query('preview') === 'true' && LessonAccess::isManager($user, $course)) {
            $is_preview = true;
            // Pratinjau tampil seperti siswa baru: progres dan poin pengelola tidak ditampilkan
            $currentPointEarned = 0;
        }

        if (! $is_preview && $course->status !== 'published') {
            abort(404, 'Kursus tidak ditemukan.');
        }

        $is_enrolled = false;
        if ($user) {
            $is_enrolled = $user->enrollments()->where('course_id', $course->id)->exists();
        }

        $course->load(['modules.lessons']);

        $completedLessonIds = [];
        $currentCoursePoints = 0;
        if ($user && ! $is_preview) {
            // $completedLessonIds = $user->completedLessons()
            //     ->whereIn('lesson_id', $course->lessons->pluck('id'))
            //     ->pluck('lesson_id')
            //     ->map('intval')
            //     ->toArray();
            // dd($completedLessonIds);
            // KODE PERBAIKAN YANG LEBIH ANDAL
            // 1. Ambil semua ID lesson yang ada di kursus ini
            $courseLessonIds = $course->lessons()->pluck('lessons.id');

            // 2. Query ke tabel pivot 'lesson_user' secara langsung dan filter berdasarkan user dan lesson dari kursus ini
            $completedLessonIds = DB::table('lesson_user')
                ->where('user_id', $user->id)
                ->whereIn('lesson_id', $courseLessonIds)
                ->pluck('lesson_id')
                ->toArray();

            // Ambil total poin siswa di kursus ini
            $courseUserPivot = $user->coursePoints()->where('course_id', $course->id)->first();
            $currentCoursePoints = $courseUserPivot->pivot->points_earned ?? 0;
        }

        // LOGIKA BARU: Cek apakah SEMUA pelajaran sudah selesai
        $allLessonsCompleted = false;
        if ($user && ! $is_preview) {
            $totalLessons = $course->lessons->count();
            $completedLessonsCount = count($completedLessonIds);

            // Tombol feedback aktif jika jumlah lesson yang selesai sama dengan total lesson
            // dan total lesson lebih dari 0
            if ($totalLessons > 0 && $completedLessonsCount >= $totalLessons) {
                $allLessonsCompleted = true;
            }
        }

        // LOGIKA BARU: Cek kelayakan untuk sertifikat
        $isEligibleForCertificate = false;
        if ($user && ! $is_preview) {
            $totalLessons = $course->lessons->count();
            $completedLessonsCount = count($completedLessonIds);
            $hasReviewed = $course->reviews()->where('user_id', $user->id)->exists();

            if ($totalLessons > 0 && $completedLessonsCount >= $totalLessons && $hasReviewed) {
                $isEligibleForCertificate = true;
            }
        }

        // $course->load(['modules' => fn($q) => $q->orderBy('order'), 'modules.lessons' => fn($q) => $q->orderBy('order')]);

        if ($is_preview || $is_enrolled) {
            return view('student.courses.show', compact('course', 'is_preview', 'completedLessonIds', 'isEligibleForCertificate', 'currentCoursePoints', 'allLessonsCompleted', 'currentPointEarned'));
        }

        // Not enrolled: show the public course page, which prepares everything details-course needs
        // (reviews, rating, related courses). Rendering details-course here without them was an HTTP 500.
        return redirect()->route('courses.show', $course);
    }

    /**
     * Mengambil konten pelajaran dalam format HTML untuk AJAX.
     */
    public function getContent(Request $request, Lesson $lesson)
    {
        $lesson->load('lessonable', 'module.course.instructor');
        $user = Auth::user();

        if (! LessonAccess::canViewCourse($user, $lesson->module->course)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        // Pratinjau hanya berlaku untuk pemilik kursus atau admin
        $isPreview = $request->query('preview') === 'true' && LessonAccess::isManager($user, $lesson->module->course);

        // --- LOGIKA KUNCI MODUL ---
        $module = $lesson->module;
        if ($module->points_required > 0 && ! $isPreview) {
            if (! LessonAccess::isModuleUnlocked($user, $module)) {
                $htmlContent = view('student.courses.partials._locked_content', ['module' => $module])->render();

                return response()->json([
                    'success' => true, // Sukses memuat, tapi kontennya adalah pesan terkunci
                    'title' => 'Modul Terkunci',
                    'html' => $htmlContent,
                    'is_locked' => true,
                ]);
            }
        }
        // --- AKHIR LOGIKA KUNCI MODUL ---

        // --- LOGIKA BARU: Ambil data diskusi ---
        $discussions = $lesson->discussions()
            ->whereNull('parent_id') // Hanya ambil komentar utama
            ->with(['user', 'replies.user', 'user.equippedBadge']) // Eager load user dan balasan
            ->latest()
            ->get();

        $lessonType = strtolower(class_basename($lesson->lessonable_type));
        $is_preview_for_view = $isPreview;

        // Variabel untuk data tambahan
        $data = [
            'lesson' => $lesson,
            'is_preview' => $is_preview_for_view,
            'discussions' => $discussions,
        ];

        // 2. Render HTML untuk forum diskusi secara terpisah
        $discussionHtml = view('student.courses.partials._discussion_forum', $data)->render();

        if ($lessonType === 'quiz') {
            $viewName = 'student.quizzes.partials._quiz_preview_in_lesson';

            $quiz = $lesson->lessonable;
            $quiz->load('questions'); // Eager load soal
            // HITUNG TOTAL SKOR MAKSIMAL
            $data['maxScore'] = $quiz->questions->sum('score');

            // HITUNG NILAI MINIMUM ABSOLUT (dalam poin)
            $data['minimumScore'] = $data['maxScore'] * ($quiz->pass_mark / 100);

            // HITUNG NILAI MINIMUM DALAM SKALA 0-100 (sama seperti di InstructorRecapController)
            $data['minimumScoreScaled'] = $quiz->pass_mark; // pass_mark sudah dalam bentuk persentase 0-100

            // LOGIKA BARU: Cek ketersediaan kuis berdasarkan jadwal
            $now = Carbon::now();
            $isAvailable = true;
            $availabilityMessage = '';

            if ($quiz->available_from && $now->isBefore($quiz->available_from)) {
                $isAvailable = false;
            }
            if ($quiz->available_to && $now->isAfter($quiz->available_to)) {
                $isAvailable = false;
            }

            $data['isAvailable'] = $isAvailable;

            // // LOGIKA BARU: Ambil riwayat kuis siswa & hitung total skor
            // if ($user && !$is_preview_for_view) {
            //     $quizAttempts = $quiz->attempts()->where('student_id', $user->id)->get();
            //     $data['attemptCount'] = $quizAttempts->count();
            //     $data['lastAttempt'] = $quizAttempts->last();
            // }

            // LOGIKA YANG DIPERBARUI
            if ($user && ! $is_preview_for_view) {
                // Ambil SEMUA percobaan, urutkan dari yang paling akhir (desc)
                $allAttempts = $quiz->attempts()
                    ->where('student_id', $user->id)
                    ->orderBy('created_at', 'desc') // Diubah ke 'desc' untuk menampilkan dari yang paling akhir
                    ->get();

                // Tambahkan perhitungan nilai untuk setiap attempt
                $totalMaxScore = $data['maxScore'];
                foreach ($allAttempts as $attempt) {
                    // Gunakan scaled_score dari DB, fallback ke kalkulasi manual untuk data lama
                    $attempt->studentScoreScaled = $attempt->scaled_score
                        ?? (($totalMaxScore > 0) ? min(100, round(($attempt->score / $totalMaxScore) * 100, 2)) : 0);
                }

                $data['allAttempts'] = $allAttempts; // Kirim semua percobaan
                $data['attemptCount'] = $allAttempts->count();
                $data['lastAttempt'] = $allAttempts->first(); // Ambil yang pertama dari koleksi (yang terbaru karena desc)
            }
            // AKHIR LOGIKA YANG DIPERBARUI

        } elseif ($lessonType === 'assessment' && ! $is_preview_for_view) {
            // Pratinjau pengelola tetap memakai tampilan instructor (Run 9).
            $viewName = 'student.assessments.partials._assessment_in_lesson';
            $assessment = $lesson->lessonable;
            $assessment->load('parts');
            $attempts = $assessment->attempts()->where('student_id', $user->id)->latest('id')->get();

            $data += [
                'assessment' => $assessment,
                'profile' => Profiles::find((string) $assessment->profile_key),
                'attempts' => $attempts,
                'ongoing' => $attempts->firstWhere('status', AssessmentAttempt::STATUS_IN_PROGRESS),
                'attemptsLeft' => $assessment->max_attempts ? max(0, $assessment->max_attempts - $attempts->count()) : null,
                'isAvailable' => (! $assessment->available_from || now()->gte($assessment->available_from))
                    && (! $assessment->available_to || now()->lte($assessment->available_to)),
            ];
        } elseif ($lessonType === 'lessonpoint') {
            // Pastikan nama file Anda adalah '_lessonpoint.blade.php' (tanpa s)
            $viewName = 'instructor.lessons.previews._lessonpoint';
        } else {
            $viewName = 'instructor.lessons.previews._'.$lessonType;
        }

        if (! view()->exists($viewName)) {
            return response()->json(['success' => false, 'message' => 'Tipe konten tidak ditemukan.'], 404);
        }

        $htmlContent = view($viewName, $data)->render();

        return response()->json([
            'success' => true,
            'title' => $lesson->title,
            'html' => $htmlContent,
            'is_preview' => $is_preview_for_view,
            'discussion_html' => $discussionHtml,
            'is_locked' => false,
        ]);
    }

    /**
     * Menandai sebuah pelajaran sebagai selesai.
     */
    public function markAsComplete(Request $request, Lesson $lesson)
    {
        $user = Auth::user();

        if (! LessonAccess::isEnrolled($user, $lesson->module->course)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        if (! LessonAccess::isModuleUnlocked($user, $lesson->module)) {
            return response()->json(['success' => false, 'message' => self::MODULE_LOCKED_MESSAGE], 403);
        }

        // Hanya jenis materi yang memang ditandai manual. Kuis, tugas, polling, dan wordcloud selesai
        // otomatis lewat aktivitasnya sendiri, supaya tidak bisa dilewati untuk sertifikat dan diamond.
        $lessonType = strtolower(class_basename($lesson->lessonable_type));
        $manualTypes = ['lessonarticle', 'lessonvideo', 'lessondocument', 'lessonlinkcollection', 'lessonpoint'];
        if (! in_array($lessonType, $manualTypes, true)) {
            return response()->json(['success' => false, 'message' => 'Pelajaran ini otomatis ditandai selesai setelah Anda menyelesaikan aktivitasnya.'], 403);
        }

        // Dikunci per siswa agar klik ganda tidak memberi poin dua kali
        $earned = 0;
        StudentWriteLock::run($user, function () use ($user, $lesson, $lessonType, &$earned) {
            // Cek apakah pelajaran ini sudah pernah diselesaikan untuk mencegah poin ganda
            if ($user->completedLessons()->where('lesson_id', $lesson->id)->exists()) {
                return;
            }

            $user->completedLessons()->syncWithoutDetaching($lesson->id);

            // Berikan poin HANYA jika pelajaran ini BARU saja diselesaikan
            $activity = null;
            $course = $lesson->module->course;

            if ($lessonType === 'lessonarticle') {
                $activity = 'complete_article';
            }
            if ($lessonType === 'lessonvideo') {
                $activity = 'complete_video';
            }
            if ($lessonType === 'lessondocument') {
                $activity = 'complete_document';
            }

            if ($activity) {
                $earned = PointService::addPoints(
                    user: $user,
                    course: $course,
                    activity: $activity,
                    lesson: $lesson,
                    description_meta: $lesson->title
                );
            } else {
                // Jenis materi tanpa poin (kumpulan tautan, sesi poin) tetap menambah hitungan pelajaran selesai
                BadgeService::queueFor($user);
            }
        });

        return response()->json(['success' => true, 'message' => 'Pelajaran ditandai selesai.', 'points' => $earned]);
    }

    /**
     * METODE BARU: Mengambil data leaderboard untuk kursus tertentu via AJAX.
     */
    // public function getLeaderboard(Course $course)
    // {

    //     $leaderboardRanks = $course->points()
    //         ->whereHas('user')
    //         ->with('user')
    //         ->orderBy('points_earned', 'desc')
    //         ->take(100)
    //         ->get();

    //     // Render partial view dan kirim sebagai respons
    //     $html = view('student.courses.partials._leaderboard', compact('leaderboardRanks'))->render();

    //     return response()->json(['success' => true, 'html' => $html]);
    // }

    /**
     * METODE BARU: Mengambil data leaderboard untuk kursus tertentu via AJAX.
     */
    // public function getLeaderboard(Course $course)
    // {
    //     // 1. Tambahkan logging untuk menandai awal proses
    //     Log::info('Attempting to get leaderboard for course ID: ' . $course->id);

    //     try {
    //         // 2. Logging sebelum eksekusi query
    //         Log::info('Executing leaderboard database query...');

    //         $leaderboardRanks = $course->points()
    //             ->whereHas('user')
    //             ->with('user')
    //             ->orderBy('points_earned', 'desc')
    //             ->take(100)
    //             ->get();

    //         // 3. Logging setelah query berhasil
    //         Log::info('Query successful. Found ' . $leaderboardRanks->count() . ' ranks.');

    //         // 4. Logging sebelum me-render view
    //         Log::info('Rendering partial view: student.courses.partials._leaderboard');

    //         $html = view('student.courses.partials._leaderboard', compact('leaderboardRanks'))->render();

    //         // 5. Logging setelah view berhasil di-render
    //         Log::info('View rendered successfully for course ID: ' . $course->id);

    //         return response()->json(['success' => true, 'html' => $html]);
    //     } catch (Exception $e) {
    //         // 6. JIKA TERJADI ERROR, tangkap dan catat semuanya ke log
    //         Log::error('!!! CRITICAL ERROR in getLeaderboard for course ID: ' . $course->id . ' !!!');
    //         Log::error('Error Message: ' . $e->getMessage());
    //         Log::error('File: ' . $e->getFile() . ' on line ' . $e->getLine());
    //         Log::error('Stack Trace: ' . $e->getTraceAsString()); // Mencatat detail lengkap error

    //         // Kirim respons JSON yang valid untuk mencegah error di frontend
    //         return response()->json([
    //             'success' => false,
    //             'message' => 'Terjadi kesalahan internal pada server. Silakan cek log untuk detail.'
    //         ], 500); // Kirim status 500
    //     }
    // }

    public function getLeaderboard(Course $course)
    {
        $user = Auth::user();
        if (! LessonAccess::canViewCourse($user, $course)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        try {
            // All enrolled students in a fixed order: points, then who reached them first, then id.
            // Only the top 100 are shown; the full order gives the student's own rank.
            $allRanks = $course->points()
                ->whereHas('user.enrollments', function ($query) use ($course) {
                    $query->where('course_id', $course->id);
                })
                ->orderByDesc('points_earned')
                ->orderBy('updated_at')
                ->orderBy('user_id')
                ->get(['id', 'user_id', 'points_earned', 'updated_at']);

            $leaderboardRanks = $allRanks->take(100)->values()->load('user.studentProfile');
            $myRank = $this->ownRank($allRanks, $user->id, 'points_earned');

            $html = view('student.courses.partials._leaderboard', compact('leaderboardRanks', 'myRank'))->render();

            return response()->json(['success' => true, 'html' => $html]);
        } catch (\Exception $e) {
            // Without a response here the page got an empty body and showed "Terjadi kesalahan jaringan."
            Log::error('Leaderboard failed for course '.$course->id.': '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Papan peringkat belum bisa dimuat. Coba lagi nanti.'], 500);
        }
    }

    /**
     * Mengambil data leaderboard untuk modul tertentu via AJAX.
     */
    // public function getModuleLeaderboard(Module $module)
    // {
    //     // Ambil ID semua pelajaran di dalam modul ini
    //     $lessonIds = $module->lessons()->pluck('id');

    //     // Hitung total poin per siswa HANYA dari pelajaran-pelajaran tersebut
    //     $leaderboardRanks = PointHistory::whereIn('lesson_id', $lessonIds)
    //         ->select('user_id', DB::raw('SUM(points) as total_points'))
    //         ->groupBy('user_id')
    //         ->orderBy('total_points', 'desc')
    //         ->with('user') // Eager load data user
    //         ->take(100)
    //         ->get();

    //     $html = view('student.courses.partials._module-leaderboard', compact('module', 'leaderboardRanks'))->render();

    //     return response()->json(['success' => true, 'html' => $html]);
    // }

    public function getModuleLeaderboard(Module $module)
    {
        $user = Auth::user();
        if (! LessonAccess::canViewCourse($user, $module->course)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        // Ambil kursus dari modul untuk digunakan dalam filter
        $course = $module->course;
        $lessonIds = $module->lessons()->pluck('id');

        // Hitung total poin per siswa HANYA dari pelajaran-pelajaran tersebut
        // Hitung total poin per siswa HANYA dari pelajaran-pelajaran tersebut; urutan tetap untuk poin sama
        $allRanks = PointHistory::whereIn('lesson_id', $lessonIds)
            ->select('user_id', DB::raw('SUM(points) as total_points'), DB::raw('MAX(created_at) as reached_at'))
            ->groupBy('user_id')
            ->whereHas('user.enrollments', function ($query) use ($course) {
                $query->where('course_id', $course->id);
            })
            ->orderByDesc('total_points')
            ->orderBy('reached_at')
            ->orderBy('user_id')
            ->get();

        $leaderboardRanks = $allRanks->take(100)->values()->load('user.studentProfile');
        $myRank = $this->ownRank($allRanks, $user->id, 'total_points');

        $html = view('student.courses.partials._module-leaderboard', compact('module', 'leaderboardRanks', 'myRank'))->render();

        return response()->json(['success' => true, 'html' => $html]);
    }

    /**
     * The student's own place in a full leaderboard, for the "Peringkat Anda" row shown when they are outside
     * the top 100. rank is null when the student has no points there yet.
     *
     * @return array{rank: int|null, points: int}
     */
    private function ownRank($allRanks, int $userId, string $pointsColumn): array
    {
        $index = $allRanks->search(fn ($row) => (int) $row->user_id === $userId);

        if ($index === false) {
            return ['rank' => null, 'points' => 0];
        }

        return ['rank' => $index + 1, 'points' => (int) $allRanks[$index]->{$pointsColumn}];
    }

    public function submitPolling(Request $request, Lesson $lesson)
    {
        $user = Auth::user();
        if ($request->boolean('preview') && LessonAccess::isManager($user, $lesson->module->course)) {
            return response()->json(['success' => false, 'message' => 'Ini pratinjau. Jawaban tidak disimpan.'], 422);
        }
        if (! LessonAccess::isEnrolled($user, $lesson->module->course)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }
        if (! LessonAccess::isModuleUnlocked($user, $lesson->module)) {
            return response()->json(['success' => false, 'message' => self::MODULE_LOCKED_MESSAGE], 403);
        }

        $request->validate([
            'polling_option_id' => 'required',
        ]);

        $polling = $lesson->lessonable;

        if (get_class($polling) !== 'App\Models\LessonPolling') {
            return response()->json(['success' => false, 'message' => 'Tipe pelajaran tidak valid.']);
        }

        // Check if already voted
        $exists = $polling->responses()->where('user_id', auth()->id())->exists();
        if ($exists) {
            return response()->json(['success' => false, 'message' => 'Anda sudah mengisi polling ini.']);
        }

        // Check active / time
        $now = \Carbon\Carbon::now();
        $isActive = $polling->is_active;
        if ($polling->start_time && $now->isBefore($polling->start_time)) {
            $isActive = false;
        }
        if ($polling->end_time && $now->isAfter($polling->end_time)) {
            $isActive = false;
        }

        if (! $isActive) {
            return response()->json(['success' => false, 'message' => 'Polling ini tidak aktif atau sudah ditutup.']);
        }

        $user = auth()->user();

        $optionIds = is_array($request->polling_option_id) ? $request->polling_option_id : [$request->polling_option_id];

        if ($polling->allow_multiple && $polling->max_choices && count($optionIds) > $polling->max_choices) {
            return response()->json(['success' => false, 'message' => "Anda maksimal hanya boleh memilih {$polling->max_choices} opsi."]);
        }

        // Dikunci per siswa: klik ganda tidak menyimpan jawaban atau poin dua kali
        $earned = 0;
        $saved = StudentWriteLock::run($user, function () use ($polling, $user, $optionIds, $lesson, &$earned) {
            if ($polling->responses()->where('user_id', $user->id)->exists()) {
                return false;
            }

            foreach ($optionIds as $optionId) {
                $polling->responses()->create([
                    'user_id' => $user->id,
                    'lesson_polling_option_id' => $optionId,
                ]);
            }

            $alreadyCompleted = $user->completedLessons()->where('lesson_id', $lesson->id)->exists();
            $user->completedLessons()->syncWithoutDetaching($lesson->id);

            if (! $alreadyCompleted) {
                $earned = \App\Services\PointService::addPoints(
                    user: $user,
                    course: $lesson->module->course,
                    activity: 'complete_polling',
                    lesson: $lesson,
                    description_meta: $lesson->title
                );
            }

            return true;
        });

        if (! $saved) {
            return response()->json(['success' => false, 'message' => 'Anda sudah mengisi polling ini.']);
        }

        return response()->json(['success' => true, 'points' => $earned]);
    }

    public function ajaxPollingResults(Lesson $lesson)
    {
        $user = Auth::user();
        if (! LessonAccess::canViewCourse($user, $lesson->module->course)) {
            if (request()->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
            }
            abort(403, 'Akses ditolak.');
        }

        $polling = $lesson->lessonable;
        if (get_class($polling) !== 'App\Models\LessonPolling') {
            abort(404);
        }

        if (! $polling->show_results) {
            abort(403, 'Hasil polling tidak ditampilkan.');
        }

        return view('instructor.lessons.previews._lessonpolling_results', compact('polling'));
    }

    public function submitWordcloud(Request $request, Lesson $lesson)
    {
        $user = Auth::user();
        if ($request->boolean('preview') && LessonAccess::isManager($user, $lesson->module->course)) {
            return response()->json(['success' => false, 'message' => 'Ini pratinjau. Jawaban tidak disimpan.'], 422);
        }
        if (! LessonAccess::isEnrolled($user, $lesson->module->course)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }
        if (! LessonAccess::isModuleUnlocked($user, $lesson->module)) {
            return response()->json(['success' => false, 'message' => self::MODULE_LOCKED_MESSAGE], 403);
        }

        $request->validate([
            'word' => 'required|string|max:100',
        ]);

        $wordcloud = $lesson->lessonable;

        if (get_class($wordcloud) !== 'App\Models\LessonWordcloud') {
            return response()->json(['success' => false, 'message' => 'Tipe pelajaran tidak valid.']);
        }

        $wordCount = count(preg_split('/\s+/', trim($request->word)));
        $maxWords = $wordcloud->max_words ?? 1;

        if ($wordCount > $maxWords) {
            return response()->json(['success' => false, 'message' => "Anda hanya boleh memasukkan maksimal {$maxWords} kata."]);
        }

        // Check if already voted
        $exists = $wordcloud->responses()->where('user_id', auth()->id())->exists();
        if ($exists) {
            return response()->json(['success' => false, 'message' => 'Anda sudah berpartisipasi dalam Word Cloud ini.']);
        }

        // Check active / time
        $now = \Carbon\Carbon::now();
        $isActive = $wordcloud->is_active;
        if ($wordcloud->start_time && $now->isBefore($wordcloud->start_time)) {
            $isActive = false;
        }
        if ($wordcloud->end_time && $now->isAfter($wordcloud->end_time)) {
            $isActive = false;
        }

        if (! $isActive) {
            return response()->json(['success' => false, 'message' => 'Word Cloud ini tidak aktif atau sudah ditutup.']);
        }

        $user = auth()->user();

        $word = mb_strtolower(trim($request->word));

        // Dikunci per siswa: klik ganda tidak menyimpan jawaban atau poin dua kali
        $earned = 0;
        $saved = StudentWriteLock::run($user, function () use ($wordcloud, $user, $word, $lesson, &$earned) {
            if ($wordcloud->responses()->where('user_id', $user->id)->exists()) {
                return false;
            }

            $wordcloud->responses()->create([
                'user_id' => $user->id,
                'word' => $word,
            ]);

            $alreadyCompleted = $user->completedLessons()->where('lesson_id', $lesson->id)->exists();
            $user->completedLessons()->syncWithoutDetaching($lesson->id);

            if (! $alreadyCompleted) {
                $earned = \App\Services\PointService::addPoints(
                    user: $user,
                    course: $lesson->module->course,
                    activity: 'complete_wordcloud', // Will fallback to default points if not defined, or we can use 5 points by adding it to gamification settings. Let's add it if needed, or use complete_polling logic.
                    lesson: $lesson,
                    description_meta: $lesson->title
                );
            }

            return true;
        });

        if (! $saved) {
            return response()->json(['success' => false, 'message' => 'Anda sudah berpartisipasi dalam Word Cloud ini.']);
        }

        return response()->json(['success' => true, 'points' => $earned]);
    }

    public function ajaxWordcloudResults(Lesson $lesson)
    {
        $user = Auth::user();
        if (! LessonAccess::canViewCourse($user, $lesson->module->course)) {
            if (request()->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
            }
            abort(403, 'Akses ditolak.');
        }

        $wordcloud = $lesson->lessonable;
        if (get_class($wordcloud) !== 'App\Models\LessonWordcloud') {
            abort(404);
        }

        $wordCounts = $wordcloud->responses()
            ->select('word', DB::raw('count(*) as count'))
            ->groupBy('word')
            ->orderByDesc('count')
            ->pluck('count', 'word')
            ->toArray();

        $wordCloudList = [];
        foreach ($wordCounts as $word => $count) {
            $wordCloudList[] = [$word, $count];
        }

        return view('student.courses.partials._wordcloud_results_ajax', compact('wordcloud', 'wordCloudList', 'wordCounts'));
    }
}
