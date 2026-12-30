<?php

namespace Tests\Feature\Media;

use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\Badge;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\LessonArticle;
use App\Models\Question;
use App\Models\QuestionTopic;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OptimizeExistingMediaCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_mode_is_dry_run_and_does_not_modify_files_or_database(): void
    {
        Storage::fake('public');

        $instructor = User::factory()->create();
        $category = CourseCategory::create(['name' => 'Pemrograman', 'slug' => 'pemrograman']);
        $thumbPath = 'thumbnails/course-cover.png';
        $this->putNoisyPng('public', $thumbPath, 2000, 1500);

        $course = Course::create([
            'instructor_id' => $instructor->id,
            'category_id' => $category->id,
            'title' => 'Belajar Laravel',
            'slug' => 'belajar-laravel',
            'description' => '<p>Deskripsi</p>',
            'thumbnail_url' => $thumbPath,
            'availability_type' => 'lifetime',
            'payment_type' => 'money',
            'status' => 'published',
        ]);

        $this->artisan('media:optimize-existing')
            ->expectsOutputToContain('Mode: DRY-RUN')
            ->expectsOutputToContain('Dioptimasi       : 1')
            ->assertExitCode(0);

        Storage::disk('public')->assertExists($thumbPath);
        Storage::disk('public')->assertMissing('thumbnails/course-cover.webp');
        $this->assertSame($thumbPath, $course->fresh()->thumbnail_url);
    }

    public function test_apply_converts_images_updates_all_db_references_and_removes_originals(): void
    {
        Storage::fake('public');

        $instructor = User::factory()->create([
            'profile_picture_url' => 'profile-pictures/avatar-1.png',
        ]);
        $category = CourseCategory::create(['name' => 'Bahasa', 'slug' => 'bahasa']);
        $topic = QuestionTopic::create([
            'instructor_id' => $instructor->id,
            'name' => 'Topik Uji',
        ]);

        $thumbPath = 'thumbnails/shared-cover.png';
        $badgePath = 'badge-icons/gold-badge.png';
        $avatarPath = 'profile-pictures/avatar-1.png';
        $assessmentPath = 'assessment-images/4/map-diagram.png';
        $questionPath = 'question-images/4/chart.jpg';
        $articlePath = 'question-images/4/article-img.png';

        $this->putNoisyPng('public', $thumbPath, 2200, 1650);
        $this->putNoisyPng('public', $badgePath, 900, 900);
        $this->putNoisyPng('public', $avatarPath, 800, 800);
        $this->putNoisyPng('public', $assessmentPath, 2000, 1200);
        $this->putNoisyJpg('public', $questionPath, 1800, 1200);
        $this->putNoisyPng('public', $articlePath, 1400, 900);

        $courseA = Course::create([
            'instructor_id' => $instructor->id,
            'category_id' => $category->id,
            'title' => 'Kursus A',
            'slug' => 'kursus-a',
            'description' => '<p>A</p>',
            'thumbnail_url' => $thumbPath,
            'availability_type' => 'lifetime',
            'payment_type' => 'money',
            'status' => 'published',
        ]);
        $courseB = Course::create([
            'instructor_id' => $instructor->id,
            'category_id' => $category->id,
            'title' => 'Kursus B (Soft Deleted)',
            'slug' => 'kursus-b',
            'description' => '<p>B</p>',
            'thumbnail_url' => $thumbPath,
            'availability_type' => 'lifetime',
            'payment_type' => 'money',
            'status' => 'draft',
        ]);
        $courseB->delete();

        $badge = Badge::create([
            'title' => 'Bintang',
            'description' => 'Lencana uji',
            'icon_path' => $badgePath,
            'is_active' => true,
        ]);

        $bundle = AssessmentBundle::create([
            'topic_id' => $topic->id,
            'catalog_key' => 'ielts-listening-map-1',
            'exam' => 'ielts',
            'section' => 'listening',
            'title' => 'Map Bundle',
            'stimulus_type' => AssessmentBundle::STIMULUS_IMAGE,
            'image_path' => $assessmentPath,
            'layout' => [
                'preview' => '/storage/'.$assessmentPath,
                'nested' => ['raw_path' => $assessmentPath],
            ],
            'settings' => [
                'note_html' => '<p><img src="https://ruangstudi.id/storage/'.$assessmentPath.'"></p>',
            ],
        ]);

        $item = AssessmentItem::create([
            'bundle_id' => $bundle->id,
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_CHOICE,
            'prompt' => '<p>Lihat <img src="/storage/'.$questionPath.'?v=1"></p>',
            'options' => [
                ['label' => 'A', 'image' => 'storage/'.$assessmentPath],
            ],
            'answer' => ['value' => 'A'],
            'points' => 1,
        ]);

        $question = Question::create([
            'topic_id' => $topic->id,
            'question_type' => 'multiple_choice_single',
            'question_text' => '<p>Perhatikan <img src="/storage/'.$questionPath.'" alt="chart"></p>',
            'explanation' => '<p>Pembahasan <img src="https://ruangstudi.id/storage/'.$questionPath.'"></p>',
            'score' => 10,
        ]);

        $article = LessonArticle::create([
            'content' => '<p><img src="storage/'.$articlePath.'"></p>',
        ]);

        $exitCode = Artisan::call('media:optimize-existing', ['--apply' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('Mode: APPLY', $output);
        $this->assertStringContainsString('Dioptimasi       : 6', $output);
        $this->assertStringContainsString('Gagal            : 0', $output);

        $expectedPaths = [
            $thumbPath => 'thumbnails/shared-cover.webp',
            $badgePath => 'badge-icons/gold-badge.webp',
            $avatarPath => 'profile-pictures/avatar-1.webp',
            $assessmentPath => 'assessment-images/4/map-diagram.webp',
            $questionPath => 'question-images/4/chart.webp',
            $articlePath => 'question-images/4/article-img.webp',
        ];

        foreach ($expectedPaths as $old => $new) {
            Storage::disk('public')->assertMissing($old);
            Storage::disk('public')->assertExists($new);

            $info = getimagesize(Storage::disk('public')->path($new));
            $this->assertIsArray($info);
            $this->assertSame(IMAGETYPE_WEBP, $info[2]);
        }

        // Cek batas dimensi per kategori
        $thumbInfo = getimagesize(Storage::disk('public')->path('thumbnails/shared-cover.webp'));
        $this->assertLessThanOrEqual(1600, $thumbInfo[0]);
        $this->assertLessThanOrEqual(1200, $thumbInfo[1]);

        $badgeInfo = getimagesize(Storage::disk('public')->path('badge-icons/gold-badge.webp'));
        $this->assertSame(512, $badgeInfo[0]);
        $this->assertSame(512, $badgeInfo[1]);

        $avatarInfo = getimagesize(Storage::disk('public')->path('profile-pictures/avatar-1.webp'));
        $this->assertSame(512, $avatarInfo[0]);

        // Cek pembaruan kolom DB langsung (termasuk kursus soft-deleted)
        $this->assertSame('thumbnails/shared-cover.webp', $courseA->fresh()->thumbnail_url);
        $this->assertSame('thumbnails/shared-cover.webp', DB::table('courses')->where('id', $courseB->id)->value('thumbnail_url'));
        $this->assertSame('badge-icons/gold-badge.webp', $badge->fresh()->icon_path);
        $this->assertSame('profile-pictures/avatar-1.webp', $instructor->fresh()->profile_picture_url);
        $this->assertSame('assessment-images/4/map-diagram.webp', $bundle->fresh()->image_path);

        // Cek pembaruan kolom JSON
        $bundleFresh = $bundle->fresh();
        $this->assertSame('/storage/assessment-images/4/map-diagram.webp', $bundleFresh->layout['preview']);
        $this->assertSame('assessment-images/4/map-diagram.webp', $bundleFresh->layout['nested']['raw_path']);
        $this->assertStringContainsString('https://ruangstudi.id/storage/assessment-images/4/map-diagram.webp', $bundleFresh->settings['note_html']);
        $this->assertSame('storage/assessment-images/4/map-diagram.webp', $item->fresh()->options[0]['image']);

        // Cek pembaruan HTML <img>
        $this->assertStringContainsString('/storage/question-images/4/chart.webp?v=1', (string) $item->fresh()->prompt);
        $this->assertStringContainsString('/storage/question-images/4/chart.webp', (string) $question->fresh()->question_text);
        $this->assertStringContainsString('https://ruangstudi.id/storage/question-images/4/chart.webp', (string) $question->fresh()->explanation);
        $this->assertStringContainsString('src="storage/question-images/4/article-img.webp"', (string) $article->fresh()->content);
    }

    public function test_apply_with_keep_originals_retains_old_files_while_updating_db(): void
    {
        Storage::fake('public');

        $instructor = User::factory()->create();
        $category = CourseCategory::create(['name' => 'Desain', 'slug' => 'desain']);
        $thumbPath = 'thumbnails/keep-me.png';
        $this->putNoisyPng('public', $thumbPath, 1800, 1200);

        $course = Course::create([
            'instructor_id' => $instructor->id,
            'category_id' => $category->id,
            'title' => 'Desain UI',
            'slug' => 'desain-ui',
            'description' => '<p>UI</p>',
            'thumbnail_url' => $thumbPath,
            'availability_type' => 'lifetime',
            'payment_type' => 'money',
            'status' => 'published',
        ]);

        $this->artisan('media:optimize-existing', ['--apply' => true, '--keep-originals' => true])
            ->expectsOutputToContain('Keep originals: YA')
            ->expectsOutputToContain('Dioptimasi       : 1')
            ->assertExitCode(0);

        Storage::disk('public')->assertExists($thumbPath);
        Storage::disk('public')->assertExists('thumbnails/keep-me.webp');
        $this->assertSame('thumbnails/keep-me.webp', $course->fresh()->thumbnail_url);
    }

    public function test_command_is_idempotent_on_second_apply_run(): void
    {
        Storage::fake('public');

        $thumbPath = 'thumbnails/idempotent.png';
        $this->putNoisyPng('public', $thumbPath, 1600, 1200);

        $this->artisan('media:optimize-existing', ['--apply' => true])
            ->expectsOutputToContain('Dioptimasi       : 1')
            ->assertExitCode(0);

        $webpPath = 'thumbnails/idempotent.webp';
        $firstRunHash = md5((string) Storage::disk('public')->get($webpPath));

        $this->artisan('media:optimize-existing', ['--apply' => true])
            ->expectsOutputToContain('Dioptimasi       : 0')
            ->expectsOutputToContain('already_optimal=1')
            ->assertExitCode(0);

        $this->assertSame($firstRunHash, md5((string) Storage::disk('public')->get($webpPath)));
    }

    public function test_skips_svg_animated_gif_dompdf_assets_and_handles_missing_and_corrupt_files(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $category = CourseCategory::create(['name' => 'Umum', 'slug' => 'umum']);

        // 1. SVG di badge-icons
        $svgPath = 'badge-icons/vector.svg';
        Storage::disk('public')->put($svgPath, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>');

        // 2. GIF animasi 2 frame di question-images
        $gifPath = 'question-images/1/anim.gif';
        $animatedGif = base64_decode('R0lGODlhAQABAIABAP///wAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==');
        $twoFrameGif = substr($animatedGif, 0, -1)
            ."\x21\xF9\x04\x01\x0A\x00\x00\x00\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x4C\x01\x00\x3B";
        Storage::disk('public')->put($gifPath, $twoFrameGif);

        // 3. Site logo (harus dilewati untuk DomPDF)
        $logoPath = 'logos/site-logo.png';
        $this->putNoisyPng('public', $logoPath, 800, 400);
        SiteSetting::create([
            'site_name' => 'Ruang Studi',
            'logo_path' => $logoPath,
        ]);

        // 4. Certificate template (harus dilewati untuk DomPDF)
        $certPath = 'certificate-templates/bg.png';
        $this->putNoisyPng('public', $certPath, 1200, 800);
        CertificateTemplate::create([
            'name' => 'Default',
            'version' => 1,
            'background_path' => $certPath,
            'orientation' => 'landscape',
            'elements' => [],
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        // 5. File rusak di thumbnails
        $corruptPath = 'thumbnails/corrupt.png';
        Storage::disk('public')->put($corruptPath, 'bukan-gambar-valid');

        // 6. Referensi DB ke file yang hilang di disk
        $missingPath = 'thumbnails/missing-file.png';
        $courseMissing = Course::create([
            'instructor_id' => $user->id,
            'category_id' => $category->id,
            'title' => 'Kursus Hilang',
            'slug' => 'kursus-hilang',
            'description' => '<p>Missing</p>',
            'thumbnail_url' => $missingPath,
            'availability_type' => 'lifetime',
            'payment_type' => 'money',
            'status' => 'published',
        ]);

        $this->artisan('media:optimize-existing', ['--apply' => true])
            ->expectsOutputToContain('Dioptimasi       : 0')
            ->expectsOutputToContain('Gagal            : 1')
            ->expectsOutputToContain('Rincian dilewati : animated_gif=1, certificate_template_dompdf=1, missing_file=1, site_logo_dompdf=1, svg=1')
            ->assertExitCode(0);

        Storage::disk('public')->assertExists($svgPath);
        Storage::disk('public')->assertExists($gifPath);
        Storage::disk('public')->assertExists($logoPath);
        Storage::disk('public')->assertExists($certPath);
        Storage::disk('public')->assertExists($corruptPath);
        $this->assertSame($missingPath, $courseMissing->fresh()->thumbnail_url);
    }

    private function putNoisyPng(string $disk, string $path, int $width, int $height): void
    {
        $img = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y += 4) {
            for ($x = 0; $x < $width; $x += 8) {
                $color = imagecolorallocate($img, ($x * 7 + $y) % 256, ($y * 5 + $x) % 256, ($x + $y * 3) % 256);
                imagefilledrectangle($img, $x, $y, min($width - 1, $x + 7), min($height - 1, $y + 3), $color);
            }
        }

        ob_start();
        imagepng($img, null, 0);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        Storage::disk($disk)->put($path, $bytes);
    }

    private function putNoisyJpg(string $disk, string $path, int $width, int $height): void
    {
        $img = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y += 4) {
            for ($x = 0; $x < $width; $x += 8) {
                $color = imagecolorallocate($img, ($x * 11 + $y) % 256, ($y * 3 + $x) % 256, ($x * 2 + $y) % 256);
                imagefilledrectangle($img, $x, $y, min($width - 1, $x + 7), min($height - 1, $y + 3), $color);
            }
        }

        ob_start();
        imagejpeg($img, null, 95);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        Storage::disk($disk)->put($path, $bytes);
    }
}
