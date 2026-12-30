<?php

namespace Tests\Feature\Media;

use App\Jobs\OptimizeUploadedPdf;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Lesson;
use App\Models\LessonAssignment;
use App\Models\LessonDocument;
use App\Models\Module;
use App\Models\User;
use App\Services\Media\PdfOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PdfOptimizationTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['superadmin', 'admin', 'instructor', 'student'] as $role) {
            Role::firstOrCreate(['name' => $role]);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    public function test_student_assignment_pdf_upload_dispatches_optimize_job_and_zip_does_not(): void
    {
        Storage::fake('local');
        Queue::fake();

        $instructor = User::factory()->create();
        $instructor->assignRole('instructor');
        $student = User::factory()->create();
        $student->assignRole('student');

        $category = CourseCategory::create(['name' => 'IPA', 'slug' => 'ipa']);
        $course = Course::create([
            'instructor_id' => $instructor->id,
            'category_id' => $category->id,
            'title' => 'Fisika Dasar',
            'slug' => 'fisika-dasar',
            'description' => '<p>Fisika</p>',
            'availability_type' => 'lifetime',
            'payment_type' => 'money',
            'status' => 'published',
        ]);
        $course->students()->attach($student->id, ['enrolled_at' => now()]);

        $module = Module::create(['course_id' => $course->id, 'title' => 'Bab 1', 'order' => 1]);
        $assignment = LessonAssignment::create(['instructions' => '<p>Kumpulkan laporan</p>']);
        Lesson::create([
            'module_id' => $module->id,
            'title' => 'Tugas 1',
            'order' => 1,
            'lessonable_id' => $assignment->id,
            'lessonable_type' => LessonAssignment::class,
        ]);

        $pdfFile = UploadedFile::fake()->create('laporan.pdf', 500, 'application/pdf');
        $this->actingAs($student)
            ->post(route('student.assignment.submit', $assignment), [
                'submission_file' => $pdfFile,
            ])
            ->assertRedirect();

        Queue::assertPushed(OptimizeUploadedPdf::class, function (OptimizeUploadedPdf $job) {
            return $job->disk === 'local'
                && str_starts_with($job->path, 'assignment_submissions/')
                && str_ends_with($job->path, '.pdf');
        });

        Queue::fake();
        $zipFile = UploadedFile::fake()->create('arsip.zip', 200, 'application/zip');
        $this->actingAs($student)
            ->post(route('student.assignment.submit', $assignment), [
                'submission_file' => $zipFile,
            ])
            ->assertRedirect();

        Queue::assertNotPushed(OptimizeUploadedPdf::class);
    }

    public function test_instructor_lesson_document_upload_and_update_dispatch_optimize_job(): void
    {
        Storage::fake('local');
        Queue::fake();

        $instructor = User::factory()->create();
        $instructor->assignRole('instructor');
        $category = CourseCategory::create(['name' => 'Matematika', 'slug' => 'matematika']);
        $course = Course::create([
            'instructor_id' => $instructor->id,
            'category_id' => $category->id,
            'title' => 'Kalkulus',
            'slug' => 'kalkulus',
            'description' => '<p>Kalkulus</p>',
            'availability_type' => 'lifetime',
            'payment_type' => 'money',
            'status' => 'draft',
        ]);
        $module = Module::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);

        $this->actingAs($instructor)
            ->post(route('instructor.modules.lessons.store', $module), [
                'title' => 'Handout Bab 1',
                'lesson_type' => 'document',
                'document_file' => UploadedFile::fake()->create('handout.pdf', 400, 'application/pdf'),
            ])
            ->assertRedirect();

        $doc = LessonDocument::firstOrFail();
        $lesson = Lesson::where('lessonable_type', LessonDocument::class)
            ->where('lessonable_id', $doc->id)
            ->firstOrFail();

        Queue::assertPushed(OptimizeUploadedPdf::class, function (OptimizeUploadedPdf $job) use ($doc) {
            return $job->disk === 'local' && $job->path === $doc->file_path;
        });

        Queue::fake();

        $this->actingAs($instructor)
            ->put(route('instructor.lessons.update', $lesson), [
                'title' => 'Handout Bab 1 Revisi',
                'document_file' => UploadedFile::fake()->create('handout-v2.pdf', 450, 'application/pdf'),
            ])
            ->assertRedirect();

        $doc->refresh();
        Queue::assertPushed(OptimizeUploadedPdf::class, function (OptimizeUploadedPdf $job) use ($doc) {
            return $job->disk === 'local' && $job->path === $doc->file_path;
        });
    }

    public function test_optimize_pdfs_command_dry_run_apply_limit_min_size_and_state_tracking(): void
    {
        Storage::fake('local');

        $fakeGs = $this->createFakeGsScript();
        $this->app->bind(PdfOptimizer::class, fn () => new PdfOptimizer($fakeGs, 30, 5.0, '/ebook'));

        $bigSub = 'assignment_submissions/1/2/big.pdf';
        $medDoc = 'lesson_documents/medium.pdf';
        $medSub = 'assignment_submissions/1/3/medium2.pdf';
        $smallSub = 'assignment_submissions/1/4/small.pdf';
        $certPdf = 'certificates/cert-1.pdf';

        Storage::disk('local')->put($bigSub, $this->fakePdfBytes(520 * 1024));
        Storage::disk('local')->put($medDoc, $this->fakePdfBytes(450 * 1024));
        Storage::disk('local')->put($medSub, $this->fakePdfBytes(360 * 1024));
        Storage::disk('local')->put($smallSub, $this->fakePdfBytes(100 * 1024));
        Storage::disk('local')->put($certPdf, $this->fakePdfBytes(600 * 1024));

        // 1. Dry-run dengan --limit=2 --min-size-kb=300 tidak mengubah file mana pun
        $code = Artisan::call('media:optimize-pdfs', [
            '--limit' => 2,
            '--min-size-kb' => 300,
        ]);
        $dryOut = Artisan::output();
        $this->assertSame(0, $code, $dryOut);
        $this->assertStringContainsString('Mode: DRY-RUN', $dryOut);
        $this->assertStringContainsString('Diproses GS      : 2', $dryOut);
        $this->assertStringContainsString('Dioptimasi       : 2', $dryOut);
        $this->assertStringContainsString('below_min_size=1', $dryOut);
        $this->assertStringContainsString('limit_reached=1', $dryOut);
        $this->assertSame(520 * 1024, Storage::disk('local')->size($bigSub));
        $this->assertSame(600 * 1024, Storage::disk('local')->size($certPdf));

        // 2. Apply batch pertama (--limit=2 --keep-originals): memproses 2 terbesar (bigSub & medDoc)
        $codeApply1 = Artisan::call('media:optimize-pdfs', [
            '--apply' => true,
            '--limit' => 2,
            '--min-size-kb' => 300,
            '--keep-originals' => true,
        ]);
        $applyOut1 = Artisan::output();
        $this->assertSame(0, $codeApply1, $applyOut1);
        $this->assertStringContainsString('Mode: APPLY', $applyOut1);
        $this->assertStringContainsString('Dioptimasi       : 2', $applyOut1);
        $this->assertLessThan(1024, Storage::disk('local')->size($bigSub));
        $this->assertLessThan(1024, Storage::disk('local')->size($medDoc));
        Storage::disk('local')->assertExists($bigSub.'.orig');
        Storage::disk('local')->assertExists($medDoc.'.orig');
        // medSub belum diproses karena limit=2, certPdf tetap tidak disentuh
        $this->assertSame(360 * 1024, Storage::disk('local')->size($medSub));
        $this->assertSame(600 * 1024, Storage::disk('local')->size($certPdf));

        // 3. Apply batch kedua: 2 file sebelumnya sudah tercatat & kecil, sekarang memproses medSub
        $codeApply2 = Artisan::call('media:optimize-pdfs', [
            '--apply' => true,
            '--limit' => 2,
            '--min-size-kb' => 300,
        ]);
        $applyOut2 = Artisan::output();
        $this->assertSame(0, $codeApply2, $applyOut2);
        $this->assertStringContainsString('Dioptimasi       : 1', $applyOut2);
        $this->assertLessThan(1024, Storage::disk('local')->size($medSub));

        // 4. Folder tidak valid (certificates) ditolak
        $badFolder = Artisan::call('media:optimize-pdfs', ['--folder' => 'certificates']);
        $this->assertSame(1, $badFolder);
    }

    private function createFakeGsScript(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fake_gs_cmd_');
        file_put_contents($path, <<<'SH'
#!/bin/sh
OUT=""
for arg in "$@"; do
  case "$arg" in
    -sOutputFile=*) OUT="${arg#-sOutputFile=}" ;;
  esac
done
printf '%%PDF-1.4\n%%compressed\n%%%%EOF\n' > "$OUT"
exit 0
SH);
        chmod($path, 0755);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function fakePdfBytes(int $size): string
    {
        $header = "%PDF-1.4\n";
        $footer = "\n%%EOF\n";
        $pad = max(0, $size - strlen($header) - strlen($footer));

        return $header.str_repeat('0', $pad).$footer;
    }
}
