<?php

namespace Tests\Feature\Media;

use App\Models\Badge;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Assessment\ImageUploads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MediaOptimizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['superadmin', 'admin', 'instructor', 'student'] as $role) {
            Role::firstOrCreate(['name' => $role]);
        }
    }

    public function test_assessment_staged_image_upload_optimizes_to_webp_and_resizes(): void
    {
        Storage::fake(ImageUploads::DISK);

        $instructor = User::factory()->create();
        $instructor->assignRole('instructor');

        $file = UploadedFile::fake()->image('map.png', 2200, 1400);

        $response = $this->actingAs($instructor)
            ->postJson(route('instructor.assessment-images.uploads.store'), [
                'image' => $file,
            ]);

        $response->assertOk()->assertJsonStructure(['path_token', 'preview_url', 'name']);

        $stagedPath = ImageUploads::pathForToken($instructor->id, $response->json('path_token'));
        $this->assertNotNull($stagedPath);
        $this->assertStringEndsWith('.webp', $stagedPath);

        $info = getimagesize(Storage::disk(ImageUploads::DISK)->path($stagedPath));
        $this->assertIsArray($info);
        $this->assertSame(IMAGETYPE_WEBP, $info[2]);
        $this->assertLessThanOrEqual(1600, $info[0]);
    }

    public function test_course_thumbnail_upload_optimizes_to_webp_and_resizes(): void
    {
        Storage::fake('public');

        $instructor = User::factory()->create();
        $instructor->assignRole('instructor');
        $category = CourseCategory::create(['name' => 'Bahasa Inggris', 'slug' => 'bahasa-inggris']);

        $response = $this->actingAs($instructor)->post(route('instructor.courses.store'), [
            'title' => 'IELTS Listening Mastery',
            'category_id' => $category->id,
            'description' => '<p>Belajar listening.</p>',
            'thumbnail' => UploadedFile::fake()->image('thumb.png', 2400, 1600),
            'availability_type' => 'lifetime',
            'payment_type' => 'money',
        ]);

        $response->assertRedirect(route('instructor.courses.index'));

        $course = Course::firstOrFail();
        $this->assertStringEndsWith('.webp', (string) $course->thumbnail_url);
        Storage::disk('public')->assertExists($course->thumbnail_url);

        $info = getimagesize(Storage::disk('public')->path($course->thumbnail_url));
        $this->assertIsArray($info);
        $this->assertSame(IMAGETYPE_WEBP, $info[2]);
        $this->assertLessThanOrEqual(1600, $info[0]);
        $this->assertLessThanOrEqual(1200, $info[1]);
    }

    public function test_question_rich_text_image_upload_optimizes_to_webp(): void
    {
        Storage::fake('public');

        $instructor = User::factory()->create();
        $instructor->assignRole('instructor');

        $response = $this->actingAs($instructor)->post(route('instructor.question-bank.images.store'), [
            'files' => [UploadedFile::fake()->image('diagram.jpg', 2000, 1200)],
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        $url = (string) $response->json('data.files.0');
        $this->assertStringEndsWith('.webp', $url);

        $relative = ltrim(str_replace('/storage/', '', $url), '/');
        Storage::disk('public')->assertExists($relative);
        $info = getimagesize(Storage::disk('public')->path($relative));
        $this->assertSame(IMAGETYPE_WEBP, $info[2]);
        $this->assertLessThanOrEqual(1600, $info[0]);
    }

    public function test_badge_icon_upload_optimizes_to_webp_max_512(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->post(route('admin.badges.store'), [
            'title' => 'Juara Cepat',
            'description' => 'Menyelesaikan kuis pertama.',
            'icon' => UploadedFile::fake()->image('badge.png', 1024, 1024),
            'is_active' => '1',
            'rules' => [
                ['metric' => 'quiz_passed', 'target' => 1, 'scope' => 'all', 'scope_id' => null],
            ],
        ]);

        $response->assertRedirect(route('admin.badges.index'));

        $badge = Badge::firstOrFail();
        $this->assertStringEndsWith('.webp', (string) $badge->icon_path);
        $info = getimagesize(Storage::disk('public')->path($badge->icon_path));
        $this->assertSame(IMAGETYPE_WEBP, $info[2]);
        $this->assertSame(512, $info[0]);
        $this->assertSame(512, $info[1]);
    }

    public function test_site_logo_upload_resizes_and_keeps_png_for_pdf_compatibility(): void
    {
        Storage::fake('public');

        $superadmin = User::factory()->create();
        $superadmin->assignRole('superadmin');

        $response = $this->actingAs($superadmin)->put(route('superadmin.settings.update'), [
            'site_name' => 'Ruang Studi',
            'logo' => UploadedFile::fake()->image('logo.png', 1600, 600),
            'vat_percentage' => 11,
            'transaction_fee_fixed' => 4500,
            'transaction_fee_percentage' => 0,
            'points_for_article' => 10,
            'points_for_video' => 10,
            'points_for_document' => 10,
            'points_for_quiz' => 20,
            'points_for_assignment' => 20,
            'points_for_polling' => 5,
            'points_for_wordcloud' => 5,
            'point_to_diamond_rate' => 100,
            'diamonds_for_purchase' => 10,
            'impersonation_minutes' => 30,
        ]);

        $response->assertRedirect();

        $settings = SiteSetting::firstOrFail();
        $this->assertStringEndsWith('.png', (string) $settings->logo_path);
        $info = getimagesize(Storage::disk('public')->path($settings->logo_path));
        $this->assertSame(IMAGETYPE_PNG, $info[2]);
        $this->assertSame(800, $info[0]);
        $this->assertSame(300, $info[1]);
    }
}
