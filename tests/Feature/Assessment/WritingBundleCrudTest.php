<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\QuestionTopic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WritingBundleCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private QuestionTopic $topic;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'instructor', 'guard_name' => 'web']);
        $this->instructor = User::factory()->create();
        $this->instructor->assignRole('instructor');
        $this->topic = QuestionTopic::factory()->assessment()->for($this->instructor, 'instructor')->create();
    }

    public function test_task1_academic_requires_key_points_and_saves_with_image(): void
    {
        Storage::fake('public');

        $this->actingAs($this->instructor)
            ->get(route('instructor.assessment-bank.bundles.create', [
                $this->topic,
                'exam' => 'ielts',
                'section' => 'writing',
                'type' => 'ielts.writing.task1_academic',
            ]))
            ->assertOk()
            ->assertSee('Poin kunci gambar')
            ->assertSee('Minimal kata');

        // Tanpa key_points -> ditolak
        $this->actingAs($this->instructor)
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'writing',
                'catalog_key' => 'ielts.writing.task1_academic',
                'title' => 'Bar Chart 2020',
                'settings' => ['min_words' => 150, 'key_points' => ''],
                'items' => [['prompt' => '<p>Summarise the chart.</p>']],
            ])
            ->assertSessionHasErrors('settings.key_points');

        // Dengan key_points + gambar -> tersimpan
        $this->actingAs($this->instructor)
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'writing',
                'catalog_key' => 'ielts.writing.task1_academic',
                'title' => 'Bar Chart 2020',
                'image' => UploadedFile::fake()->image('chart.png', 600, 400),
                'settings' => [
                    'min_words' => 150,
                    'key_points' => 'Coal dropped from 60% to 20%; solar rose from 5% to 45%.',
                ],
                'items' => [['prompt' => '<p>The chart shows energy sources.</p>', 'explanation' => 'Check overview']],
            ])
            ->assertRedirect();

        $bundle = AssessmentBundle::with('items')->firstOrFail();
        $this->assertSame('ielts.writing.task1_academic', $bundle->catalog_key);
        $this->assertSame(150, $bundle->settings['min_words']);
        $this->assertSame('Coal dropped from 60% to 20%; solar rose from 5% to 45%.', $bundle->settings['key_points']);
        $this->assertNotNull($bundle->image_path);
        $this->assertCount(1, $bundle->items);
        $this->assertSame(AssessmentItem::MECHANISM_WRITING, $bundle->items[0]->mechanism);
        $this->assertSame(0.0, (float) $bundle->items[0]->points);
    }

    public function test_task2_bundle_saves_without_key_points_and_renders_word_counter_for_student(): void
    {
        $this->actingAs($this->instructor)
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), [
                'exam' => 'ielts',
                'section' => 'writing',
                'catalog_key' => 'ielts.writing.task2',
                'title' => 'Remote Work Essay',
                'settings' => ['min_words' => 250],
                'items' => [['prompt' => '<p>Discuss the advantages and disadvantages of remote work.</p>']],
            ])
            ->assertRedirect();

        $bundle = AssessmentBundle::with('items')->firstOrFail();
        $this->assertSame(250, $bundle->settings['min_words']);
        $this->assertNull($bundle->settings['key_points']);

        $html = (string) $this->actingAs($this->instructor)
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $bundle))
            ->assertOk()
            ->json('html');

        $this->assertStringContainsString('data-writing-word-count', $html);
        $this->assertStringContainsString('data-min-words="250"', $html);
    }
}
