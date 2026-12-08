<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentBundle;
use App\Models\AssessmentPart;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\QuestionTopic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Run 9d (K-19): builder visual table (Table Completion) dan flowchart (Flow-chart Completion),
 * validasi struktur & bijeksi token {{i}}, proteksi XSS, pratinjau, pemulihan old('layout'),
 * serta pengerjaan & penilaian Grader siswa.
 */
class TableAndFlowchartBuilderTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private QuestionTopic $topic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = $this->makeInstructor();
        $this->student = $this->makeStudent();
        $this->topic = QuestionTopic::factory()->assessment()->create(['instructor_id' => $this->instructor->id]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function sectionProvider(): array
    {
        return [
            'listening' => ['listening'],
            'reading' => ['reading'],
        ];
    }

    private function asInstructor(): static
    {
        return $this->actingAs($this->instructor)->withSession(['active_role' => 'instructor']);
    }

    private function asStudent(): static
    {
        return $this->actingAs($this->student)->withSession(['active_role' => 'student']);
    }

    private function tablePayload(string $section = 'listening', array $extra = []): array
    {
        $base = [
            'exam' => 'ielts',
            'section' => $section,
            'catalog_key' => "ielts.{$section}.table_completion",
            'title' => 'Schedule Table '.$section,
            'instructions' => 'Complete the table below.',
            'settings' => ['max_words' => 2, 'answer_format' => 'NO MORE THAN TWO WORDS'],
            'layout' => [
                'type' => 'table',
                'title' => 'Weekly Timetable',
                'has_header' => true,
                'rows' => [
                    ['Day', 'Activity', 'Location'],
                    ['Monday', 'Swimming', '{{0}}'],
                    ['Wednesday', '{{1}} class', 'Main {{2}}'],
                ],
            ],
            'items' => [
                ['keys' => "north pool\npool", 'explanation' => 'Di kolam utara.'],
                ['keys' => 'yoga', 'explanation' => 'Kelas hari Rabu.'],
                ['keys' => 'hall', 'explanation' => 'Di aula utama.'],
            ],
        ];

        if ($section === 'reading') {
            $base['passage'] = '<p>Swimming is held at the north pool on Mondays. Yoga runs in the main hall on Wednesdays.</p>';
        }

        return array_merge($base, $extra);
    }

    private function flowchartPayload(string $section = 'reading', array $extra = []): array
    {
        $base = [
            'exam' => 'ielts',
            'section' => $section,
            'catalog_key' => "ielts.{$section}.flow_chart_completion",
            'title' => 'Recycling Flow '.$section,
            'instructions' => 'Complete the flow-chart below.',
            'settings' => ['max_words' => 2, 'answer_format' => 'NO MORE THAN TWO WORDS'],
            'layout' => [
                'type' => 'flowchart',
                'title' => 'Glass Recycling',
                'steps' => [
                    ['heading' => 'Stage 1', 'body' => 'Bottles are collected from {{0}} bins.'],
                    ['heading' => 'Stage 2', 'body' => 'Glass is sorted by {{1}} and washed.'],
                    ['heading' => null, 'body' => 'Crushed glass is melted in a {{2}}.'],
                ],
            ],
            'items' => [
                ['keys' => 'street', 'explanation' => 'Tahap pengumpulan.'],
                ['keys' => "colour\ncolor", 'explanation' => 'Pemisahan warna.'],
                ['keys' => 'furnace', 'explanation' => 'Peleburan kaca.'],
            ],
        ];

        if ($section === 'reading') {
            $base['passage'] = '<p>Glass bottles are gathered from street bins, sorted by colour, and melted in a furnace.</p>';
        }

        return array_merge($base, $extra);
    }

    /**
     * @return array{0: Assessment, 1: AssessmentPart, 2: AssessmentAttempt}
     */
    private function attachBundleAndBeginAttempt(AssessmentBundle $bundle, string $section): array
    {
        $course = Course::factory()->create(['instructor_id' => $this->instructor->id]);
        $module = Module::factory()->create(['course_id' => $course->id, 'points_required' => 0]);
        $this->enroll($this->student, $course);

        $assessment = Assessment::factory()->create(['reveal_answers' => true]);
        Lesson::factory()->create([
            'module_id' => $module->id,
            'lessonable_id' => $assessment->id,
            'lessonable_type' => Assessment::class,
        ]);
        $part = AssessmentPart::factory()->create([
            'assessment_id' => $assessment->id,
            'section' => $section,
            'title' => 'Part '.ucfirst($section),
            'position' => 1,
        ]);
        $part->bundles()->attach($bundle->id, ['position' => 1]);

        $this->asStudent()->post(route('student.assessment.begin', $assessment))->assertRedirect();
        $attempt = AssessmentAttempt::where('student_id', $this->student->id)->latest('id')->firstOrFail();

        return [$assessment, $part, $attempt];
    }

    /**
     * @return array<string, mixed>
     */
    private function extractFormState(string $html): array
    {
        $this->assertSame(
            1,
            preg_match('/<script type="application\/json" id="assessment-bundle-state">(.*?)<\/script>/s', $html, $matches),
            'Element #assessment-bundle-state tidak ditemukan di HTML form.'
        );

        $decoded = json_decode($matches[1], true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    #[DataProvider('sectionProvider')]
    public function test_table_store_update_and_duplicate(string $section): void
    {
        $catalogKey = "ielts.{$section}.table_completion";

        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->tablePayload($section))
            ->assertSessionHasNoErrors();

        $bundle = AssessmentBundle::with('items')->where('catalog_key', $catalogKey)->firstOrFail();
        $this->assertSame('table', $bundle->layout['type']);
        $this->assertTrue($bundle->layout['has_header']);
        $this->assertCount(3, $bundle->layout['rows']);
        $this->assertCount(3, $bundle->items);
        $this->assertSame('Baris 2, Kolom 3', $bundle->items[0]->prompt);
        $this->assertSame('___ class', $bundle->items[1]->prompt);
        $this->assertSame('Main ___', $bundle->items[2]->prompt);

        $this->asInstructor()
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), $this->tablePayload($section, [
                'layout' => [
                    'type' => 'table',
                    'title' => 'Updated Table '.$section,
                    'has_header' => false,
                    'rows' => [
                        ['Morning', 'Open at {{0}}'],
                        ['Evening', 'Close at {{1}}'],
                    ],
                ],
                'items' => [
                    ['keys' => '8am'],
                    ['keys' => '9pm'],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $bundle->refresh()->load('items');
        $this->assertSame('Updated Table '.$section, $bundle->layout['title']);
        $this->assertFalse($bundle->layout['has_header']);
        $this->assertCount(2, $bundle->layout['rows']);
        $this->assertCount(2, $bundle->items);

        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.duplicate', $bundle))
            ->assertSessionHas('success');

        $copy = AssessmentBundle::where('id', '!=', $bundle->id)->with('items')->firstOrFail();
        $this->assertSame($bundle->layout, $copy->layout);
        $this->assertCount(2, $copy->items);
    }

    #[DataProvider('sectionProvider')]
    public function test_flowchart_store_update_and_duplicate(string $section): void
    {
        $catalogKey = "ielts.{$section}.flow_chart_completion";

        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->flowchartPayload($section))
            ->assertSessionHasNoErrors();

        $bundle = AssessmentBundle::with('items')->where('catalog_key', $catalogKey)->firstOrFail();
        $this->assertSame('flowchart', $bundle->layout['type']);
        $this->assertCount(3, $bundle->layout['steps']);
        $this->assertCount(3, $bundle->items);
        $this->assertSame('Stage 1: Bottles are collected from ___ bins.', $bundle->items[0]->prompt);
        $this->assertSame('Crushed glass is melted in a ___.', $bundle->items[2]->prompt);

        $this->asInstructor()
            ->put(route('instructor.assessment-bank.bundles.update', $bundle), $this->flowchartPayload($section, [
                'layout' => [
                    'type' => 'flowchart',
                    'title' => 'Updated Flow '.$section,
                    'steps' => [
                        ['heading' => 'Collect', 'body' => 'From {{0}} bins.'],
                        ['heading' => 'Melt', 'body' => 'Inside a {{1}}.'],
                    ],
                ],
                'items' => [
                    ['keys' => 'street'],
                    ['keys' => 'furnace'],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $bundle->refresh()->load('items');
        $this->assertSame('Updated Flow '.$section, $bundle->layout['title']);
        $this->assertCount(2, $bundle->layout['steps']);
        $this->assertCount(2, $bundle->items);

        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.duplicate', $bundle))
            ->assertSessionHas('success');

        $copy = AssessmentBundle::where('id', '!=', $bundle->id)->with('items')->firstOrFail();
        $this->assertSame($bundle->layout, $copy->layout);
        $this->assertCount(2, $copy->items);
    }

    #[DataProvider('sectionProvider')]
    public function test_table_preview_and_preview_grade(string $section): void
    {
        $payload = $this->tablePayload($section);

        $draftHtml = $this->asInstructor()
            ->postJson(route('instructor.assessment-bank.bundles.preview', $this->topic), $payload)
            ->assertOk()
            ->json('html');

        $this->assertStringContainsString('rs-at__table', $draftHtml);
        $this->assertStringContainsString('<thead>', $draftHtml);
        $this->assertStringContainsString('rs-at__gap-input', $draftHtml);
        $this->assertStringContainsString('data-preview-result-for="1"', $draftHtml);
        $this->assertStringContainsString('data-preview-key', $draftHtml);

        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $payload)
            ->assertSessionHasNoErrors();
        $bundle = AssessmentBundle::with('items')->where('catalog_key', "ielts.{$section}.table_completion")->firstOrFail();

        $savedHtml = $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $bundle))
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('rs-at__table', $savedHtml);
        $this->assertStringContainsString('<thead>', $savedHtml);

        $this->asInstructor()
            ->postJson(route('instructor.assessment-bank.bundles.preview.grade', $bundle), [
                'responses' => [
                    $bundle->items[0]->id => 'pool',
                    $bundle->items[1]->id => 'yoga',
                    $bundle->items[2]->id => 'gym',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('results.'.$bundle->items[0]->id.'.is_correct', true)
            ->assertJsonPath('results.'.$bundle->items[1]->id.'.is_correct', true)
            ->assertJsonPath('results.'.$bundle->items[2]->id.'.is_correct', false)
            ->assertJsonPath('score', 2)
            ->assertJsonPath('max', 3);
    }

    #[DataProvider('sectionProvider')]
    public function test_flowchart_preview_and_preview_grade(string $section): void
    {
        $payload = $this->flowchartPayload($section);

        $draftHtml = $this->asInstructor()
            ->postJson(route('instructor.assessment-bank.bundles.preview', $this->topic), $payload)
            ->assertOk()
            ->json('html');

        $this->assertStringContainsString('rs-at__flow-step', $draftHtml);
        $this->assertStringContainsString('rs-at__flow-arrow', $draftHtml);
        $this->assertStringContainsString('rs-at__gap-input', $draftHtml);
        $this->assertStringContainsString('data-preview-result-for="1"', $draftHtml);
        $this->assertStringContainsString('data-preview-key', $draftHtml);

        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $payload)
            ->assertSessionHasNoErrors();
        $bundle = AssessmentBundle::with('items')->where('catalog_key', "ielts.{$section}.flow_chart_completion")->firstOrFail();

        $savedHtml = $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $bundle))
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('rs-at__flow-step', $savedHtml);
        $this->assertStringContainsString('rs-at__flow-arrow', $savedHtml);

        $this->asInstructor()
            ->postJson(route('instructor.assessment-bank.bundles.preview.grade', $bundle), [
                'responses' => [
                    $bundle->items[0]->id => 'street',
                    $bundle->items[1]->id => 'color',
                    $bundle->items[2]->id => 'oven',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('results.'.$bundle->items[0]->id.'.is_correct', true)
            ->assertJsonPath('results.'.$bundle->items[1]->id.'.is_correct', true)
            ->assertJsonPath('results.'.$bundle->items[2]->id.'.is_correct', false)
            ->assertJsonPath('score', 2)
            ->assertJsonPath('max', 3);
    }

    #[DataProvider('sectionProvider')]
    public function test_table_student_attempt_and_grading(string $section): void
    {
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->tablePayload($section))
            ->assertSessionHasNoErrors();
        $bundle = AssessmentBundle::with('items')->where('catalog_key', "ielts.{$section}.table_completion")->firstOrFail();

        [, $part, $attempt] = $this->attachBundleAndBeginAttempt($bundle, $section);

        $this->asInstructor()
            ->get(route('instructor.assessment-bank.bundles.edit', $bundle))
            ->assertOk()
            ->assertSee('data-locked="1"', false)
            ->assertDontSee('Simpan Bundle');

        $takeHtml = $this->asStudent()->get(route('student.assessment.take', $attempt))->assertOk()->getContent();
        $this->assertStringContainsString('rs-at__table', $takeHtml);
        $this->assertStringContainsString('<thead>', $takeHtml);
        $this->assertStringContainsString('Weekly Timetable', $takeHtml);
        $this->assertStringNotContainsString('Di kolam utara.', $takeHtml);
        $this->assertStringNotContainsString('Kelas hari Rabu.', $takeHtml);

        $this->asStudent()->postJson(route('student.assessment.part.enter', [$attempt, $part->id]))->assertOk();
        $this->asStudent()->patchJson(route('student.assessment.answers', $attempt), [
            'answers' => [
                $bundle->items[0]->id => 'north pool',
                $bundle->items[1]->id => 'yoga',
                $bundle->items[2]->id => 'wrong',
            ],
        ])->assertOk();

        $this->asStudent()->postJson(route('student.assessment.submit', $attempt))->assertOk();
        $attempt->refresh();
        $this->assertSame('2.00', (string) $attempt->total_points);
        $this->assertSame('3.00', (string) $attempt->max_points);
    }

    #[DataProvider('sectionProvider')]
    public function test_flowchart_student_attempt_and_grading(string $section): void
    {
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->flowchartPayload($section))
            ->assertSessionHasNoErrors();
        $bundle = AssessmentBundle::with('items')->where('catalog_key', "ielts.{$section}.flow_chart_completion")->firstOrFail();

        [, $part, $attempt] = $this->attachBundleAndBeginAttempt($bundle, $section);

        $takeHtml = $this->asStudent()->get(route('student.assessment.take', $attempt))->assertOk()->getContent();
        $this->assertStringContainsString('rs-at__flow-step', $takeHtml);
        $this->assertStringContainsString('rs-at__flow-arrow', $takeHtml);
        $this->assertStringContainsString('Glass Recycling', $takeHtml);
        $this->assertStringNotContainsString('Tahap pengumpulan.', $takeHtml);
        $this->assertStringNotContainsString('Peleburan kaca.', $takeHtml);

        $this->asStudent()->postJson(route('student.assessment.part.enter', [$attempt, $part->id]))->assertOk();
        $this->asStudent()->patchJson(route('student.assessment.answers', $attempt), [
            'answers' => [
                $bundle->items[0]->id => 'street',
                $bundle->items[1]->id => 'color',
                $bundle->items[2]->id => 'wrong',
            ],
        ])->assertOk();

        $this->asStudent()->postJson(route('student.assessment.submit', $attempt))->assertOk();
        $attempt->refresh();
        $this->assertSame('2.00', (string) $attempt->total_points);
        $this->assertSame('3.00', (string) $attempt->max_points);
    }

    public function test_table_without_header_omits_thead_in_preview_and_student_view(): void
    {
        $payload = $this->tablePayload('listening', [
            'layout' => [
                'type' => 'table',
                'title' => 'Headerless Schedule',
                'has_header' => false,
                'rows' => [
                    ['Morning', 'Open at {{0}}'],
                    ['Evening', 'Close at {{1}}'],
                ],
            ],
            'items' => [
                ['keys' => '8am'],
                ['keys' => '9pm'],
            ],
        ]);

        $draftHtml = $this->asInstructor()
            ->postJson(route('instructor.assessment-bank.bundles.preview', $this->topic), $payload)
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('rs-at__table', $draftHtml);
        $this->assertStringContainsString('<tbody>', $draftHtml);
        $this->assertStringNotContainsString('<thead>', $draftHtml);

        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $payload)
            ->assertSessionHasNoErrors();
        $bundle = AssessmentBundle::with('items')->where('catalog_key', 'ielts.listening.table_completion')->firstOrFail();

        $savedPreviewHtml = $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $bundle))
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('rs-at__table', $savedPreviewHtml);
        $this->assertStringContainsString('<tbody>', $savedPreviewHtml);
        $this->assertStringNotContainsString('<thead>', $savedPreviewHtml);

        [, , $attempt] = $this->attachBundleAndBeginAttempt($bundle, 'listening');
        $takeHtml = $this->asStudent()->get(route('student.assessment.take', $attempt))->assertOk()->getContent();
        $this->assertStringContainsString('rs-at__table', $takeHtml);
        $this->assertStringContainsString('<tbody>', $takeHtml);
        $this->assertStringNotContainsString('<thead>', $takeHtml);
    }

    public function test_table_validation_rejects_invalid_structures_and_boundaries(): void
    {
        $url = route('instructor.assessment-bank.bundles.store', $this->topic);

        // Jumlah kolom antar-baris tidak seragam
        $this->asInstructor()->post($url, $this->tablePayload('listening', [
            'layout' => [
                'type' => 'table',
                'title' => null,
                'has_header' => true,
                'rows' => [
                    ['A', 'B', 'C'],
                    ['{{0}}', 'Only two cols'],
                ],
            ],
            'items' => [['keys' => 'one']],
        ]))->assertSessionHasErrors('layout.rows');

        // Melebihi 15 baris
        $rows16 = array_fill(0, 16, ['a', 'b']);
        $rows16[1][0] = '{{0}}';
        $this->asInstructor()->post($url, $this->tablePayload('listening', [
            'layout' => ['type' => 'table', 'has_header' => false, 'rows' => $rows16],
            'items' => [['keys' => 'one']],
        ]))->assertSessionHasErrors('layout.rows');

        // Melebihi 8 kolom
        $cols9 = array_fill(0, 9, 'cell');
        $cols9[0] = '{{0}}';
        $this->asInstructor()->post($url, $this->tablePayload('listening', [
            'layout' => ['type' => 'table', 'has_header' => false, 'rows' => [$cols9]],
            'items' => [['keys' => 'one']],
        ]))->assertSessionHasErrors('layout.rows.0');

        // Panjang sel melebihi 1000 karakter
        $this->asInstructor()->post($url, $this->tablePayload('listening', [
            'layout' => [
                'type' => 'table',
                'has_header' => false,
                'rows' => [[str_repeat('a', 996).'{{0}}']],
            ],
            'items' => [['keys' => 'one']],
        ]))->assertSessionHasErrors('layout.rows.0.0');

        // Tanpa celah
        $this->asInstructor()->post($url, $this->tablePayload('listening', [
            'layout' => ['type' => 'table', 'has_header' => false, 'rows' => [['No gap here']]],
            'items' => [['keys' => 'one']],
        ]))->assertSessionHasErrors('layout.rows');

        // Lebih dari 50 celah (51 items dan 51 token dengan 50 items)
        $rowsWith51Tokens = [];
        for ($r = 0; $r < 11; $r++) {
            $row = [];
            for ($c = 0; $c < 5; $c++) {
                $idx = $r * 5 + $c;
                $row[] = $idx < 51 ? '{{'.$idx.'}}' : 'text';
            }
            $rowsWith51Tokens[] = $row;
        }
        $items51 = array_fill(0, 51, ['keys' => 'ans']);
        $items50 = array_fill(0, 50, ['keys' => 'ans']);

        $this->asInstructor()->post($url, $this->tablePayload('listening', [
            'layout' => ['type' => 'table', 'has_header' => false, 'rows' => $rowsWith51Tokens],
            'items' => $items51,
        ]))->assertSessionHasErrors('items');

        $this->asInstructor()->post($url, $this->tablePayload('listening', [
            'layout' => ['type' => 'table', 'has_header' => false, 'rows' => $rowsWith51Tokens],
            'items' => $items50,
        ]))->assertSessionHasErrors([
            'layout.rows' => 'Satu bundle berisi paling banyak 50 kotak kosong.',
        ]);

        // Token duplikat
        $this->asInstructor()->post($url, $this->tablePayload('listening', [
            'layout' => ['type' => 'table', 'has_header' => false, 'rows' => [['{{0}}', '{{0}}']]],
            'items' => [['keys' => 'a'], ['keys' => 'b']],
        ]))->assertSessionHasErrors('layout.rows');

        // Token tidak berurutan
        $this->asInstructor()->post($url, $this->tablePayload('listening', [
            'layout' => ['type' => 'table', 'has_header' => false, 'rows' => [['{{1}}', '{{0}}']]],
            'items' => [['keys' => 'a'], ['keys' => 'b']],
        ]))->assertSessionHasErrors('layout.rows');

        $this->assertSame(0, AssessmentBundle::count());
    }

    public function test_flowchart_validation_rejects_invalid_structures_and_boundaries(): void
    {
        $url = route('instructor.assessment-bank.bundles.store', $this->topic);

        // Melebihi 15 langkah
        $steps16 = array_fill(0, 16, ['heading' => null, 'body' => 'Step text']);
        $steps16[0]['body'] = 'Step {{0}}';
        $this->asInstructor()->post($url, $this->flowchartPayload('listening', [
            'layout' => ['type' => 'flowchart', 'steps' => $steps16],
            'items' => [['keys' => 'one']],
        ]))->assertSessionHasErrors('layout.steps');

        // Body langkah kosong
        $this->asInstructor()->post($url, $this->flowchartPayload('listening', [
            'layout' => [
                'type' => 'flowchart',
                'steps' => [
                    ['heading' => 'S1', 'body' => ''],
                    ['heading' => 'S2', 'body' => 'Has {{0}}'],
                ],
            ],
            'items' => [['keys' => 'one']],
        ]))->assertSessionHasErrors('layout.steps.0.body');

        // Panjang heading melebihi 150 karakter
        $this->asInstructor()->post($url, $this->flowchartPayload('listening', [
            'layout' => [
                'type' => 'flowchart',
                'steps' => [
                    ['heading' => str_repeat('h', 151), 'body' => 'Step {{0}}'],
                ],
            ],
            'items' => [['keys' => 'one']],
        ]))->assertSessionHasErrors('layout.steps.0.heading');

        // Panjang body melebihi 1000 karakter
        $this->asInstructor()->post($url, $this->flowchartPayload('listening', [
            'layout' => [
                'type' => 'flowchart',
                'steps' => [
                    ['heading' => 'S1', 'body' => str_repeat('b', 996).'{{0}}'],
                ],
            ],
            'items' => [['keys' => 'one']],
        ]))->assertSessionHasErrors('layout.steps.0.body');

        // Tanpa celah
        $this->asInstructor()->post($url, $this->flowchartPayload('listening', [
            'layout' => ['type' => 'flowchart', 'steps' => [['heading' => 'S1', 'body' => 'Tanpa celah']]],
            'items' => [['keys' => 'one']],
        ]))->assertSessionHasErrors('layout.steps');

        // Lebih dari 50 celah (51 items dan 51 token dengan 50 items)
        $stepsWith51Tokens = [];
        for ($s = 0; $s < 11; $s++) {
            $tokens = [];
            for ($k = 0; $k < 5; $k++) {
                $idx = $s * 5 + $k;
                if ($idx < 51) {
                    $tokens[] = '{{'.$idx.'}}';
                }
            }
            $stepsWith51Tokens[] = ['heading' => null, 'body' => implode(' ', $tokens)];
        }
        $items51 = array_fill(0, 51, ['keys' => 'ans']);
        $items50 = array_fill(0, 50, ['keys' => 'ans']);

        $this->asInstructor()->post($url, $this->flowchartPayload('listening', [
            'layout' => ['type' => 'flowchart', 'steps' => $stepsWith51Tokens],
            'items' => $items51,
        ]))->assertSessionHasErrors('items');

        $this->asInstructor()->post($url, $this->flowchartPayload('listening', [
            'layout' => ['type' => 'flowchart', 'steps' => $stepsWith51Tokens],
            'items' => $items50,
        ]))->assertSessionHasErrors([
            'layout.steps' => 'Satu bundle berisi paling banyak 50 kotak kosong.',
        ]);

        // Token duplikat
        $this->asInstructor()->post($url, $this->flowchartPayload('listening', [
            'layout' => [
                'type' => 'flowchart',
                'steps' => [
                    ['heading' => 'S1', 'body' => 'First {{0}}'],
                    ['heading' => 'S2', 'body' => 'Second {{0}}'],
                ],
            ],
            'items' => [['keys' => 'a'], ['keys' => 'b']],
        ]))->assertSessionHasErrors('layout.steps');

        // Token tidak berurutan
        $this->asInstructor()->post($url, $this->flowchartPayload('listening', [
            'layout' => [
                'type' => 'flowchart',
                'steps' => [
                    ['heading' => 'S1', 'body' => 'First {{1}}'],
                    ['heading' => 'S2', 'body' => 'Second {{0}}'],
                ],
            ],
            'items' => [['keys' => 'a'], ['keys' => 'b']],
        ]))->assertSessionHasErrors('layout.steps');

        // Jumlah token tidak cocok dengan items
        $this->asInstructor()->post($url, $this->flowchartPayload('listening', [
            'layout' => ['type' => 'flowchart', 'steps' => [['heading' => 'S1', 'body' => 'Only {{0}}']]],
            'items' => [['keys' => 'a'], ['keys' => 'b']],
        ]))->assertSessionHasErrors('layout.steps');

        $this->assertSame(0, AssessmentBundle::count());
    }

    public function test_xss_is_escaped_in_table_title_and_cells_while_gap_inputs_render_intact(): void
    {
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->tablePayload('listening', [
                'layout' => [
                    'type' => 'table',
                    'title' => '<script>alert("title")</script><b>Title</b>',
                    'has_header' => true,
                    'rows' => [
                        ['<script>alert("h")</script>', 'Col 2'],
                        ['<img src=x onerror=alert(1)> {{0}}', "Line 1\nLine 2 {{1}}"],
                    ],
                ],
                'items' => [
                    ['keys' => 'alpha'],
                    ['keys' => 'beta'],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $tableBundle = AssessmentBundle::with('items')->where('catalog_key', 'ielts.listening.table_completion')->firstOrFail();

        $tablePreview = $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $tableBundle))
            ->assertOk()
            ->json('html');

        $this->assertStringNotContainsString('<script>alert("title")</script>', $tablePreview);
        $this->assertStringNotContainsString('<b>Title</b>', $tablePreview);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;title&quot;)&lt;/script&gt;&lt;b&gt;Title&lt;/b&gt;', $tablePreview);
        $this->assertStringNotContainsString('<script>alert("h")</script>', $tablePreview);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;h&quot;)&lt;/script&gt;', $tablePreview);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $tablePreview);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $tablePreview);
        $this->assertStringContainsString('Line 1<br>Line 2', $tablePreview);
        $this->assertStringContainsString('data-answer', $tablePreview);
        $this->assertSame(2, substr_count($tablePreview, 'class="rs-at__gap-input"'));
    }

    public function test_xss_is_escaped_in_flowchart_title_heading_and_body_while_gap_inputs_render_intact(): void
    {
        $this->asInstructor()
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->flowchartPayload('listening', [
                'layout' => [
                    'type' => 'flowchart',
                    'title' => '<script>alert("ftitle")</script><i>Safe Flow</i>',
                    'steps' => [
                        [
                            'heading' => '<script>alert("head")</script>',
                            'body' => "Check <script>alert(\"body\")</script>\nNext {{0}}",
                        ],
                    ],
                ],
                'items' => [
                    ['keys' => 'safe'],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $flowBundle = AssessmentBundle::with('items')->where('catalog_key', 'ielts.listening.flow_chart_completion')->firstOrFail();

        $flowPreview = $this->asInstructor()
            ->getJson(route('instructor.assessment-bank.bundles.preview.show', $flowBundle))
            ->assertOk()
            ->json('html');

        $this->assertStringNotContainsString('<script>alert("ftitle")</script>', $flowPreview);
        $this->assertStringNotContainsString('<i>Safe Flow</i>', $flowPreview);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;ftitle&quot;)&lt;/script&gt;&lt;i&gt;Safe Flow&lt;/i&gt;', $flowPreview);
        $this->assertStringNotContainsString('<script>alert("head")</script>', $flowPreview);
        $this->assertStringNotContainsString('<script>alert("body")</script>', $flowPreview);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;head&quot;)&lt;/script&gt;', $flowPreview);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;body&quot;)&lt;/script&gt;', $flowPreview);
        $this->assertStringContainsString('<br>Next', $flowPreview);
        $this->assertStringContainsString('data-answer', $flowPreview);
        $this->assertSame(1, substr_count($flowPreview, 'class="rs-at__gap-input"'));
    }

    public function test_table_editor_loads_and_recovers_old_layout_state_on_validation_error(): void
    {
        $tableFormUrl = route('instructor.assessment-bank.bundles.create', [
            $this->topic,
            'exam' => 'ielts',
            'section' => 'listening',
            'type' => 'ielts.listening.table_completion',
        ]);

        $this->asInstructor()->get($tableFormUrl)
            ->assertOk()
            ->assertSee('bundle-table-card', false)
            ->assertSee('assessment-bundle-builders.js', false)
            ->assertSee('Baris pertama adalah header kolom');

        $expectedRows = [
            ['Slot', 'Detail'],
            ['08:00', 'Open {{0}}'],
        ];

        $this->asInstructor()->from($tableFormUrl)
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->tablePayload('listening', [
                'title' => '',
                'layout' => [
                    'type' => 'table',
                    'title' => 'Restored Timetable',
                    'has_header' => '0',
                    'rows' => $expectedRows,
                ],
                'items' => [
                    ['keys' => 'gate'],
                ],
            ]))
            ->assertRedirect($tableFormUrl)
            ->assertSessionHasErrors('title');

        $recoveredHtml = $this->asInstructor()->get($tableFormUrl)
            ->assertOk()
            ->assertSee('Restored Timetable')
            ->getContent();

        $state = $this->extractFormState($recoveredHtml);
        $this->assertSame('table', $state['layout']['type']);
        $this->assertSame('Restored Timetable', $state['layout']['title']);
        $this->assertSame($expectedRows, $state['layout']['rows']);
        $this->assertFalse((bool) $state['layout']['has_header']);

        $this->assertSame(1, preg_match('/<input[^>]*id="layout_has_header"[^>]*>/', $recoveredHtml, $checkbox));
        $this->assertStringNotContainsString('checked', $checkbox[0]);
    }

    public function test_flowchart_editor_loads_and_recovers_old_layout_state_on_validation_error(): void
    {
        $flowFormUrl = route('instructor.assessment-bank.bundles.create', [
            $this->topic,
            'exam' => 'ielts',
            'section' => 'reading',
            'type' => 'ielts.reading.flow_chart_completion',
        ]);

        $this->asInstructor()->get($flowFormUrl)
            ->assertOk()
            ->assertSee('bundle-flowchart-card', false)
            ->assertSee('assessment-bundle-builders.js', false)
            ->assertSee('+ Tambah langkah');

        $expectedSteps = [
            ['heading' => 'Input', 'body' => 'Receive {{0}} material.'],
            ['heading' => 'Output', 'body' => 'Deliver {{1}} product.'],
        ];

        $this->asInstructor()->from($flowFormUrl)
            ->post(route('instructor.assessment-bank.bundles.store', $this->topic), $this->flowchartPayload('reading', [
                'title' => '',
                'layout' => [
                    'type' => 'flowchart',
                    'title' => 'Restored Flow',
                    'steps' => $expectedSteps,
                ],
                'items' => [
                    ['keys' => 'raw'],
                    ['keys' => 'final'],
                ],
            ]))
            ->assertRedirect($flowFormUrl)
            ->assertSessionHasErrors('title');

        $recoveredHtml = $this->asInstructor()->get($flowFormUrl)
            ->assertOk()
            ->assertSee('Restored Flow')
            ->getContent();

        $state = $this->extractFormState($recoveredHtml);
        $this->assertSame('flowchart', $state['layout']['type']);
        $this->assertSame('Restored Flow', $state['layout']['title']);
        $this->assertSame($expectedSteps, $state['layout']['steps']);
    }

    public function test_type_picker_shows_visual_samples_for_table_and_flowchart(): void
    {
        $this->asInstructor()
            ->get(route('instructor.assessment-bank.bundles.create', [
                $this->topic,
                'exam' => 'ielts',
                'section' => 'listening',
            ]))
            ->assertOk()
            ->assertSee('rs-at__table', false)
            ->assertSee('rs-at__flow-step', false)
            ->assertSee('rs-at__flow-arrow', false);
    }
}
