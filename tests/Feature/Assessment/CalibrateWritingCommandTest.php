<?php

namespace Tests\Feature\Assessment;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class CalibrateWritingCommandTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.providers_order' => ['nvidia', 'openrouter'],
            'ai.timeout' => 40,
            'ai.temperature' => 0,
            'ai.providers.nvidia' => [
                'base_url' => 'https://integrate.api.nvidia.com/v1',
                'api_key' => 'nvapi-test-key',
                'model' => 'nvidia/nemotron-3-ultra-550b-a55b',
                'rpm' => 40,
                'supports_json_format' => true,
            ],
            'ai.providers.openrouter' => [
                'base_url' => 'https://openrouter.ai/api/v1',
                'api_key' => 'or-test-key',
                'model' => 'nvidia/nemotron-3-ultra-550b-a55b:free',
                'rpm' => 20,
                'supports_json_format' => true,
            ],
        ]);

        RateLimiter::clear('ai:nvidia');
        RateLimiter::clear('ai:openrouter');
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        parent::tearDown();
    }

    public function test_calibrate_runs_pipeline_without_db_and_outputs_table_and_summary(): void
    {
        $essay1 = 'The chart illustrates steady sales growth over the five year period from one hundred to five hundred units across all regions with clear upward momentum and strong seasonal demand in the final quarter.';
        $essay2 = 'Many people argue that remote work improves employee productivity and work-life balance. In my opinion, flexible arrangements benefit both workers and companies when clear communication standards are maintained consistently across teams.';
        $shortEssay = 'Short answer under twenty words.';

        $csvPath = $this->createCsv([
            ['task_kind', 'prompt', 'key_points', 'essay', 'expected'],
            ['task1_academic', 'Describe the sales chart.', 'Sales rose from 100 to 500.', $essay1, '6.5'],
            ['task2', 'Discuss remote work.', '', $essay2, '7.0'],
            ['task2', 'Discuss remote work.', '', $shortEssay, '1.0'],
        ]);

        $aiResponses = [
            // Row 1: (6+6+6+7)/4 = 6.25 -> 6.5 (diff 0.0)
            json_encode([
                'criteria' => ['TA' => 6, 'CC' => 6, 'LR' => 6, 'GRA' => 7],
                'feedback' => 'Ringkasan tren sudah jelas.',
                'corrections' => [],
            ]),
            // Row 2: (6+6+7+7)/4 = 6.5 (diff -0.5)
            json_encode([
                'criteria' => ['TR' => 6, 'CC' => 6, 'LR' => 7, 'GRA' => 7],
                'feedback' => 'Argumen cukup terstruktur.',
                'corrections' => [],
            ]),
        ];

        $callIndex = 0;
        Http::fake(function (HttpRequest $request) use (&$callIndex, $aiResponses) {
            $content = $aiResponses[$callIndex] ?? '';
            $callIndex++;

            return Http::response([
                'choices' => [
                    ['message' => ['content' => $content]],
                ],
            ], 200);
        });

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->artisan('writing:calibrate', ['csv' => $csvPath])
            ->expectsTable(
                ['#', 'Task', 'Words', 'Source', 'Expected', 'Predicted', 'Diff', 'Status'],
                [
                    [1, 'task1_academic', 33, 'ai:nvidia', '6.5', '6.5', '+0.0', 'ok'],
                    [2, 'task2', 31, 'ai:nvidia', '7.0', '6.5', '-0.5', 'ok'],
                    [3, 'task2', 5, 'rule', '1.0', '1.0', '+0.0', 'ok'],
                ],
            )
            ->expectsOutputToContain('nvidia/nemotron-3-ultra-550b-a55b')
            ->expectsOutputToContain('Versi prompt: v2')
            ->expectsOutputToContain('MAE band: 0.17')
            ->expectsOutputToContain('% selisih <= 0.5: 100.0% (3/3)')
            ->expectsOutputToContain('% selisih <= 1.0: 100.0% (3/3)')
            ->expectsOutputToContain('Target IELTS (MAE <= 0.75, <= 0.5 >= 70%): LOLOS')
            ->assertSuccessful();

        $this->assertSame([], DB::getQueryLog(), 'writing:calibrate must not run any database queries');

        // Row 3 matched RuleChecker so only 2 HTTP calls should be made
        Http::assertSentCount(2);
        Http::assertSent(function (HttpRequest $request) {
            $userMsg = $request['messages'][1]['content'] ?? '';

            return str_contains($userMsg, 'Sales rose from 100 to 500.');
        });
    }

    public function test_calibrate_falls_back_to_second_provider_and_reports_target_not_met(): void
    {
        $essay = 'Education plays a fundamental role in shaping modern societies by equipping citizens with analytical skills, practical knowledge, and civic responsibility required for sustainable economic development across diverse communities.';
        $csvPath = $this->createCsv([
            ['task_kind', 'prompt', 'key_points', 'essay', 'expected'],
            ['ielts_task2', 'Discuss the role of education.', '', $essay, '8.0'],
        ], withBom: true);

        Http::fake([
            'integrate.api.nvidia.com/*' => Http::response(['error' => 'server down'], 500),
            'openrouter.ai/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            // (6+6+6+6)/4 = 6.0 -> diff -2.0 (MAE 2.00, 0% <= 0.5)
                            'criteria' => ['TR' => 6, 'CC' => 6, 'LR' => 6, 'GRA' => 6],
                            'feedback' => 'Perlu pengembangan ide lebih mendalam.',
                            'corrections' => [],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $this->artisan('writing:calibrate', ['csv' => $csvPath])
            ->expectsTable(
                ['#', 'Task', 'Words', 'Source', 'Expected', 'Predicted', 'Diff', 'Status'],
                [
                    [1, 'ielts_task2', 28, 'ai:openrouter', '8.0', '6.0', '-2.0', 'ok'],
                ],
            )
            ->expectsOutputToContain('Model: nvidia/nemotron-3-ultra-550b-a55b:free')
            ->expectsOutputToContain('MAE band: 2.00')
            ->expectsOutputToContain('Rata-rata selisih (bias): -2.00')
            ->expectsOutputToContain('% selisih <= 0.5: 0.0% (0/1)')
            ->expectsOutputToContain('% selisih <= 1.0: 0.0% (0/1)')
            ->expectsOutputToContain('Target IELTS (MAE <= 0.75, <= 0.5 >= 70%): BELUM LOLOS')
            ->assertSuccessful();
    }

    public function test_calibrate_validates_csv_options_and_reports_provider_failures(): void
    {
        // File tidak ada
        $this->artisan('writing:calibrate', ['csv' => '/tmp/does-not-exist-writing-cal.csv'])
            ->expectsOutputToContain('File CSV tidak ditemukan')
            ->assertFailed();

        // Kolom wajib kurang
        $missingColCsv = $this->createCsv([
            ['task_kind', 'prompt', 'essay', 'expected'],
            ['task2', 'Prompt', 'Some essay', '6.0'],
        ]);
        $this->artisan('writing:calibrate', ['csv' => $missingColCsv])
            ->expectsOutputToContain('Kolom CSV wajib tidak lengkap: key_points')
            ->assertFailed();

        // task_kind tidak dikenal
        $badTaskCsv = $this->createCsv([
            ['task_kind', 'prompt', 'key_points', 'essay', 'expected'],
            ['unknown_task', 'Prompt', '', 'Some essay', '6.0'],
        ]);
        $this->artisan('writing:calibrate', ['csv' => $badTaskCsv])
            ->expectsOutputToContain('Jenis tugas writing tidak dikenal')
            ->assertFailed();

        // expected bukan angka
        $badExpectedCsv = $this->createCsv([
            ['task_kind', 'prompt', 'key_points', 'essay', 'expected'],
            ['task2', 'Prompt', '', 'Some essay', 'band6'],
        ]);
        $this->artisan('writing:calibrate', ['csv' => $badExpectedCsv])
            ->expectsOutputToContain('kolom expected harus numerik')
            ->assertFailed();

        // prompt-version tidak valid (path traversal)
        $validCsv = $this->createCsv([
            ['task_kind', 'prompt', 'key_points', 'essay', 'expected'],
            ['task2', 'Prompt', '', 'This essay has more than twenty words so that it passes the rule checker and actually attempts to build the prompt template for the AI provider.', '6.5'],
        ]);
        $this->artisan('writing:calibrate', ['csv' => $validCsv, '--prompt-version' => '../v1'])
            ->expectsOutputToContain('Versi prompt tidak valid')
            ->assertFailed();

        // provider tidak dikenal
        $this->artisan('writing:calibrate', ['csv' => $validCsv, '--provider' => 'unknown_provider'])
            ->expectsOutputToContain('Provider AI tidak dikenal')
            ->assertFailed();

        // Semua provider gagal -> exit FAILURE dan tampilkan ERROR
        Http::fake([
            '*' => Http::response(['error' => 'rate limited'], 429),
        ]);
        $this->artisan('writing:calibrate', ['csv' => $validCsv, '--provider' => 'nvidia'])
            ->expectsOutputToContain('Dievaluasi: 0, Gagal: 1')
            ->assertFailed();
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function createCsv(array $rows, bool $withBom = false): string
    {
        $path = tempnam(sys_get_temp_dir(), 'writing_cal_');
        $fp = fopen($path, 'wb');
        if ($withBom) {
            fwrite($fp, "\xEF\xBB\xBF");
        }
        foreach ($rows as $row) {
            fputcsv($fp, $row);
        }
        fclose($fp);

        $this->tempFiles[] = $path;

        return $path;
    }
}
