<?php

use App\Http\Controllers;
use App\Http\Controllers\AboutController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\ContactMessageController as AdminContactMessageController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\FileDownloadController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\Instructor\AssessmentAudioUploadController;
use App\Http\Controllers\Instructor\AssessmentBankController;
use App\Http\Controllers\Instructor\AssessmentBundleController;
use App\Http\Controllers\Instructor\AssessmentImageUploadController;
use App\Http\Controllers\Instructor\AssessmentPartController;
use App\Http\Controllers\Instructor\AssessmentPreviewController;
use App\Http\Controllers\Instructor\AssessmentResultController;
use App\Http\Controllers\Instructor\CourseController;
use App\Http\Controllers\Instructor\InstructorAssignmentController;
use App\Http\Controllers\Instructor\InstructorDashboardController;
use App\Http\Controllers\Instructor\InstructorLeaderboardController;
use App\Http\Controllers\Instructor\InstructorQuizController;
use App\Http\Controllers\Instructor\InstructorRecapController;
use App\Http\Controllers\Instructor\LessonController;
use App\Http\Controllers\Instructor\LessonPointController;
use App\Http\Controllers\Instructor\ModuleController;
use App\Http\Controllers\Instructor\QuestionController;
use App\Http\Controllers\Instructor\QuestionImageController;
use App\Http\Controllers\Instructor\QuestionTopicController;
use App\Http\Controllers\Instructor\QuizQuestionController;
use App\Http\Controllers\Instructor\QuizSecurityController;
use App\Http\Controllers\Instructor\WritingReviewController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\RoleSwitchController;
use App\Http\Controllers\Shared\BadgeController;
use App\Http\Controllers\Shared\CertificateTemplateController;
use App\Http\Controllers\Shared\CouponController;
use App\Http\Controllers\Shared\CourseCategoryController;
use App\Http\Controllers\Shared\CourseEnrollmentController;
use App\Http\Controllers\Shared\InstructorApplicationController;
use App\Http\Controllers\Shared\LikertQuestionController;
use App\Http\Controllers\Shared\PublicationController;
use App\Http\Controllers\Shared\StudentStatusController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\Student\CartController;
use App\Http\Controllers\Student\CertificateController;
use App\Http\Controllers\Student\CheckoutController;
use App\Http\Controllers\Student\CourseController as StudentCourseController;
use App\Http\Controllers\Student\CourseReviewController;
use App\Http\Controllers\Student\DiamondConversionController;
use App\Http\Controllers\Student\DiamondPurchaseController;
use App\Http\Controllers\Student\GamificationController;
use App\Http\Controllers\Student\LessonDiscussionController;
use App\Http\Controllers\Student\StudentAssessmentController;
use App\Http\Controllers\Student\StudentAssignmentController;
use App\Http\Controllers\Student\StudentBadgeController;
use App\Http\Controllers\Student\StudentCertificateController;
use App\Http\Controllers\Student\StudentDashboardController;
use App\Http\Controllers\Student\StudentQuizController;
use App\Http\Controllers\Student\StudentReviewController;
use App\Http\Controllers\Student\TransactionHistoryController;
use App\Http\Controllers\Superadmin\AdminManagementController;
use App\Http\Controllers\Superadmin\ImpersonationLogController;
use App\Http\Controllers\Superadmin\PointSyncController; // Tambahkan ini
use App\Http\Controllers\Superadmin\SiteSettingController;
use App\Http\Controllers\Superadmin\SuperAdminDashboardController;
use App\Http\Controllers\TestimonialController;
use App\Http\Controllers\UserProfileController;
use App\Http\Controllers\XenditCallbackController;
use Illuminate\Http\Request; // Tambahkan ini
use Illuminate\Support\Facades\Auth; // Tambahkan ini
use Illuminate\Support\Facades\Route;

Route::get('/testimonials', [TestimonialController::class, 'index'])->name('testimonials');

// RUTE BARU UNTUK LEADERBOARD
Route::get('/courses/{course}/leaderboard', [StudentCourseController::class, 'getLeaderboard'])->name('student.course.leaderboard');
// RUTE BARU UNTUK HALAMAN PROFIL PUBLIK
Route::get('/profile/{user}', [PublicProfileController::class, 'show'])->name('profile.show');

// di dalam file routes/web.php RUTE LEADERBOARD MODULE
Route::get('/modules/{module}/leaderboard', [StudentCourseController::class, 'getModuleLeaderboard'])->name('student.module.leaderboard');

Route::post('/set-timezone', function (Request $request) {
    $request->validate(['timezone' => 'required|string']);

    // Simpan ke session (untuk tamu atau fallback)
    session(['user_timezone' => $request->timezone]);

    // JIKA USER LOGIN, SIMPAN JUGA KE DATABASE
    if (Auth::check()) {
        $user = Auth::user();
        $user->timezone = $request->timezone;
        $user->save();
    }

    return response()->json(['status' => 'success']);
})->middleware('throttle:60,1,set-timezone');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');

Route::get('/', [HomeController::class, 'index'])->name('home');
// Add a route to refresh CSRF tokens
Route::get('/csrf-refresh', [Controllers\CsrfController::class, 'refresh']);
Route::get('/courses', [CatalogController::class, 'index'])->name('courses');
Route::get('/courses/{course:slug}', [CatalogController::class, 'show'])->name('courses.show');
Route::get('/about', [AboutController::class, 'index'])->name('about');
Route::get('/contact', function () {
    return view('contact');
})->name('contact');

Route::post('/contact', [\App\Http\Controllers\ContactMessageController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('contact.store');
// Cek keaslian sertifikat (publik, dibatasi agar kode tidak bisa ditebak beruntun)
Route::get('/verifikasi-sertifikat', [\App\Http\Controllers\CertificateVerificationController::class, 'show'])
    ->middleware('throttle:30,1,certificate-verify')
    ->name('certificates.verify');
Route::get('/faqs', function () {
    return view('faq');
})->name('faqs');
Route::get('/detail-service', function () {
    return view('detail-layanan');
})->name('services.detail');

Route::post('/xendit/callback', [XenditCallbackController::class, 'handle'])
    ->middleware('throttle:60,1')
    ->name('xendit.callback');

// Laporan pelanggaran Content-Security-Policy-Report-Only dari browser (tanpa CSRF)
Route::post('/csp-report', [\App\Http\Controllers\CspReportController::class, 'store'])
    ->middleware('throttle:30,1')
    ->name('csp.report');

Route::middleware(['auth'])->group(function () {
    // "Masuk sebagai" user (ADR-017). Bukan grup role: saat stop yang login adalah target.
    Route::post('/impersonate/{user}', [ImpersonationController::class, 'start'])->middleware(['verified', 'throttle:10,1'])->name('impersonate.start');
    Route::post('/impersonate-stop', [ImpersonationController::class, 'stop'])->name('impersonate.stop');

    // File privat: dokumen lesson, tugas siswa, screenshot kuis
    Route::get('/files/lessons/{lesson}/document', [FileDownloadController::class, 'lessonDocument'])->name('files.lesson.document');
    Route::get('/files/submissions/{submission}', [FileDownloadController::class, 'submission'])->name('files.submission');
    Route::get('/files/monitoring-logs/{log}/screenshot', [FileDownloadController::class, 'screenshot'])->name('files.monitoring.screenshot');

    Route::get('/switch-role/{role}', [RoleSwitchController::class, 'switch'])->name('role.switch');

    // profile index
    Route::get('/user/profile/view', [UserProfileController::class, 'index'])->name('user.profile.index');
    Route::get('/user/profile/edit', [UserProfileController::class, 'edit'])->name('user.profile.edit');
    Route::put('/user/profile', [UserProfileController::class, 'update'])->name('user.profile.update');
    Route::get('/user/password', function () {
        return view('auth.password');
    })->name('user.password.edit');

    Route::get('/student/courses/{course:slug}', [StudentCourseController::class, 'show'])->name('student.courses.show');
    // Rute baru untuk mengambil konten pelajaran secara dinamis (AJAX)
    Route::get('/student/lessons/{lesson}/content', [StudentCourseController::class, 'getContent'])->name('student.lessons.content')->middleware('auth');

    // Halaman perkenalan sebelum memulai kuis
    Route::get('/student/quiz/{quiz}/start', [StudentQuizController::class, 'start'])->name('student.quiz.start');

    // Aksi untuk memulai kuis dan membuat 'attempt'
    Route::post('/student/quiz/{quiz}/begin', [StudentQuizController::class, 'begin'])->name('student.quiz.begin');

    // Halaman utama pengerjaan kuis
    Route::get('/student/quiz/attempt/{attempt}', [StudentQuizController::class, 'take'])->middleware('prevent.caching')->name('student.quiz.take');

    // Aksi untuk mengirimkan semua jawaban
    Route::post('/student/quiz/attempt/{attempt}/submit', [StudentQuizController::class, 'submit'])->name('student.quiz.submit');

    // Halaman untuk menampilkan hasil akhir kuis
    Route::get('/student/quiz/attempt/{attempt}/result', [StudentQuizController::class, 'result'])->name('student.quiz.result');

    // RUTE UNTUK LOG TAB VIOLATION
    Route::post('/student/quiz/attempt/{attempt}/log-tab-violation', [StudentQuizController::class, 'logTabViolation'])->middleware('throttle:30,1,quiz-tab')->name('student.quiz.log_tab_violation');

    // RUTE UNTUK LOG CAMERA VIOLATION
    Route::post('/student/quiz/attempt/{attempt}/log-camera-violation', [StudentQuizController::class, 'logCameraViolation'])->middleware('throttle:30,1,quiz-camera')->name('student.quiz.log_camera_violation');

    // Assessment siswa (IELTS/TOEFL/TOEIC). Kepemilikan attempt dan akses lesson dicek di controller.
    Route::get('/student/assessments/{assessment}/start', [StudentAssessmentController::class, 'start'])->name('student.assessment.start');
    Route::post('/student/assessments/{assessment}/begin', [StudentAssessmentController::class, 'begin'])->middleware('throttle:10,1,assessment-begin')->name('student.assessment.begin');
    Route::prefix('/student/assessment-attempts/{attempt}')->name('student.assessment.')->group(function () {
        Route::get('/', [StudentAssessmentController::class, 'take'])->middleware('prevent.caching')->name('take');
        Route::patch('/answers', [StudentAssessmentController::class, 'saveAnswers'])->middleware('throttle:120,1,assessment-answers')->name('answers');
        Route::post('/parts/{part}/enter', [StudentAssessmentController::class, 'enterPart'])->whereNumber('part')->middleware('throttle:60,1,assessment-part')->name('part.enter');
        Route::post('/parts/{part}/finish', [StudentAssessmentController::class, 'finishPart'])->whereNumber('part')->middleware('throttle:60,1,assessment-part')->name('part.finish');
        Route::post('/bundles/{bundle}/audio', [StudentAssessmentController::class, 'startAudio'])->middleware('throttle:30,1,assessment-audio-start')->name('audio.start');
        Route::get('/bundles/{bundle}/audio', [StudentAssessmentController::class, 'playAudio'])->middleware('signed')->name('audio.play');
        Route::post('/parts/{part}/audio', [StudentAssessmentController::class, 'startPartAudio'])->whereNumber('part')->middleware('throttle:30,1,assessment-audio-start')->name('part.audio.start');
        Route::get('/parts/{part}/audio', [StudentAssessmentController::class, 'playPartAudio'])->whereNumber('part')->middleware('signed')->name('part.audio.play');
        Route::post('/submit', [StudentAssessmentController::class, 'submit'])->middleware('throttle:10,1,assessment-submit')->name('submit');
        Route::post('/tab-violation', [StudentAssessmentController::class, 'logTabViolation'])->middleware('throttle:30,1,assessment-tab')->name('tab_violation');
        Route::get('/result', [StudentAssessmentController::class, 'result'])->name('result');
    });
});

// * group route for superadmin
Route::middleware(['auth', 'verified', 'role:superadmin'])->group(function () {
    Route::get('/superadmin/contact-messages', [AdminContactMessageController::class, 'index'])->name('superadmin.contact-messages.index');
    Route::get('/superadmin/contact-messages/{contactMessage}', [AdminContactMessageController::class, 'show'])->name('superadmin.contact-messages.show');
    Route::post('/superadmin/contact-messages/{contactMessage}/reply', [AdminContactMessageController::class, 'reply'])->name('superadmin.contact-messages.reply');

    // Template sertifikat (versi, aktifkan, pratinjau PDF)
    Route::get('/superadmin/certificate-templates', [CertificateTemplateController::class, 'index'])->name('superadmin.certificate-templates.index');
    Route::get('/superadmin/certificate-templates/create', [CertificateTemplateController::class, 'create'])->name('superadmin.certificate-templates.create');
    Route::post('/superadmin/certificate-templates', [CertificateTemplateController::class, 'store'])->name('superadmin.certificate-templates.store');
    Route::post('/superadmin/certificate-templates/preview', [CertificateTemplateController::class, 'previewDraft'])->middleware('throttle:20,1,cert-preview')->name('superadmin.certificate-templates.preview-draft');
    Route::patch('/superadmin/certificate-templates/deactivate', [CertificateTemplateController::class, 'deactivateAll'])->name('superadmin.certificate-templates.deactivate');
    Route::get('/superadmin/certificate-templates/{template}/edit', [CertificateTemplateController::class, 'edit'])->whereNumber('template')->name('superadmin.certificate-templates.edit');
    Route::get('/superadmin/certificate-templates/{template}/preview', [CertificateTemplateController::class, 'preview'])->whereNumber('template')->name('superadmin.certificate-templates.preview');
    Route::patch('/superadmin/certificate-templates/{template}/activate', [CertificateTemplateController::class, 'activate'])->whereNumber('template')->name('superadmin.certificate-templates.activate');
    Route::delete('/superadmin/certificate-templates/{template}', [CertificateTemplateController::class, 'destroy'])->whereNumber('template')->name('superadmin.certificate-templates.destroy');

    Route::get('/dashboard', [SuperAdminDashboardController::class, 'index'])->name('superadmin.dashboard');
    Route::get('/dashboard/search/instructors', [SuperAdminDashboardController::class, 'searchInstructors'])->name('superadmin.dashboard.search.instructors');
    Route::get('/dashboard/search/categories', [SuperAdminDashboardController::class, 'searchCategories'])->name('superadmin.dashboard.search.categories');

    Route::get('/superadmin/instructor-application', [InstructorApplicationController::class, 'index'])->name('superadmin.instructor-application.index');
    Route::patch('/superadmin/applications/{application}/approve', [InstructorApplicationController::class, 'approve'])->name('superadmin.instructor-applications.approve');
    Route::patch('/superadmin/applications/{application}/reject', [InstructorApplicationController::class, 'reject'])->name('superadmin.instructor-applications.reject');
    Route::patch('/superadmin/applications/{application}/deactive', [InstructorApplicationController::class, 'deactive'])->name('superadmin.instructor-applications.deactive');
    Route::patch('/superadmin/applications/{application}/reactivate', [InstructorApplicationController::class, 'reactivate'])->name('superadmin.instructor-applications.reactivate');

    Route::get('/superadmin/student-management', [StudentStatusController::class, 'index'])->name('superadmin.manajemen-student.index');
    Route::patch('/superadmin/student-management/{student_status_data}/deactive', [StudentStatusController::class, 'deactive'])->name('superadmin.manajemen-student.deactive');
    Route::patch('/superadmin/student-management/{student_status_data}/reactivate', [StudentStatusController::class, 'reactivate'])->name('superadmin.manajemen-student.reactivate');

    Route::get('/superadmin/publication', [PublicationController::class, 'index'])->name('superadmin.publication.index');
    Route::patch('/superadmin/publication/{course}/publish', [PublicationController::class, 'publish'])->name('superadmin.publication.publish');
    Route::patch('/superadmin/publication/{course}/reject', [PublicationController::class, 'reject'])->name('superadmin.publication.reject');

    // --- Rute untuk Manajemen Kupon ---
    Route::get('/superadmin/coupons', [CouponController::class, 'index'])->name('superadmin.coupons.index');
    Route::get('/superadmin/coupons/create', [CouponController::class, 'create'])->name('superadmin.coupons.create');
    Route::post('/superadmin/coupons', [CouponController::class, 'store'])->name('superadmin.coupons.store');
    Route::get('/superadmin/coupons/{coupon}/edit', [CouponController::class, 'edit'])->name('superadmin.coupons.edit');
    Route::put('/superadmin/coupons/{coupon}', [CouponController::class, 'update'])->name('superadmin.coupons.update');
    Route::delete('/superadmin/coupons/{coupon}', [CouponController::class, 'destroy'])->name('superadmin.coupons.destroy');

    // --- Rute untuk Pengaturan Situs ---
    Route::get('/superadmin/settings', [SiteSettingController::class, 'edit'])->name('superadmin.settings.edit');
    Route::put('/superadmin/settings', [SiteSettingController::class, 'update'])->name('superadmin.settings.update');

    // --- Rute untuk Manajemen Pertanyaan Skala Likert ---
    Route::get('/superadmin/likert-questions', [LikertQuestionController::class, 'index'])->name('superadmin.likert-questions.index');
    Route::get('/superadmin/likert-questions/create', [LikertQuestionController::class, 'create'])->name('superadmin.likert-questions.create');
    Route::post('/superadmin/likert-questions', [LikertQuestionController::class, 'store'])->name('superadmin.likert-questions.store');
    Route::get('/superadmin/likert-questions/{likertQuestion}/edit', [LikertQuestionController::class, 'edit'])->name('superadmin.likert-questions.edit');
    Route::put('/superadmin/likert-questions/{likertQuestion}', [LikertQuestionController::class, 'update'])->name('superadmin.likert-questions.update');
    Route::delete('/superadmin/likert-questions/{likertQuestion}', [LikertQuestionController::class, 'destroy'])->name('superadmin.likert-questions.destroy');

    // Badge berbasis aturan (syarat disusun admin tanpa kode)
    Route::get('/superadmin/badges', [BadgeController::class, 'index'])->name('superadmin.badges.index');
    Route::get('/superadmin/badges/create', [BadgeController::class, 'create'])->name('superadmin.badges.create');
    Route::post('/superadmin/badges', [BadgeController::class, 'store'])->name('superadmin.badges.store');
    Route::post('/superadmin/badges/preview-count', [BadgeController::class, 'previewCount'])->middleware('throttle:30,1,badge-preview')->name('superadmin.badges.preview-count');
    Route::get('/superadmin/badges/{badge}/edit', [BadgeController::class, 'edit'])->name('superadmin.badges.edit');
    Route::put('/superadmin/badges/{badge}', [BadgeController::class, 'update'])->name('superadmin.badges.update');
    Route::delete('/superadmin/badges/{badge}', [BadgeController::class, 'destroy'])->name('superadmin.badges.destroy');
    Route::post('/superadmin/badges/{badge}/duplicate', [BadgeController::class, 'duplicate'])->name('superadmin.badges.duplicate');
    Route::post('/superadmin/badges/{badge}/backfill', [BadgeController::class, 'backfill'])->middleware('throttle:5,1,badge-backfill')->name('superadmin.badges.backfill');

    // --- RUTE BARU UNTUK KELOLA USER KURSUS ---
    Route::get('/superadmin/course-enrollments', [CourseEnrollmentController::class, 'index'])->name('superadmin.course-enrollments.index');
    Route::get('/superadmin/course-enrollments/{course}', [CourseEnrollmentController::class, 'show'])->name('superadmin.course-enrollments.show');
    Route::get('/superadmin/course-enrollments/{course}/add', [CourseEnrollmentController::class, 'create'])->name('superadmin.course-enrollments.create');
    Route::post('/superadmin/course-enrollments/{course}', [CourseEnrollmentController::class, 'store'])->name('superadmin.course-enrollments.store');
    Route::delete('/superadmin/course-enrollments/{course}/remove', [CourseEnrollmentController::class, 'destroy'])->name('superadmin.course-enrollments.destroy');

    // --- RUTE BARU UNTUK MANAJEMEN KATEGORI KURSUS ---
    Route::resource('/superadmin/course-categories', CourseCategoryController::class, [
        'as' => 'superadmin',
    ])->except(['show']);

    // --- RUTE BARU UNTUK MANAJEMEN ADMIN ---
    Route::resource('/superadmin/admins', AdminManagementController::class, [
        'as' => 'superadmin',
    ])->except(['show']);
    Route::get('/superadmin/impersonation-logs', [ImpersonationLogController::class, 'index'])->name('superadmin.impersonation-logs.index');

    // --- RUTE SINKRONISASI POIN ---
    Route::get('/superadmin/point-sync', [PointSyncController::class, 'index'])->name('superadmin.point-sync.index');
    Route::get('/superadmin/point-sync/instructor/{instructor}', [PointSyncController::class, 'showCourses'])->name('superadmin.point-sync.courses');
    Route::get('/superadmin/point-sync/courses/{course}/mass-sync', [PointSyncController::class, 'massSyncPreview'])->name('superadmin.point-sync.mass-sync.preview');
    Route::post('/superadmin/point-sync/courses/{course}/mass-sync', [PointSyncController::class, 'massSyncExecute'])->name('superadmin.point-sync.mass-sync.execute');
    Route::get('/superadmin/point-sync/courses/{course}/students/{student}/progress', [PointSyncController::class, 'studentProgress'])->name('superadmin.point-sync.student-progress');
    Route::post('/superadmin/point-sync/courses/{course}/students/{student}/sync', [PointSyncController::class, 'syncPoints'])->name('superadmin.point-sync.sync-points');
});

// * group route for admin
Route::middleware(['auth', 'verified', 'role:admin'])->group(function () {
    Route::get('/admin/contact-messages', [AdminContactMessageController::class, 'index'])->name('admin.contact-messages.index');
    Route::get('/admin/contact-messages/{contactMessage}', [AdminContactMessageController::class, 'show'])->name('admin.contact-messages.show');
    Route::post('/admin/contact-messages/{contactMessage}/reply', [AdminContactMessageController::class, 'reply'])->name('admin.contact-messages.reply');

    // Template sertifikat (versi, aktifkan, pratinjau PDF)
    Route::get('/admin/certificate-templates', [CertificateTemplateController::class, 'index'])->name('admin.certificate-templates.index');
    Route::get('/admin/certificate-templates/create', [CertificateTemplateController::class, 'create'])->name('admin.certificate-templates.create');
    Route::post('/admin/certificate-templates', [CertificateTemplateController::class, 'store'])->name('admin.certificate-templates.store');
    Route::post('/admin/certificate-templates/preview', [CertificateTemplateController::class, 'previewDraft'])->middleware('throttle:20,1,cert-preview')->name('admin.certificate-templates.preview-draft');
    Route::patch('/admin/certificate-templates/deactivate', [CertificateTemplateController::class, 'deactivateAll'])->name('admin.certificate-templates.deactivate');
    Route::get('/admin/certificate-templates/{template}/edit', [CertificateTemplateController::class, 'edit'])->whereNumber('template')->name('admin.certificate-templates.edit');
    Route::get('/admin/certificate-templates/{template}/preview', [CertificateTemplateController::class, 'preview'])->whereNumber('template')->name('admin.certificate-templates.preview');
    Route::patch('/admin/certificate-templates/{template}/activate', [CertificateTemplateController::class, 'activate'])->whereNumber('template')->name('admin.certificate-templates.activate');
    Route::delete('/admin/certificate-templates/{template}', [CertificateTemplateController::class, 'destroy'])->whereNumber('template')->name('admin.certificate-templates.destroy');

    // Badge berbasis aturan (syarat disusun admin tanpa kode)
    Route::get('/admin/badges', [BadgeController::class, 'index'])->name('admin.badges.index');
    Route::get('/admin/badges/create', [BadgeController::class, 'create'])->name('admin.badges.create');
    Route::post('/admin/badges', [BadgeController::class, 'store'])->name('admin.badges.store');
    Route::post('/admin/badges/preview-count', [BadgeController::class, 'previewCount'])->middleware('throttle:30,1,badge-preview')->name('admin.badges.preview-count');
    Route::get('/admin/badges/{badge}/edit', [BadgeController::class, 'edit'])->name('admin.badges.edit');
    Route::put('/admin/badges/{badge}', [BadgeController::class, 'update'])->name('admin.badges.update');
    Route::delete('/admin/badges/{badge}', [BadgeController::class, 'destroy'])->name('admin.badges.destroy');
    Route::post('/admin/badges/{badge}/duplicate', [BadgeController::class, 'duplicate'])->name('admin.badges.duplicate');
    Route::post('/admin/badges/{badge}/backfill', [BadgeController::class, 'backfill'])->middleware('throttle:5,1,badge-backfill')->name('admin.badges.backfill');

    Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard');
    Route::get('/admin/dashboard/search/instructors', [AdminDashboardController::class, 'searchInstructors'])->name('dashboard.search.instructors');
    Route::get('/admin/dashboard/search/categories', [AdminDashboardController::class, 'searchCategories'])->name('dashboard.search.categories');

    Route::get('/admin/instructor-application', [InstructorApplicationController::class, 'index'])->name('admin.instructor-application.index');
    Route::patch('/admin/applications/{application}/approve', [InstructorApplicationController::class, 'approve'])->name('admin.instructor-applications.approve');
    Route::patch('/admin/applications/{application}/reject', [InstructorApplicationController::class, 'reject'])->name('admin.instructor-applications.reject');
    Route::patch('/admin/applications/{application}/deactive', [InstructorApplicationController::class, 'deactive'])->name('admin.instructor-applications.deactive');
    Route::patch('/admin/applications/{application}/reactivate', [InstructorApplicationController::class, 'reactivate'])->name('admin.instructor-applications.reactivate');

    Route::get('/admin/student-management', [StudentStatusController::class, 'index'])->name('admin.manajemen-student.index');
    Route::patch('/admin/student-management/{student_status_data}/deactive', [StudentStatusController::class, 'deactive'])->name('admin.manajemen-student.deactive');
    Route::patch('/admin/student-management/{student_status_data}/reactivate', [StudentStatusController::class, 'reactivate'])->name('admin.manajemen-student.reactivate');

    Route::get('/admin/publication', [PublicationController::class, 'index'])->name('admin.publication.index');
    Route::patch('/admin/publication/{course}/publish', [PublicationController::class, 'publish'])->name('admin.publication.publish');
    Route::patch('/admin/publication/{course}/reject', [PublicationController::class, 'reject'])->name('admin.publication.reject');

    // --- Rute untuk Manajemen Kupon ---
    Route::get('/admin/coupons', [CouponController::class, 'index'])->name('admin.coupons.index');
    Route::get('/admin/coupons/create', [CouponController::class, 'create'])->name('admin.coupons.create');
    Route::post('/admin/coupons', [CouponController::class, 'store'])->name('admin.coupons.store');
    Route::get('/admin/coupons/{coupon}/edit', [CouponController::class, 'edit'])->name('admin.coupons.edit');
    Route::put('/admin/coupons/{coupon}', [CouponController::class, 'update'])->name('admin.coupons.update');
    Route::delete('/admin/coupons/{coupon}', [CouponController::class, 'destroy'])->name('admin.coupons.destroy');

    // --- Rute untuk Manajemen Pertanyaan Skala Likert ---
    Route::get('/admin/likert-questions', [LikertQuestionController::class, 'index'])->name('admin.likert-questions.index');
    Route::get('/admin/likert-questions/create', [LikertQuestionController::class, 'create'])->name('admin.likert-questions.create');
    Route::post('/admin/likert-questions', [LikertQuestionController::class, 'store'])->name('admin.likert-questions.store');
    Route::get('/admin/likert-questions/{likertQuestion}/edit', [LikertQuestionController::class, 'edit'])->name('admin.likert-questions.edit');
    Route::put('/admin/likert-questions/{likertQuestion}', [LikertQuestionController::class, 'update'])->name('admin.likert-questions.update');
    Route::delete('/admin/likert-questions/{likertQuestion}', [LikertQuestionController::class, 'destroy'])->name('admin.likert-questions.destroy');

    // --- RUTE BARU UNTUK KELOLA USER KURSUS ---
    Route::get('/admin/course-enrollments', [CourseEnrollmentController::class, 'index'])->name('admin.course-enrollments.index');
    Route::get('/admin/course-enrollments/{course}', [CourseEnrollmentController::class, 'show'])->name('admin.course-enrollments.show');
    Route::get('/admin/course-enrollments/{course}/add', [CourseEnrollmentController::class, 'create'])->name('admin.course-enrollments.create');
    Route::post('/admin/course-enrollments/{course}', [CourseEnrollmentController::class, 'store'])->name('admin.course-enrollments.store');
    Route::delete('/admin/course-enrollments/{course}/remove', [CourseEnrollmentController::class, 'destroy'])->name('admin.course-enrollments.destroy');

    // --- RUTE BARU UNTUK MANAJEMEN KATEGORI KURSUS ---
    Route::resource('/admin/course-categories', CourseCategoryController::class, [
        'as' => 'admin',
    ])->except(['show']);

    // --- RUTE SINKRONISASI POIN (ADMIN) ---
    Route::get('/admin/point-sync', [PointSyncController::class, 'index'])->name('admin.point-sync.index');
    Route::get('/admin/point-sync/instructor/{instructor}', [PointSyncController::class, 'showCourses'])->name('admin.point-sync.courses');
    Route::get('/admin/point-sync/courses/{course}/mass-sync', [PointSyncController::class, 'massSyncPreview'])->name('admin.point-sync.mass-sync.preview');
    Route::post('/admin/point-sync/courses/{course}/mass-sync', [PointSyncController::class, 'massSyncExecute'])->name('admin.point-sync.mass-sync.execute');
    Route::get('/admin/point-sync/courses/{course}/students/{student}/progress', [PointSyncController::class, 'studentProgress'])->name('admin.point-sync.student-progress');
    Route::post('/admin/point-sync/courses/{course}/students/{student}/sync', [PointSyncController::class, 'syncPoints'])->name('admin.point-sync.sync-points');

    // --- RUTE PENGATURAN SITUS (ADMIN) ---
    Route::get('/admin/settings', [SiteSettingController::class, 'edit'])->name('admin.settings.edit');
    Route::put('/admin/settings', [SiteSettingController::class, 'update'])->name('admin.settings.update');
});

// Group route for instructor
Route::middleware(['auth', 'verified', 'role:instructor'])->group(function () {

    // Status-specific instructor routes
    Route::view('/instructor/pending', 'auth.pending-instructor')->name('instructor.pending');
    Route::view('/instructor/deactive', 'auth.deactive-instructor')->name('instructor.deactive');
    Route::view('/instructor/rejected', 'auth.rejected-instructor')->name('instructor.rejected');

    // Routes for APPROVED instructors
    Route::middleware(['checkInstructorStatus'])->group(function () {

        // MENJADI rute ini:
        Route::get('/instructor/dashboard', [InstructorDashboardController::class, 'index'])->name('instructor.dashboard');

        // Explicitly defined routes for Question Topics (as per user request)
        Route::get('/instructor/question-topics', [QuestionTopicController::class, 'index'])->name('instructor.question-bank.topics.index');
        Route::get('/instructor/question-topics/create', [QuestionTopicController::class, 'create'])->name('instructor.question-bank.topics.create');
        Route::post('/instructor/question-topics', [QuestionTopicController::class, 'store'])->name('instructor.question-bank.topics.store');
        Route::get('/instructor/question-topics/{topic}', [QuestionTopicController::class, 'show'])->name('instructor.question-bank.topics.show');
        Route::get('/instructor/question-topics/{topic}/edit', [QuestionTopicController::class, 'edit'])->name('instructor.question-bank.topics.edit');
        Route::put('/instructor/question-topics/{topic}', [QuestionTopicController::class, 'update'])->name('instructor.question-bank.topics.update');
        Route::patch('/instructor/question-topics/{topic}', [QuestionTopicController::class, 'update']); // Patch route for update
        Route::delete('/instructor/question-topics/{topic}', [QuestionTopicController::class, 'destroy'])->name('instructor.question-bank.topics.destroy');

        // Bank Soal Assessment (topik dengan bank = assessment), terpisah dari Bank Soal Kuis
        Route::prefix('/instructor/assessment-bank')->name('instructor.assessment-bank.')->group(function () {
            Route::get('/topics', [AssessmentBankController::class, 'index'])->name('topics.index');
            Route::get('/topics/create', [AssessmentBankController::class, 'create'])->name('topics.create');
            Route::post('/topics', [AssessmentBankController::class, 'store'])->name('topics.store');
            Route::get('/topics/{topic}/edit', [AssessmentBankController::class, 'edit'])->name('topics.edit');
            Route::put('/topics/{topic}', [AssessmentBankController::class, 'update'])->name('topics.update');
            Route::delete('/topics/{topic}', [AssessmentBankController::class, 'destroy'])->name('topics.destroy');

            Route::get('/topics/{topic}/bundles', [AssessmentBundleController::class, 'index'])->name('bundles.index');
            Route::get('/topics/{topic}/bundles/create', [AssessmentBundleController::class, 'create'])->name('bundles.create');
            Route::post('/topics/{topic}/bundles', [AssessmentBundleController::class, 'store'])->name('bundles.store');
            Route::get('/bundles/{bundle}/edit', [AssessmentBundleController::class, 'edit'])->name('bundles.edit');
            Route::put('/bundles/{bundle}', [AssessmentBundleController::class, 'update'])->name('bundles.update');
            Route::post('/bundles/{bundle}/duplicate', [AssessmentBundleController::class, 'duplicate'])->name('bundles.duplicate');
            Route::delete('/bundles/{bundle}', [AssessmentBundleController::class, 'destroy'])->name('bundles.destroy');
            Route::get('/bundles/{bundle}/audio', [AssessmentBundleController::class, 'audio'])->name('bundles.audio');

            // Pratinjau (Run 9b): tanpa simpan. Editor mengirim data form yang belum disimpan.
            Route::post('/topics/{topic}/bundles/preview', [AssessmentPreviewController::class, 'draft'])->middleware('throttle:60,1,assessment-preview')->name('bundles.preview');
            Route::get('/bundles/{bundle}/preview', [AssessmentPreviewController::class, 'showBundle'])->name('bundles.preview.show');
            Route::post('/bundles/{bundle}/preview', [AssessmentPreviewController::class, 'gradeBundle'])->middleware('throttle:60,1,assessment-preview')->name('bundles.preview.grade');
        });

        // Kelola Soal Assessment: part, bundle per part, tabel konversi (pemilik kursus)
        Route::prefix('/instructor/assessments/{assessment}')->name('instructor.assessments.')->group(function () {
            Route::get('/manage', [AssessmentPartController::class, 'manage'])->name('manage');
            Route::post('/parts', [AssessmentPartController::class, 'storePart'])->name('parts.store');
            Route::post('/parts/reorder', [AssessmentPartController::class, 'reorderParts'])->name('parts.reorder');
            Route::put('/parts/{part}', [AssessmentPartController::class, 'updatePart'])->whereNumber('part')->name('parts.update');
            Route::get('/parts/{part}/audio', [AssessmentPartController::class, 'audio'])->whereNumber('part')->name('parts.audio');
            Route::delete('/parts/{part}', [AssessmentPartController::class, 'destroyPart'])->whereNumber('part')->name('parts.destroy');
            Route::put('/parts/{part}/bundles', [AssessmentPartController::class, 'syncBundles'])->whereNumber('part')->name('parts.bundles.sync');
            Route::put('/conversion', [AssessmentPartController::class, 'updateConversion'])->name('conversion.update');
            Route::get('/preview', [AssessmentPreviewController::class, 'showAssessment'])->name('preview');
            Route::post('/preview', [AssessmentPreviewController::class, 'gradeAssessment'])->middleware('throttle:60,1,assessment-preview')->name('preview.grade');
            Route::get('/writing', [WritingReviewController::class, 'index'])->name('writing.index');
            Route::get('/writing/{answer}', [WritingReviewController::class, 'show'])->whereNumber('answer')->name('writing.show');
            Route::post('/writing/{answer}/approve', [WritingReviewController::class, 'approve'])->whereNumber('answer')->name('writing.approve');
            Route::post('/writing/{answer}/retry-ai', [WritingReviewController::class, 'retryAi'])->whereNumber('answer')->middleware('throttle:15,1,writing-retry-ai')->name('writing.retry_ai');
            Route::get('/results', [AssessmentResultController::class, 'index'])->name('results.index');
            Route::get('/results/export', [AssessmentResultController::class, 'export'])->name('results.export');
            Route::get('/results/{attempt}', [AssessmentResultController::class, 'show'])->name('results.show');
            Route::post('/results/{attempt}/answers/{answer}/accept', [AssessmentResultController::class, 'acceptFillAnswer'])->whereNumber('answer')->name('results.accept_fill');
        });

        // Unggah audio bundle bertahap (potongan 2 MB), disimpan privat
        Route::prefix('/instructor/assessment-audio/uploads')->name('instructor.assessment-audio.uploads.')
            ->middleware('throttle:60,1,assessment-audio')->group(function () {
                Route::post('/', [AssessmentAudioUploadController::class, 'store'])->name('store');
                Route::post('/{upload}/chunks/{index}', [AssessmentAudioUploadController::class, 'chunk'])
                    ->whereUuid('upload')->whereNumber('index')->name('chunks.store');
                Route::post('/{upload}/complete', [AssessmentAudioUploadController::class, 'complete'])
                    ->whereUuid('upload')->name('complete');
                Route::get('/staged/{token}', [AssessmentAudioUploadController::class, 'staged'])
                    ->where('token', '[A-Za-z0-9]{40}')->name('staged');
            });

        // Unggah gambar sementara untuk bundle Assessment
        Route::prefix('/instructor/assessment-images/uploads')->name('instructor.assessment-images.uploads.')
            ->middleware('throttle:60,1,assessment-image')->group(function () {
                Route::post('/', [AssessmentImageUploadController::class, 'store'])->name('store');
                Route::get('/staged/{token}', [AssessmentImageUploadController::class, 'staged'])
                    ->where('token', '[A-Za-z0-9]{40}')->name('staged');
            });

        // Image upload for the rich text question editor
        Route::post('/instructor/question-images', QuestionImageController::class)
            ->middleware('throttle:30,1')->name('instructor.question-bank.images.store');

        // Custom route for cloning a question
        Route::post('questions/{question}/clone', [QuestionController::class, 'clone'])->name('instructor.question-bank.questions.clone');

        // Explicitly defined routes for Questions (as per user request)
        // Nested routes for index, create, store
        Route::get('/instructor/question-topics/{topic}/questions', [QuestionController::class, 'index'])->name('instructor.question-bank.questions.index');
        Route::get('/instructor/question-topics/{topic}/questions/create', [QuestionController::class, 'create'])->name('instructor.question-bank.questions.create');
        Route::post('/instructor/question-topics/{topic}/questions', [QuestionController::class, 'store'])->name('instructor.question-bank.questions.store');

        // Shallow routes for show, edit, update, destroy
        Route::get('/questions/{question}', [QuestionController::class, 'show'])->name('instructor.question-bank.questions.show');
        Route::get('/questions/{question}/edit', [QuestionController::class, 'edit'])->name('instructor.question-bank.questions.edit');
        Route::put('/questions/{question}', [QuestionController::class, 'update'])->name('instructor.question-bank.questions.update');
        Route::patch('/questions/{question}', [QuestionController::class, 'update']); // Patch route for update
        Route::delete('/questions/{question}', [QuestionController::class, 'destroy'])->name('instructor.question-bank.questions.destroy');

        // GET /instructor/courses -> List all courses
        Route::get('/instructor/courses', [CourseController::class, 'index'])->name('instructor.courses.index');

        // GET /instructor/courses/create -> Show create form
        Route::get('/instructor/courses/create', [CourseController::class, 'create'])->name('instructor.courses.create');

        // POST /instructor/courses -> Store new course
        Route::post('/instructor/courses', [CourseController::class, 'store'])->name('instructor.courses.store');

        // GET /instructor/courses/{course} -> Show a single course
        Route::get('/instructor/courses/{course}', [CourseController::class, 'show'])->name('instructor.courses.show');

        // GET /instructor/courses/{course}/edit -> Show edit form
        Route::get('/instructor/courses/{course}/edit', [CourseController::class, 'edit'])->name('instructor.courses.edit');

        // PUT /instructor/courses/{course} -> Update a course
        Route::put('/instructor/courses/{course}', [CourseController::class, 'update'])->name('instructor.courses.update');

        // DELETE /instructor/courses/{course} -> Delete a course
        Route::delete('/instructor/courses/{course}', [CourseController::class, 'destroy'])->name('instructor.courses.destroy');

        // List all modules for a course & handle reordering
        Route::get('/instructor/courses/{course}/modules', [ModuleController::class, 'index'])->name('instructor.courses.modules.index');
        Route::post('/instructor/courses/{course}/modules/reorder', [ModuleController::class, 'reorder'])->name('instructor.courses.modules.reorder');

        // Create and Store a new module for a course
        Route::get('/instructor/courses/{course}/modules/create', [ModuleController::class, 'create'])->name('instructor.courses.modules.create');
        Route::post('/instructor/courses/{course}/modules', [ModuleController::class, 'store'])->name('instructor.courses.modules.store');

        // Edit, Update, and Destroy a specific module (shallow routes)
        Route::get('/instructor/modules/{module}/edit', [ModuleController::class, 'edit'])->name('instructor.modules.edit');
        Route::put('/instructor/modules/{module}', [ModuleController::class, 'update'])->name('instructor.modules.update');
        Route::delete('/instructor/modules/{module}', [ModuleController::class, 'destroy'])->name('instructor.modules.destroy');

        // Halaman untuk menampilkan daftar semua pengumpulan tugas untuk satu pelajaran
        Route::get('/instructor/assignments/{assignment}/submissions', [InstructorAssignmentController::class, 'index'])->name('instructor.assignment.submissions');

        // Aksi untuk menyimpan nilai dan feedback
        Route::post('/submissions/{submission}/grade', [InstructorAssignmentController::class, 'grade'])->name('instructor.submission.grade');

        // Aksi untuk meminta revisi masal
        Route::post('/instructor/assignments/{assignment}/submissions/bulk-revision', [InstructorAssignmentController::class, 'bulkRevise'])->name('instructor.assignment.submissions.bulk_revision');

        // --- Routes untuk Mengelola Pelajaran (Lessons) dalam sebuah Modul ---

        // Menampilkan daftar pelajaran & menangani pengurutan
        Route::get('/instructor/modules/{module}/lessons', [LessonController::class, 'index'])->name('instructor.modules.lessons.index');
        Route::post('/instructor/modules/{module}/lessons/reorder', [LessonController::class, 'reorder'])->name('instructor.modules.lessons.reorder');

        // Membuat (Create) dan Menyimpan (Store) pelajaran baru
        Route::get('/instructor/modules/{module}/lessons/create', [LessonController::class, 'create'])->name('instructor.modules.lessons.create');
        Route::post('/instructor/modules/{module}/lessons', [LessonController::class, 'store'])->name('instructor.modules.lessons.store');
        Route::get('/instructor/lessons/{lesson}/polling/results', [LessonController::class, 'pollingResults'])->name('instructor.lessons.polling.results');
        Route::patch('/instructor/lessons/{lesson}/polling/toggle-status', [LessonController::class, 'togglePollingStatus'])->name('instructor.lessons.polling.toggle_status');
        Route::get('/instructor/lessons/{lesson}/wordcloud/results', [LessonController::class, 'wordcloudResults'])->name('instructor.lessons.wordcloud.results');
        Route::patch('/instructor/lessons/{lesson}/wordcloud/toggle-status', [LessonController::class, 'toggleWordcloudStatus'])->name('instructor.lessons.wordcloud.toggle_status');

        // Mengedit (Edit), Memperbarui (Update), dan Menghapus (Destroy) pelajaran (rute dangkal/shallow)
        Route::get('/instructor/lessons/{lesson}/edit', [LessonController::class, 'edit'])->name('instructor.lessons.edit');
        Route::put('/instructor/lessons/{lesson}', [LessonController::class, 'update'])->name('instructor.lessons.update');
        Route::delete('/instructor/lessons/{lesson}', [LessonController::class, 'destroy'])->name('instructor.lessons.destroy');

        // --- Routes untuk Mengelola Soal di dalam sebuah Kuis ---

        // Halaman utama yang menampilkan daftar soal dalam kuis
        Route::get('/instructor/quizzes/{quiz}/manage-questions', [QuizQuestionController::class, 'index'])->name('instructor.quizzes.manage_questions');

        // Halaman untuk memilih soal dari Bank Soal
        Route::get('/instructor/quizzes/{quiz}/browse-bank', [QuizQuestionController::class, 'browseBank'])->name('instructor.quizzes.browse_bank');

        // Menyimpan soal yang dipilih dari Bank Soal ke dalam kuis
        Route::post('/instructor/quizzes/{quiz}/attach-questions', [QuizQuestionController::class, 'attachQuestions'])->name('instructor.quizzes.attach_questions');

        // Menghapus satu soal dari kuis
        Route::delete('/instructor/quizzes/{quiz}/detach-question/{question}', [QuizQuestionController::class, 'detachQuestion'])->name('instructor.quizzes.detach_question');

        // Menghapus beberapa soal terpilih dari kuis sekaligus
        Route::delete('/instructor/quizzes/{quiz}/detach-questions', [QuizQuestionController::class, 'detachQuestions'])->name('instructor.quizzes.detach_questions');

        Route::patch('/instructor/courses/{course}/submit-review', [CourseController::class, 'submitForReview'])->name('instructor.courses.submit_review');
        Route::patch('/instructor/courses/{course}/make-private', [CourseController::class, 'makePrivate'])->name('instructor.courses.make_private');

        Route::get('/instructor/lesson-points/{lesson}/manage', [LessonPointController::class, 'index'])->name('instructor.lesson_points.manage');
        Route::post('/instructor/lesson-points/{lesson}/award', [LessonPointController::class, 'award'])->name('instructor.lesson_points.award');

        // --- RUTE BARU UNTUK LEADERBOARD INSTRUKTUR ---
        Route::get('/instructor/courses/{course}/leaderboard', [InstructorLeaderboardController::class, 'courseLeaderboard'])->name('instructor.course.leaderboard');
        Route::get('/instructor/modules/{module}/leaderboard', [InstructorLeaderboardController::class, 'moduleLeaderboard'])->name('instructor.module.leaderboard');

        // Halaman untuk menampilkan daftar semua hasil/percobaan untuk sebuah kuis
        Route::get('/instructor/quizzes/{quiz}/results', [InstructorQuizController::class, 'showResults'])->name('instructor.quiz.results');

        // Halaman untuk mereview jawaban detail dari satu percobaan kuis
        Route::get('/instructor/quiz-attempts/{attempt}/review', [InstructorQuizController::class, 'reviewAttempt'])->name('instructor.quiz.review_attempt');

        // RUTE BARU UNTUK MENG-CLONE KURSUS
        Route::post('/instructor/courses/{course}/clone', [CourseController::class, 'clone'])->name('instructor.courses.clone');

        // Student Progress Route (read-only for instructor)
        Route::get('/instructor/courses/{course}/students/{student}/progress', [CourseController::class, 'studentProgress'])->name('instructor.courses.student_progress');
        // --- RUTE UNTUK REKAP NILAI ---
        Route::get('/instructor/courses/{course}/recap', [InstructorRecapController::class, 'index'])->name('instructor.recap.index');
        Route::get('/instructor/modules/{module}/recap-data', [InstructorRecapController::class, 'getModuleRecapData'])->name('instructor.recap.module_data');

        // RUTE BARU UNTUK UNDUH
        Route::get('/instructor/modules/{module}/recap/pdf', [InstructorRecapController::class, 'downloadPdf'])->name('instructor.recap.download_pdf');
        Route::get('/instructor/modules/{module}/recap/excel', [InstructorRecapController::class, 'downloadExcel'])->name('instructor.recap.download_excel');

        // NEW: Route for moving questions between topics
        Route::patch('/questions/{question}/move', [QuestionController::class, 'move'])->name('instructor.question-bank.questions.move');

        // OPTIONAL: API endpoint for dynamic topic filtering (if you want real-time filtering in the modal)
        Route::get('/instructor/questions/filtered-topics', [QuestionController::class, 'getFilteredTopics'])->name('instructor.question-bank.questions.filtered-topics');
    });

    // Quiz Security Settings
    Route::get('quiz/{quiz}/security', [QuizSecurityController::class, 'edit'])
        ->name('instructor.quiz.security.edit');
    Route::get('quiz/{quiz}/security/show', [QuizSecurityController::class, 'show'])
        ->name('instructor.quiz.security.show');
    Route::post('quiz/{quiz}/security', [QuizSecurityController::class, 'update'])
        ->name('instructor.quiz.security.update');
    Route::delete('quiz/{quiz}/security', [QuizSecurityController::class, 'destroy'])
        ->name('instructor.quiz.security.destroy');

    // Quiz Monitoring Review
    Route::get('course/{course}/monitoring', [InstructorQuizController::class, 'courseMonitoringOverview'])
        ->name('instructor.course.monitoring.overview');
    Route::get('quiz/{quiz}/monitoring', [InstructorQuizController::class, 'monitoringReview'])
        ->name('instructor.quiz.monitoring.review');
    Route::get('quiz/attempt/{attempt}/monitoring-detail', [InstructorQuizController::class, 'monitoringDetail'])
        ->name('instructor.quiz.monitoring.detail');
    Route::post('quiz/attempt/{attempt}/revise-score', [InstructorQuizController::class, 'reviseScore'])
        ->name('instructor.quiz.attempt.revise_score');
    Route::post('quiz/attempt/{attempt}/approve-late', [InstructorQuizController::class, 'approveLate'])
        ->middleware('throttle:30,1')
        ->name('instructor.quiz.attempt.approve_late');
});

// * group route for student
Route::middleware(['auth', 'verified', 'role:student'])->group(function () {

    Route::get('/student/deactive', function () {
        return view('auth.deactive-student');
    })->name('student.deactive');

    // ! This nested group IS protected by the status-checking middleware.
    Route::middleware(['checkStudentStatus'])->group(function () {
        Route::get('/student/dashboard', [StudentDashboardController::class, 'index'])->name('student.dashboard');

        // RUTE BARU UNTUK HALAMAN SERTIFIKAT SAYA
        Route::get('/my-certificates', [StudentCertificateController::class, 'index'])->name('student.certificates.index');

        // Halaman utama untuk menampilkan isi keranjang
        Route::get('/cart', [CartController::class, 'index'])->name('student.cart.index');

        // Aksi untuk menambahkan kursus ke keranjang
        Route::post('/cart/add/{course}', [CartController::class, 'add'])->name('student.cart.add');

        // Aksi untuk menghapus item dari keranjang
        Route::delete('/cart/remove/{cart}', [CartController::class, 'remove'])->name('student.cart.remove');

        // Aksi untuk menerapkan kode kupon
        Route::post('/cart/apply-coupon', [CartController::class, 'applyCoupon'])->name('student.cart.apply_coupon');

        // Aksi untuk menghapus kupon yang sudah diterapkan
        Route::post('/cart/remove-coupon', [CartController::class, 'removeCoupon'])->name('student.cart.remove_coupon');

        // --- RUTE UNTUK PROSES CHECKOUT ---
        // Aksi untuk memproses keranjang menjadi pesanan
        Route::post('/checkout', [CheckoutController::class, 'process'])->name('checkout.process');

        // Halaman untuk menampilkan detail pesanan dan tombol bayar
        Route::get('/orders/{order}', [CheckoutController::class, 'show'])->name('checkout.show');

        Route::get('/my-transactions', [TransactionHistoryController::class, 'index'])->name('student.transactions.index');

        Route::get('/orders/{order}/success', [PaymentController::class, 'success'])->name('payment.success');
        Route::get('/orders/{order}/pending', [PaymentController::class, 'pending'])->name('payment.pending');
        Route::get('/orders/{order}/failed', [PaymentController::class, 'failed'])->name('payment.failed');
        Route::get('/orders/{order}/cancelled', [PaymentController::class, 'cancelled'])->name('payment.cancelled');
        Route::get('/my-transactions/{order}/download', [TransactionHistoryController::class, 'downloadInvoice'])->name('student.transactions.download');

        Route::get('/my-courses', [StudentDashboardController::class, 'myCourses'])->name('student.my_courses');
        Route::post('/lessons/{lesson}/complete', [StudentCourseController::class, 'markAsComplete'])->name('student.lessons.complete');
        Route::post('/assignments/{assignment}/submit', [StudentAssignmentController::class, 'submit'])->name('student.assignment.submit');
        Route::post('/lessons/{lesson}/polling/submit', [StudentCourseController::class, 'submitPolling'])->name('student.lessons.polling.submit');
        Route::get('/lessons/{lesson}/polling/results', [StudentCourseController::class, 'ajaxPollingResults'])->name('student.lessons.polling.results.ajax');

        Route::post('/lessons/{lesson}/wordcloud/submit', [StudentCourseController::class, 'submitWordcloud'])->name('student.lessons.wordcloud.submit');
        Route::get('/lessons/{lesson}/wordcloud/results', [StudentCourseController::class, 'ajaxWordcloudResults'])->name('student.lessons.wordcloud.results.ajax');

        // Rute untuk mengambil form ulasan via AJAX
        Route::get('/courses/{course}/review/create', [CourseReviewController::class, 'create'])->name('student.course.review.create');

        // Rute untuk menyimpan data ulasan yang dikirim dari form
        Route::post('/courses/{course}/review', [CourseReviewController::class, 'store'])->name('student.course.review.store');

        // Rute untuk mengambil pratinjau sertifikat via AJAX
        Route::get('/courses/{course}/certificate/preview', [CertificateController::class, 'preview'])->name('student.certificate.preview');

        // Rute untuk mengunduh sertifikat sebagai PDF
        Route::get('/courses/{course}/certificate/download', [CertificateController::class, 'download'])->name('student.certificate.download');

        // Halaman utama untuk menampilkan semua ulasan
        Route::get('/my-reviews', [StudentReviewController::class, 'index'])->name('student.reviews.index');

        // Aksi untuk menyimpan/memperbarui ulasan platform
        Route::post('/reviews/platform', [StudentReviewController::class, 'storeOrUpdatePlatformReview'])->name('student.reviews.platform.store');

        // Aksi untuk memperbarui ulasan kursus yang sudah ada
        Route::put('/reviews/course/{review}', [StudentReviewController::class, 'updateCourseReview'])->name('student.reviews.course.update');

        // Aksi untuk memperbarui ulasan instruktur yang sudah ada
        Route::put('/reviews/instructor/{review}', [StudentReviewController::class, 'updateInstructorReview'])->name('student.reviews.instructor.update');

        // RUTE BARU UNTUK HALAMAN KELOLA POIN

        Route::post('/courses/{course}/purchase-with-diamonds', [DiamondPurchaseController::class, 'purchase'])->name('student.courses.purchase_with_diamonds');

        // RUTE BARU UNTUK HALAMAN "BADGE SAYA"
        Route::get('/my-badges', [StudentBadgeController::class, 'index'])->name('student.badges.index');

        // RUTE BARU UNTUK FITUR DISKUSI
        Route::post('/lessons/{lesson}/discussions', [LessonDiscussionController::class, 'store'])->name('student.lessons.discussions.store');

        // RUTE BARU UNTUK MENGHAPUS KOMENTAR
        Route::delete('/discussions/{discussion}', [LessonDiscussionController::class, 'destroy'])->name('student.lessons.discussions.destroy');

        // --- RUTE BARU UNTUK HALAMAN POIN & DIAMOND ---
        Route::get('/my-points', [GamificationController::class, 'points'])->name('student.points.index');
        Route::get('/my-diamonds', [GamificationController::class, 'diamonds'])->name('student.diamonds.index');

        // RUTE BARU UNTUK MENGONVERSI POIN
        Route::post('/courses/{course}/convert-points', [DiamondConversionController::class, 'convert'])->name('student.course.convert_points');

        // --- RUTE BARU UNTUK PENDAFTARAN INSTRUKTUR ---
        Route::get('/apply-instructor', [InstructorApplicationController::class, 'create'])->name('student.apply_instructor.create');
        Route::post('/apply-instructor', [InstructorApplicationController::class, 'store'])->name('student.apply_instructor.store');
    });
});
