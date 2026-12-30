<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentBundle;
use App\Models\QuestionTopic;
use App\Models\User;
use App\Services\Assessment\AudioUploads;
use App\Services\Assessment\ImageUploads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BundleFormResilienceTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private QuestionTopic $topic;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'instructor', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);

        $this->instructor = User::factory()->create();
        $this->instructor->assignRole('instructor');
        $this->topic = QuestionTopic::factory()->assessment()->create([
            'instructor_id' => $this->instructor->id,
        ]);
    }

    private function asInstructor(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->instructor)->withSession(['active_role' => 'instructor']);
    }

    private function stageAudio(?User $user = null, string $name = 'section-2.mp3'): string
    {
        $owner = $user ?? $this->instructor;
        $path = AudioUploads::AUDIO_DIR.'/2026/12/test-'.uniqid().'.mp3';
        Storage::disk(AudioUploads::DISK)->put($path, "ID3\x04\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x00", 16));

        return AudioUploads::issueToken($owner->id, $path, $name);
    }

    public function test_duplicate_pool_required_errors_render_only_once_in_form_banner(): void
    {
        $createUrl = route('instructor.assessment-bank.bundles.create', [
            'topic' => $this->topic,
            'exam' => 'ielts',
            'section' => 'listening',
            'type' => 'ielts.listening.matching',
        ]);

        $response = $this->asInstructor()
            ->from($createUrl)
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'listening',
                'catalog_key' => 'ielts.listening.matching',
                'title' => 'Matching Kosong',
                'pool' => ['', '', '', '', '', '', '', ''],
                'items' => [
                    ['prompt' => 'Bird hide', 'correct' => 'A'],
                ],
            ]);

        $response->assertRedirect($createUrl)
            ->assertSessionHasErrors(['pool.0', 'pool.7']);

        $html = $this->asInstructor()->get($createUrl)->assertOk()->getContent();
        $this->assertSame(
            1,
            substr_count($html, 'Setiap pilihan di daftar bersama harus diisi.'),
            'Pesan error duplikat pool.* harus tampil tepat satu kali di banner error.'
        );
    }

    public function test_image_staging_endpoint_validates_serves_owner_only_and_promotes_on_save(): void
    {
        Storage::fake(ImageUploads::DISK);
        Storage::fake(ImageUploads::PUBLIC_DISK);

        $student = User::factory()->create();
        $student->assignRole('student');
        $this->actingAs($student)->withSession(['active_role' => 'student'])
            ->postJson(route('instructor.assessment-images.uploads.store'), [
                'image' => UploadedFile::fake()->image('map.png', 200, 150),
            ])->assertForbidden();

        $this->asInstructor()
            ->postJson(route('instructor.assessment-images.uploads.store'), [
                'image' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
            ])->assertStatus(422)->assertJsonValidationErrors('image');

        $upload = $this->asInstructor()
            ->postJson(route('instructor.assessment-images.uploads.store'), [
                'image' => UploadedFile::fake()->image('campus-map.png', 300, 200),
            ])->assertOk();

        $token = $upload->json('path_token');
        $previewUrl = $upload->json('preview_url');
        $this->assertNotEmpty($token);
        $this->assertSame('campus-map.png', $upload->json('name'));

        // Pemilik bisa melihat gambar sementara; instruktur lain ditolak 404.
        $this->asInstructor()->get($previewUrl)->assertOk();

        $other = User::factory()->create();
        $other->assignRole('instructor');
        $this->asInstructor($other)->get($previewUrl)->assertNotFound();

        // Instruktur lain tidak bisa memakai token gambar ini saat simpan bundle.
        $otherTopic = QuestionTopic::factory()->assessment()->create(['instructor_id' => $other->id]);
        $this->asInstructor($other)
            ->post(route('instructor.assessment-bank.bundles.store', $otherTopic), [
                'exam' => 'ielts',
                'section' => 'writing',
                'catalog_key' => 'ielts.writing.task1_academic',
                'title' => 'Curian',
                'image_token' => $token,
                'settings' => ['min_words' => 150, 'key_points' => 'Points'],
                'items' => [['prompt' => '<p>Write about the chart.</p>']],
            ])->assertSessionHasErrors('image_token');

        // Pemilik menyimpan bundle memakai image_token -> gambar dipindah ke public disk.
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'writing',
                'catalog_key' => 'ielts.writing.task1_academic',
                'title' => 'Task 1 Staged Image',
                'image_token' => $token,
                'settings' => ['min_words' => 150, 'key_points' => 'Chart key points'],
                'items' => [['prompt' => '<p>Describe the chart.</p>']],
            ])->assertSessionHasNoErrors();

        $bundle = AssessmentBundle::where('title', 'Task 1 Staged Image')->firstOrFail();
        $this->assertNotNull($bundle->image_path);
        Storage::disk(ImageUploads::PUBLIC_DISK)->assertExists($bundle->image_path);
        $this->assertNull(ImageUploads::pathForToken($this->instructor->id, $token));
    }

    public function test_audio_and_image_survive_validation_failure_and_save_on_retry(): void
    {
        Storage::fake(AudioUploads::DISK);
        Storage::fake(ImageUploads::PUBLIC_DISK);

        $audioToken = $this->stageAudio($this->instructor, 'listening-map.mp3');
        $other = User::factory()->create();
        $other->assignRole('instructor');

        // Pemilik bisa memutar staged audio, instruktur lain mendapat 404.
        $stagedAudioUrl = route('instructor.assessment-audio.uploads.staged', ['token' => $audioToken]);
        $this->asInstructor()->get($stagedAudioUrl)->assertOk();
        $this->asInstructor($other)->get($stagedAudioUrl)->assertNotFound();

        $createUrl = route('instructor.assessment-bank.bundles.create', [
            'topic' => $this->topic,
            'exam' => 'ielts',
            'section' => 'listening',
            'type' => 'ielts.listening.plan_map_diagram_labelling',
        ]);

        // Submit gagal validasi (pool kosong), dengan file image langsung + audio_token.
        $failed = $this->asInstructor()
            ->from($createUrl)
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'listening',
                'catalog_key' => 'ielts.listening.plan_map_diagram_labelling',
                'title' => 'Peta Kebun Binatang',
                'audio_token' => $audioToken,
                'audio_duration_sec' => 180,
                'image' => UploadedFile::fake()->image('zoo-map.png', 400, 300),
                'pool' => ['', '', ''],
                'layout' => [
                    'type' => 'diagram_pins',
                    'pins' => [['x' => 25, 'y' => 40]],
                ],
                'items' => [
                    ['prompt' => 'Bird hide', 'correct' => 'A'],
                ],
            ]);

        $failed->assertRedirect($createUrl)->assertSessionHasErrors('pool.0');

        $oldImageToken = session()->getOldInput('image_token');
        $this->assertNotEmpty($oldImageToken, 'Gambar yang valid harus otomatis di-stage saat validasi field lain gagal.');
        $this->assertSame($audioToken, session()->getOldInput('audio_token'));

        // Halaman form setelah redirect menampilkan preview audio & gambar sementara (tidak hilang).
        $formHtml = $this->asInstructor()->get($createUrl)->assertOk()->getContent();
        $this->assertStringContainsString($stagedAudioUrl, $formHtml);
        $this->assertStringContainsString('listening-map.mp3', $formHtml);
        $this->assertStringContainsString(
            route('instructor.assessment-images.uploads.staged', ['token' => $oldImageToken]),
            $formHtml
        );
        $this->assertStringContainsString('zoo-map.png', $formHtml);
        $this->assertSame(1, substr_count($formHtml, 'Setiap pilihan di daftar bersama harus diisi.'));

        // Submit ulang setelah memperbaiki pool, tanpa unggah ulang file audio maupun gambar.
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'listening',
                'catalog_key' => 'ielts.listening.plan_map_diagram_labelling',
                'title' => 'Peta Kebun Binatang',
                'audio_token' => $audioToken,
                'audio_duration_sec' => 180,
                'image_token' => $oldImageToken,
                'pool' => ['North Gate', 'South Pond', 'East Trail'],
                'layout' => [
                    'type' => 'diagram_pins',
                    'pins' => [['x' => 25, 'y' => 40]],
                ],
                'items' => [
                    ['prompt' => 'Bird hide', 'correct' => 'A'],
                ],
            ])->assertSessionHasNoErrors();

        $bundle = AssessmentBundle::where('title', 'Peta Kebun Binatang')->firstOrFail();
        $this->assertNotNull($bundle->audio_path);
        $this->assertSame(180, $bundle->audio_duration_sec);
        $this->assertNotNull($bundle->image_path);
        Storage::disk(AudioUploads::DISK)->assertExists($bundle->audio_path);
        Storage::disk(ImageUploads::PUBLIC_DISK)->assertExists($bundle->image_path);
    }
}
