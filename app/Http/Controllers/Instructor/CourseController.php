<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Services\CourseMediaCleanupService;
use App\Services\Media\ImageOptimizer;
use App\Support\HtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CourseController extends Controller
{
    public function index()
    {
        $courses = Auth::user()->courses()
            ->with(['category', 'modules' => fn ($q) => $q->orderBy('order')->withCount('lessons')])
            ->withCount(['lessons', 'students'])
            ->latest()
            ->get();

        return view('instructor.courses.index', compact('courses'));
    }

    public function create()
    {
        $categories = CourseCategory::orderBy('name')->get();

        return view('instructor.courses.create', compact('categories'));
    }

    /**
     * Store a newly created course in the database.
     */
    public function store(Request $request)
    {

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category_id' => 'required|exists:course_categories,id',
            'description' => 'nullable|string',
            'thumbnail' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'availability_type' => ['required', Rule::in(['lifetime', 'period'])],
            'start_date' => 'required_if:availability_type,period|nullable|date',
            'end_date' => 'required_if:availability_type,period|nullable|date|after_or_equal:start_date',
            // DIUBAH: Validasi sekarang untuk 'money' atau 'diamonds'
            'payment_type' => ['required', Rule::in(['money', 'diamonds'])],
        ], $this->courseMessages(), $this->courseAttributes());

        $thumbnailPath = ImageOptimizer::storeOptimized($request->file('thumbnail'), 'thumbnails', 'public', 1600, 1200);

        Auth::user()->courses()->create([
            'title' => $validated['title'],
            'slug' => Course::uniqueSlug($validated['title']),
            'category_id' => $validated['category_id'],
            'description' => filled($validated['description'] ?? null) ? HtmlSanitizer::clean($validated['description']) : null,
            'thumbnail_url' => $thumbnailPath,
            'status' => 'draft',
            'availability_type' => $validated['availability_type'],
            'start_date' => $validated['availability_type'] === 'period' ? $validated['start_date'] : null,
            'end_date' => $validated['availability_type'] === 'period' ? $validated['end_date'] : null,
            'payment_type' => $validated['payment_type'],
            'price' => 0, // Harga akan di-set oleh admin
            'diamond_price' => 0, // Harga akan di-set oleh admin
        ]);

        return redirect()->route('instructor.courses.index')->with('success', 'Kursus berhasil dibuat.');
    }

    public function show(Course $course)
    {
        Gate::authorize('manage', $course);

        return view('instructor.courses.show', compact('course'));
    }

    public function edit(Course $course)
    {
        Gate::authorize('manage', $course);

        $categories = CourseCategory::orderBy('name')->get();

        return view('instructor.courses.edit', compact('course', 'categories'));
    }

    /**
     * Update the specified course in storage.
     */
    public function update(Request $request, Course $course)
    {
        Gate::authorize('manage', $course);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category_id' => 'required|exists:course_categories,id',
            'description' => 'nullable|string',
            'thumbnail' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'availability_type' => ['required', Rule::in(['lifetime', 'period'])],
            'start_date' => 'required_if:availability_type,period|nullable|date',
            'end_date' => 'required_if:availability_type,period|nullable|date|after_or_equal:start_date',
            // DIUBAH: Validasi sekarang untuk 'money' atau 'diamonds'
            'payment_type' => ['required', Rule::in(['money', 'diamonds'])],
        ], $this->courseMessages(), $this->courseAttributes());

        $courseData = $validated;
        $courseData['description'] = filled($validated['description'] ?? null) ? HtmlSanitizer::clean($validated['description']) : null;
        if ($validated['title'] !== $course->title) {
            $courseData['slug'] = Course::uniqueSlug($validated['title'], $course->id);
        }

        $oldThumbnail = $course->thumbnail_url;
        if ($request->hasFile('thumbnail')) {
            $courseData['thumbnail_url'] = ImageOptimizer::storeOptimized($request->file('thumbnail'), 'thumbnails', 'public', 1600, 1200);
        }

        if ($course->payment_type !== $validated['payment_type']) {
            $courseData['price'] = 0;
            $courseData['diamond_price'] = 0;
        }

        $course->update($courseData);
        if ($request->hasFile('thumbnail') && $oldThumbnail && $oldThumbnail !== $course->thumbnail_url) {
            app(CourseMediaCleanupService::class)->deleteThumbnailIfUnused($oldThumbnail, $course->id);
        }

        return redirect()->route('instructor.courses.index')->with('success', 'Kursus berhasil diperbarui.');
    }

    public function destroy(Course $course)
    {
        Gate::authorize('manage', $course);

        DB::transaction(function () use ($course) {
            app(CourseMediaCleanupService::class)->cleanupCourseMedia($course);
            $course->delete();
        });

        return redirect()->route('instructor.courses.index')->with('success', 'Kursus berhasil dihapus.');
    }

    /**
     * Mengajukan kursus untuk direview oleh admin.
     */
    public function submitForReview(Course $course)
    {
        Gate::authorize('manage', $course);

        // Hanya bisa diajukan jika statusnya draft atau ditolak
        if (in_array($course->status, ['draft', 'rejected'])) {
            $course->status = 'pending_review';
            $course->save();

            return back()->with('success', 'Kursus berhasil diajukan untuk direview.');
        }

        return back()->with('error', 'Aksi tidak valid.');
    }

    /**
     * Mengubah status kursus menjadi privat.
     */
    public function makePrivate(Course $course)
    {
        Gate::authorize('manage', $course);

        // Hanya bisa dijadikan privat jika statusnya draft atau sudah dipublikasi
        if (in_array($course->status, ['draft', 'published'])) {
            $course->status = 'private';
            $course->save();

            return back()->with('success', 'Status kursus berhasil diubah menjadi privat.');
        }

        return back()->with('error', 'Aksi tidak valid.');
    }

    /**
     * Meng-clone sebuah kursus beserta seluruh modul dan pelajarannya.
     */
    public function clone(Course $course)
    {
        Gate::authorize('manage', $course);

        try {
            DB::transaction(function () use ($course) {
                // 1. Replikasi data kursus utama
                $newCourse = $course->replicate();
                $newCourse->title = $course->title.' (Salinan)';

                $newCourse->slug = Course::uniqueSlug($newCourse->title);
                $newCourse->status = 'draft'; // Set status menjadi draft

                // Copy thumbnail jika ada
                if ($course->thumbnail_url && Storage::disk('public')->exists($course->thumbnail_url)) {
                    $newThumbnailPath = 'thumbnails/'.Str::random(40).'.'.pathinfo($course->thumbnail_url, PATHINFO_EXTENSION);
                    Storage::disk('public')->copy($course->thumbnail_url, $newThumbnailPath);
                    $newCourse->thumbnail_url = $newThumbnailPath;
                }

                $newCourse->created_at = now();
                $newCourse->updated_at = now();
                $newCourse->push(); // Simpan kursus baru untuk mendapatkan ID

                // 2. Replikasi setiap modul
                foreach ($course->modules as $module) {
                    $newModule = $module->replicate();
                    $newModule->course_id = $newCourse->id;
                    $newModule->push(); // Simpan modul baru untuk mendapatkan ID

                    // 3. Replikasi setiap pelajaran di dalam modul
                    foreach ($module->lessons as $lesson) {
                        $lessonable = $lesson->lessonable; // Ambil konten spesifik (video, kuis, dll.)

                        // Replikasi konten spesifik terlebih dahulu
                        $newLessonable = $lessonable->replicate();

                        // Jika konten adalah kuis, kita juga perlu meng-clone relasi soalnya
                        if ($lesson->lessonable_type === 'App\Models\Quiz') {
                            $newLessonable->push(); // Simpan kuis baru untuk mendapatkan ID
                            $questionIds = $lessonable->questions()->pluck('questions.id');
                            $newLessonable->questions()->sync($questionIds);
                        } elseif ($lesson->lessonable_type === Assessment::class) {
                            // Profil, jenis, jadwal dan tabel konversi ikut replicate(); attempt tidak disalin
                            $newLessonable->save();
                            $this->cloneAssessmentParts($lessonable, $newLessonable);
                        } else {
                            $newLessonable->save();
                        }

                        // Replikasi data pelajaran utama
                        $newLesson = $lesson->replicate();
                        $newLesson->module_id = $newModule->id;

                        // Hubungkan dengan konten baru yang sudah direplikasi
                        $newLesson->lessonable_id = $newLessonable->id;
                        $newLesson->lessonable_type = $lesson->lessonable_type;
                        $newLesson->push();
                    }
                }
            });
        } catch (\Exception $e) {
            // Jika terjadi error, kembalikan dengan pesan error
            return redirect()->route('instructor.courses.index')->with('error', 'Terjadi kesalahan saat meng-clone kursus: '.$e->getMessage());
        }

        return redirect()->route('instructor.courses.index')->with('success', 'Kursus berhasil di-clone.');
    }

    /**
     * Part (judul, section, menit, posisi) dan susunan bundle-nya ke assessment hasil clone. Bundle tetap bundle
     * yang sama di bank soal (bukan salinan); bundle yang sudah dihapus (soft delete) dilewati.
     */
    private function cloneAssessmentParts(Assessment $source, Assessment $target): void
    {
        foreach ($source->parts()->with('bundles')->get() as $part) {
            $newPart = $part->replicate();
            $newPart->assessment_id = $target->id;
            $newPart->save();

            $newPart->bundles()->attach(
                $part->bundles->mapWithKeys(fn ($bundle) => [$bundle->id => ['position' => $bundle->pivot->position]])->all()
            );
        }
    }

    /**
     * Show student progress checklist for a specific course.
     */
    public function studentProgress(\App\Models\Course $course, \App\Models\User $student)
    {
        Gate::authorize('manage', $course);

        // Pastikan siswa terdaftar di kursus ini
        $isEnrolled = $course->students()->where('user_id', $student->id)->exists();
        if (! $isEnrolled) {
            abort(404, 'Siswa tidak terdaftar di kursus ini.');
        }

        // Eager load modul dan pelajaran
        $course->load('modules.lessons');

        // Ambil ID lesson yang sudah diselesaikan siswa
        $completedLessonIds = $student->completedLessons()->pluck('lessons.id')->toArray();

        // Poin per lesson (dijumlah: poin manual bisa lebih dari satu baris per lesson), poin di luar materi, dan total
        [$lessonPoints, $otherPointHistories, $totalPoints] = \App\Services\PointLedger::progressFor($student->id, $course->id);

        // Ambil riwayat pengumpulan tugas (jika ada yang menunggu nilai atau revisi)
        $assignmentSubmissions = \App\Models\AssignmentSubmission::where('user_id', $student->id)
            ->get()
            ->keyBy('assignment_id');

        // Ambil pengaturan situs untuk poin potensial
        $siteSettings = \App\Models\SiteSetting::firstOrNew();

        return view('instructor.courses.student-progress', compact(
            'course',
            'student',
            'completedLessonIds',
            'lessonPoints',
            'otherPointHistories',
            'totalPoints',
            'assignmentSubmissions',
            'siteSettings'
        ));
    }

    /**
     * Indonesian messages for the course form rules (the rules themselves are unchanged).
     * Size rules (max) need one message per value type.
     */
    private function courseMessages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'required_if' => ':attribute wajib diisi untuk ketersediaan berjangka.',
            'string' => ':attribute harus berupa teks.',
            'exists' => ':attribute yang dipilih tidak valid.',
            'in' => ':attribute yang dipilih tidak valid.',
            'date' => ':attribute harus berupa tanggal yang valid.',
            'after_or_equal' => 'Tanggal selesai harus sama dengan atau setelah tanggal mulai.',
            'max' => ['string' => ':attribute maksimal :max karakter.'],
            'thumbnail.required' => 'Pilih gambar thumbnail.',
            'thumbnail.image' => 'Thumbnail harus berupa gambar (JPG, PNG, atau GIF).',
            'thumbnail.mimes' => 'Format thumbnail harus JPG, PNG, atau GIF.',
            'thumbnail.max' => 'Ukuran thumbnail maksimal 2 MB.',
            'thumbnail.uploaded' => 'Thumbnail gagal diunggah. Ukuran gambar maksimal 2 MB.',
        ];
    }

    private function courseAttributes(): array
    {
        return [
            'title' => 'Judul kursus',
            'category_id' => 'Kategori',
            'description' => 'Deskripsi',
            'thumbnail' => 'Thumbnail',
            'availability_type' => 'Jenis ketersediaan',
            'start_date' => 'Tanggal mulai',
            'end_date' => 'Tanggal selesai',
            'payment_type' => 'Jenis pembayaran',
        ];
    }
}
