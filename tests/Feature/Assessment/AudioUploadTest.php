<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentBundle;
use App\Models\AssessmentPart;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\QuestionTopic;
use App\Models\User;
use App\Services\Assessment\AudioUploads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AudioUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private QuestionTopic $topic;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');

        $this->instructor = $this->makeInstructor();
        $this->topic = QuestionTopic::factory()->assessment()->create(['instructor_id' => $this->instructor->id]);
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['active_role' => 'instructor'])
            ->withHeaders(['Accept' => 'application/json']);
    }

    /** Isi MP3 yang dikenali finfo sebagai audio/mpeg: tag ID3 lalu frame MPEG berulang. */
    private function mp3Bytes(int $frames): string
    {
        return "ID3\x04\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x64".str_repeat("\x00", 413), $frames);
    }

    private function start(User $user, string $name, int $size)
    {
        return $this->as($user)->post(route('instructor.assessment-audio.uploads.store'), ['name' => $name, 'size' => $size]);
    }

    private function sendChunk(User $user, string $id, int $index, UploadedFile $chunk)
    {
        return $this->as($user)->post(
            route('instructor.assessment-audio.uploads.chunks.store', ['upload' => $id, 'index' => $index]),
            ['chunk' => $chunk],
        );
    }

    private function complete(User $user, string $id)
    {
        return $this->as($user)->post(route('instructor.assessment-audio.uploads.complete', ['upload' => $id]));
    }

    /**
     * Unggah lengkap (start, potongan 2 MB, complete) dan kembalikan respons complete.
     */
    private function uploadAll(string $bytes, string $name = 'section1.mp3', ?User $user = null)
    {
        $user ??= $this->instructor;
        $id = $this->start($user, $name, strlen($bytes))->assertOk()->json('upload_id');

        foreach (str_split($bytes, AudioUploads::CHUNK_BYTES) as $i => $part) {
            $this->sendChunk($user, $id, $i, UploadedFile::fake()->createWithContent('chunk', $part))->assertOk();
        }

        return $this->complete($user, $id);
    }

    private function listeningPayload(array $extra = []): array
    {
        return array_merge([
            'exam' => 'ielts',
            'section' => 'listening',
            'catalog_key' => 'ielts.listening.sentence_completion',
            'title' => 'Section 1',
            'items' => [['prompt' => 'Name: ___', 'keys' => 'Smith']],
        ], $extra);
    }

    private function storeBundle(array $extra = []): AssessmentBundle
    {
        $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor'])
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->listeningPayload($extra))
            ->assertSessionHasNoErrors();

        return AssessmentBundle::latest('id')->firstOrFail();
    }

    private function lock(AssessmentBundle $bundle): void
    {
        $assessment = Assessment::factory()->create(['title' => 'Mock Test 1']);
        $part = AssessmentPart::factory()->create(['assessment_id' => $assessment->id]);
        $part->bundles()->attach($bundle->id, ['position' => 1]);
        $course = Course::factory()->create([
            'instructor_id' => $this->instructor->id,
            'category_id' => CourseCategory::factory()->create()->id,
        ]);
        $module = Module::factory()->create(['course_id' => $course->id]);
        Lesson::factory()->create([
            'module_id' => $module->id,
            'lessonable_id' => $assessment->id,
            'lessonable_type' => Assessment::class,
        ]);
    }

    // ---------- unggah bertahap ----------

    public function test_three_chunks_are_joined_into_one_private_file(): void
    {
        $bytes = $this->mp3Bytes(11000); // sekitar 4,4 MB = 3 potongan
        $this->assertSame(3, AudioUploads::chunkCount(strlen($bytes)));

        $token = $this->uploadAll($bytes)->assertOk()->json('path_token');
        $this->assertNotEmpty($token);

        $files = Storage::disk('local')->allFiles('assessment-audio');
        $this->assertCount(1, $files);
        $this->assertMatchesRegularExpression('#^assessment-audio/\d{4}/\d{2}/[0-9a-f-]{36}\.mp3$#', $files[0]);
        $this->assertSame($bytes, Storage::disk('local')->get($files[0]));
        $this->assertSame([], Storage::disk('local')->allFiles('assessment-audio-tmp'));
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame($files[0], AudioUploads::pathForToken($this->instructor->id, $token));
    }

    public function test_file_over_50_mb_is_rejected(): void
    {
        $this->start($this->instructor, 'big.mp3', AudioUploads::MAX_BYTES + 1)
            ->assertStatus(422)->assertJsonValidationErrors('size');
    }

    public function test_only_mp3_or_m4a_names_can_start(): void
    {
        $this->start($this->instructor, 'audio.wav', 1000)
            ->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_non_audio_content_is_rejected_after_join(): void
    {
        $this->uploadAll(str_repeat("hello world\n", 1000), 'fake.mp3')
            ->assertStatus(422)->assertJson(['message' => 'File ini bukan audio MP3 atau M4A.']);

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_m4a_content_named_mp3_is_rejected(): void
    {
        $m4a = "\x00\x00\x00\x20ftypM4A \x00\x00\x00\x00M4A mp42isom\x00\x00\x00\x00".str_repeat("\x00", 2000);

        $this->uploadAll($m4a, 'lagu.mp3')->assertStatus(422);
        $this->uploadAll($m4a, 'lagu.m4a')->assertOk()->assertJsonStructure(['path_token']);
    }

    public function test_m4a_with_mp42_brand_is_accepted_only_as_m4a(): void
    {
        $m4a = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 2000);

        $this->uploadAll($m4a, 'rekaman.m4a')->assertOk()->assertJsonStructure(['path_token']);
        $this->uploadAll($m4a, 'rekaman.mp3')->assertStatus(422);
    }

    public function test_declared_size_must_match_joined_file(): void
    {
        $id = $this->start($this->instructor, 'a.mp3', 5000)->json('upload_id');
        $this->sendChunk($this->instructor, $id, 0, UploadedFile::fake()->createWithContent('chunk', $this->mp3Bytes(5)))->assertOk();

        $this->complete($this->instructor, $id)->assertStatus(422);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_other_user_cannot_continue_upload(): void
    {
        $other = $this->makeInstructor();
        $id = $this->start($this->instructor, 'a.mp3', 2000)->json('upload_id');

        $this->sendChunk($other, $id, 0, UploadedFile::fake()->createWithContent('chunk', $this->mp3Bytes(4)))->assertForbidden();
        $this->complete($other, $id)->assertForbidden();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_unknown_upload_id_is_not_found(): void
    {
        $this->complete($this->instructor, '11111111-1111-1111-1111-111111111111')->assertNotFound();
    }

    public function test_chunk_over_2_mb_is_rejected(): void
    {
        $id = $this->start($this->instructor, 'a.mp3', 10 * 1024 * 1024)->json('upload_id');

        $this->sendChunk($this->instructor, $id, 0, UploadedFile::fake()->create('chunk', 2049))
            ->assertStatus(422)->assertJsonValidationErrors('chunk');
    }

    public function test_chunk_index_outside_file_size_is_rejected(): void
    {
        $id = $this->start($this->instructor, 'a.mp3', 3000)->json('upload_id');

        $this->sendChunk($this->instructor, $id, 1, UploadedFile::fake()->createWithContent('chunk', 'x'))->assertStatus(422);
    }

    public function test_student_cannot_use_upload_endpoints(): void
    {
        $student = User::factory()->create();
        $student->assignRole('student');

        $this->actingAs($student)->withSession(['active_role' => 'student'])
            ->post(route('instructor.assessment-audio.uploads.store'), ['name' => 'a.mp3', 'size' => 10])
            ->assertForbidden();
    }

    // ---------- simpan ke bundle ----------

    public function test_bundle_saves_audio_path_and_duration_from_token(): void
    {
        $token = $this->uploadAll($this->mp3Bytes(20))->json('path_token');

        $bundle = $this->storeBundle(['audio_token' => $token, 'audio_duration_sec' => 312]);

        $this->assertStringStartsWith('assessment-audio/', $bundle->audio_path);
        $this->assertSame(312, $bundle->audio_duration_sec);
        Storage::disk('local')->assertExists($bundle->audio_path);
        $this->assertNull(AudioUploads::pathForToken($this->instructor->id, $token), 'token dipakai sekali');
    }

    public function test_bundle_rejects_token_of_another_user(): void
    {
        $other = $this->makeInstructor();
        $token = $this->uploadAll($this->mp3Bytes(20), 'a.mp3', $other)->json('path_token');

        $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor'])
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->listeningPayload(['audio_token' => $token]))
            ->assertInvalid('audio_token');

        $this->assertSame(0, AssessmentBundle::count());
    }

    public function test_type_without_audio_ignores_token(): void
    {
        $token = $this->uploadAll($this->mp3Bytes(20))->json('path_token');

        $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor'])
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts', 'section' => 'reading', 'catalog_key' => 'ielts.reading.multiple_choice',
                'title' => 'R', 'passage' => '<p>Teks.</p>', 'audio_token' => $token,
                'items' => [['prompt' => 'Q1', 'options' => ['a', 'b'], 'correct' => 'A']],
            ])->assertSessionHasNoErrors();

        $this->assertNull(AssessmentBundle::firstOrFail()->audio_path);
    }

    public function test_update_replaces_and_removes_audio(): void
    {
        $bundle = $this->storeBundle(['audio_token' => $this->uploadAll($this->mp3Bytes(20))->json('path_token')]);
        $first = $bundle->audio_path;

        $second = $this->uploadAll($this->mp3Bytes(30))->json('path_token');
        $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor'])
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), $this->listeningPayload(['audio_token' => $second, 'audio_duration_sec' => 60]))
            ->assertSessionHasNoErrors();
        $this->assertNotSame($first, $bundle->refresh()->audio_path);
        $this->assertSame(60, $bundle->audio_duration_sec);

        $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor'])
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), $this->listeningPayload())
            ->assertSessionHasNoErrors();
        $this->assertNotNull($bundle->refresh()->audio_path, 'tanpa token audio lama tetap');

        $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor'])
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), $this->listeningPayload(['remove_audio' => '1']))
            ->assertSessionHasNoErrors();
        $this->assertNull($bundle->refresh()->audio_path);
        $this->assertNull($bundle->audio_duration_sec);
    }

    public function test_locked_bundle_cannot_change_audio(): void
    {
        $bundle = $this->storeBundle(['audio_token' => $this->uploadAll($this->mp3Bytes(20))->json('path_token')]);
        $original = $bundle->audio_path;
        $this->lock($bundle);

        $token = $this->uploadAll($this->mp3Bytes(30))->json('path_token');
        $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor'])
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), $this->listeningPayload(['audio_token' => $token]))
            ->assertRedirect(route('instructor.assessment-bank.bundles.index', $this->topic))
            ->assertSessionHas('error');

        $this->assertSame($original, $bundle->refresh()->audio_path);

        $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor'])
            ->get(route('instructor.assessment-bank.bundles.edit', $bundle))
            ->assertOk()
            ->assertDontSee('id="audio_file"', false)
            ->assertDontSee('assessment-audio-upload.js', false)
            ->assertSee(route('instructor.assessment-bank.bundles.audio', $bundle), false);
    }

    // ---------- putar di editor ----------

    public function test_owner_can_play_audio_and_others_cannot(): void
    {
        $bytes = $this->mp3Bytes(20);
        $bundle = $this->storeBundle(['audio_token' => $this->uploadAll($bytes)->json('path_token')]);

        $response = $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor'])
            ->get(route('instructor.assessment-bank.bundles.audio', $bundle));
        $response->assertOk();
        $this->assertSame($bytes, $response->streamedContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $this->actingAs($this->makeInstructor())->withSession(['active_role' => 'instructor'])
            ->get(route('instructor.assessment-bank.bundles.audio', $bundle))
            ->assertForbidden();
    }

    public function test_bundle_without_audio_returns_404(): void
    {
        $bundle = $this->storeBundle();

        $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor'])
            ->get(route('instructor.assessment-bank.bundles.audio', $bundle))
            ->assertNotFound();
    }

    // ---------- pembersihan terjadwal ----------

    public function test_prune_removes_old_chunks_and_unused_audio_only(): void
    {
        $disk = Storage::disk('local');
        $old = time() - 2 * 86400;

        $disk->put('assessment-audio-tmp/old-upload/0', 'x');
        touch($disk->path('assessment-audio-tmp/old-upload/0'), $old);
        $disk->put('assessment-audio-tmp/new-upload/0', 'x');

        $used = AssessmentBundle::factory()->create(['topic_id' => $this->topic->id, 'audio_path' => 'assessment-audio/2026/11/used.mp3']);
        $trashed = AssessmentBundle::factory()->create(['topic_id' => $this->topic->id, 'audio_path' => 'assessment-audio/2026/11/trashed.mp3']);
        $trashed->delete();
        foreach (['used', 'trashed', 'orphan'] as $name) {
            $disk->put("assessment-audio/2026/11/$name.mp3", 'mp3');
            touch($disk->path("assessment-audio/2026/11/$name.mp3"), $old);
        }
        $disk->put('assessment-audio/2026/12/fresh.mp3', 'mp3');

        $this->artisan('files:prune-course-media')->assertSuccessful();

        $disk->assertMissing('assessment-audio-tmp/old-upload/0');
        $disk->assertExists('assessment-audio-tmp/new-upload/0');
        $disk->assertExists($used->audio_path);
        $disk->assertExists('assessment-audio/2026/11/trashed.mp3');
        $disk->assertMissing('assessment-audio/2026/11/orphan.mp3');
        $disk->assertExists('assessment-audio/2026/12/fresh.mp3');
    }

    public function test_prune_dry_run_keeps_files(): void
    {
        $disk = Storage::disk('local');
        $disk->put('assessment-audio/2026/11/orphan.mp3', 'mp3');
        touch($disk->path('assessment-audio/2026/11/orphan.mp3'), time() - 2 * 86400);

        $this->artisan('files:prune-course-media', ['--dry-run' => true])->assertSuccessful();

        $disk->assertExists('assessment-audio/2026/11/orphan.mp3');
    }
}
