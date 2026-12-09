<?php

namespace App\Console\Commands;

use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Services\Ai\ChatClient;
use App\Services\Writing\BandCalculator;
use App\Services\Writing\PromptBuilder;
use App\Services\Writing\ResponseValidator;
use App\Services\Writing\Rubrics;
use App\Services\Writing\RuleChecker;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;

/**
 * Menjalankan pipeline penilaian Writing (Run 10) secara lokal tanpa DB terhadap file CSV contoh
 * untuk mengukur akurasi (MAE band, % selisih <= 0.5, % selisih <= 1.0) per model dan versi prompt.
 */
class CalibrateWriting extends Command
{
    private const REQUIRED_COLUMNS = ['task_kind', 'prompt', 'key_points', 'essay', 'expected'];

    private const IELTS_MAX_MAE = 0.75;

    private const IELTS_MIN_WITHIN_HALF_PCT = 70.0;

    private const TOEFL_MIN_WITHIN_ONE_PCT = 70.0;

    protected $signature = 'writing:calibrate
        {csv : Path ke file CSV kalibrasi (kolom: task_kind, prompt, key_points, essay, expected)}
        {--prompt-version= : Versi templat prompt (bawaan mengikuti PromptBuilder::defaultVersionFor, mis. v2 untuk IELTS dan v1 untuk TOEFL)}
        {--provider= : Paksa satu provider AI dari config/ai.php (bawaan mengikuti ai.providers_order)}
        {--model= : Timpa nama model untuk provider yang dijalankan}';

    protected $description = 'Kalibrasi pipeline penilaian Writing AI menggunakan file CSV tanpa database.';

    public function handle(): int
    {
        $csvPath = (string) $this->argument('csv');
        if (! is_file($csvPath) || ! is_readable($csvPath)) {
            $this->error("File CSV tidak ditemukan atau tidak dapat dibaca: {$csvPath}");

            return self::FAILURE;
        }

        $promptVersionOpt = $this->option('prompt-version');
        $promptVersion = is_string($promptVersionOpt) && trim($promptVersionOpt) !== ''
            ? trim($promptVersionOpt)
            : null;

        if ($promptVersion !== null && ! PromptBuilder::isValidVersion($promptVersion)) {
            $this->error("Versi prompt tidak valid: {$promptVersion}");

            return self::FAILURE;
        }

        $providerOpt = $this->option('provider');
        if (is_string($providerOpt) && trim($providerOpt) !== '') {
            $forcedProvider = trim($providerOpt);
            if (! is_array(config("ai.providers.{$forcedProvider}"))) {
                $this->error("Provider AI tidak dikenal di config/ai.php: {$forcedProvider}");

                return self::FAILURE;
            }
            $providers = [$forcedProvider];
        } else {
            $providers = array_values(array_map('strval', (array) config('ai.providers_order', [])));
        }

        $modelOpt = $this->option('model');
        $modelOverride = is_string($modelOpt) && trim($modelOpt) !== '' ? trim($modelOpt) : null;

        try {
            $rows = $this->readCsvRows($csvPath);
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($rows === []) {
            $this->error('File CSV tidak memiliki baris data untuk dikalibrasi.');

            return self::FAILURE;
        }

        $tableRows = [];
        $evaluated = 0;
        $failed = 0;
        $absDiffSum = 0.0;
        $signedDiffSum = 0.0;
        $withinHalf = 0;
        $withinOne = 0;
        $ieltsCount = 0;
        $toeflCount = 0;
        $modelsUsed = [];
        $promptVersionsUsed = [];

        foreach ($rows as $index => $row) {
            $num = $index + 1;
            $result = $this->evaluateRow($row, $promptVersion, $providers, $modelOverride);

            if (! $result['ok']) {
                $failed++;
                $tableRows[] = [
                    $num,
                    $row['task_kind'],
                    $result['word_count'],
                    '-',
                    number_format($row['expected'], 1, '.', ''),
                    '-',
                    '-',
                    'ERROR: '.mb_substr((string) $result['error'], 0, 80),
                ];

                continue;
            }

            $predicted = (float) $result['predicted'];
            $expected = $row['expected'];
            $diff = $predicted - $expected;
            $absDiff = abs($diff);

            $evaluated++;
            $absDiffSum += $absDiff;
            $signedDiffSum += $diff;

            if ($absDiff <= 0.5 + 1e-9) {
                $withinHalf++;
            }
            if ($absDiff <= 1.0 + 1e-9) {
                $withinOne++;
            }

            if (Rubrics::isIelts($row['rubric_key'])) {
                $ieltsCount++;
            } else {
                $toeflCount++;
            }

            if ($result['model'] !== '') {
                $modelsUsed[$result['model']] = true;
            }
            if (($result['prompt_version'] ?? '') !== '') {
                $promptVersionsUsed[$result['prompt_version']] = true;
            }

            $diffFormatted = ($diff >= 0 ? '+' : '').number_format($diff, 1, '.', '');

            $tableRows[] = [
                $num,
                $row['task_kind'],
                $result['word_count'],
                $result['source'],
                number_format($expected, 1, '.', ''),
                number_format($predicted, 1, '.', ''),
                $diffFormatted,
                'ok',
            ];
        }

        $this->table(
            ['#', 'Task', 'Words', 'Source', 'Expected', 'Predicted', 'Diff', 'Status'],
            $tableRows,
        );

        $this->newLine();
        $this->info('Ringkasan Kalibrasi Writing AI');

        $modelSummary = $modelsUsed !== []
            ? implode(', ', array_keys($modelsUsed))
            : ($modelOverride ?? $this->configuredModelsSummary($providers));

        $promptVersionSummary = $promptVersionsUsed !== []
            ? implode(', ', array_keys($promptVersionsUsed))
            : ($promptVersion ?? PromptBuilder::defaultVersionFor($rows[0]['rubric_key']));

        $this->line('Total esai: '.count($rows)." (Dievaluasi: {$evaluated}, Gagal: {$failed})");
        $this->line("Model: {$modelSummary}");
        $this->line("Versi prompt: {$promptVersionSummary}");
        $this->line('Versi rubrik: '.Rubrics::version());

        if ($evaluated > 0) {
            $mae = $absDiffSum / $evaluated;
            $bias = $signedDiffSum / $evaluated;
            $pctHalf = ($withinHalf / $evaluated) * 100;
            $pctOne = ($withinOne / $evaluated) * 100;

            $biasFormatted = ($bias >= 0 ? '+' : '').number_format($bias, 2, '.', '');

            $this->line('MAE band: '.number_format($mae, 2, '.', ''));
            $this->line("Rata-rata selisih (bias): {$biasFormatted} (negatif = lebih ketat)");
            $this->line('% selisih <= 0.5: '.number_format($pctHalf, 1, '.', '')."% ({$withinHalf}/{$evaluated})");
            $this->line('% selisih <= 1.0: '.number_format($pctOne, 1, '.', '')."% ({$withinOne}/{$evaluated})");

            if ($ieltsCount > 0 && $toeflCount === 0) {
                $passed = $mae <= self::IELTS_MAX_MAE + 1e-9 && $pctHalf >= self::IELTS_MIN_WITHIN_HALF_PCT - 1e-9;
                $this->line('Target IELTS (MAE <= 0.75, <= 0.5 >= 70%): '.($passed ? 'LOLOS' : 'BELUM LOLOS'));
            } elseif ($toeflCount > 0 && $ieltsCount === 0) {
                $passed = $pctOne >= self::TOEFL_MIN_WITHIN_ONE_PCT - 1e-9;
                $this->line('Target TOEFL (<= 1.0 >= 70%): '.($passed ? 'LOLOS' : 'BELUM LOLOS'));
            }
        }

        return ($failed === 0 && $evaluated > 0) ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return list<array{task_kind: string, rubric_key: string, prompt: string, key_points: string, essay: string, expected: float}>
     */
    private function readCsvRows(string $csvPath): array
    {
        $handle = fopen($csvPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Gagal membuka file CSV: {$csvPath}");
        }

        try {
            $header = fgetcsv($handle, 0, ',', '"', '\\');
            if ($header === false || $header === [null]) {
                throw new InvalidArgumentException('File CSV kosong atau header tidak valid.');
            }

            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]) ?? (string) $header[0];
            $columns = array_map(fn ($col) => strtolower(trim((string) $col)), $header);

            $missing = array_values(array_diff(self::REQUIRED_COLUMNS, $columns));
            if ($missing !== []) {
                throw new InvalidArgumentException('Kolom CSV wajib tidak lengkap: '.implode(', ', $missing));
            }

            $colIndex = array_flip($columns);
            $rows = [];
            $lineNumber = 1;

            while (($raw = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                $lineNumber++;
                if ($raw === [null] || array_filter($raw, fn ($v) => trim((string) $v) !== '') === []) {
                    continue;
                }

                $taskKind = trim((string) ($raw[$colIndex['task_kind']] ?? ''));
                $prompt = (string) ($raw[$colIndex['prompt']] ?? '');
                $keyPoints = trim((string) ($raw[$colIndex['key_points']] ?? ''));
                $essay = (string) ($raw[$colIndex['essay']] ?? '');
                $expectedRaw = trim((string) ($raw[$colIndex['expected']] ?? ''));

                if ($taskKind === '') {
                    throw new InvalidArgumentException("Baris {$lineNumber}: kolom task_kind kosong.");
                }

                $rubricKey = Rubrics::resolveKey($taskKind);

                if ($expectedRaw === '' || ! is_numeric($expectedRaw)) {
                    throw new InvalidArgumentException("Baris {$lineNumber}: kolom expected harus numerik, ditemukan '{$expectedRaw}'.");
                }

                $rows[] = [
                    'task_kind' => $taskKind,
                    'rubric_key' => $rubricKey,
                    'prompt' => $prompt,
                    'key_points' => $keyPoints,
                    'essay' => $essay,
                    'expected' => (float) $expectedRaw,
                ];
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  array{task_kind: string, rubric_key: string, prompt: string, key_points: string, essay: string, expected: float}  $row
     * @param  list<string>  $providers
     * @return array{ok: bool, word_count: int, source: string, predicted: ?float, model: string, prompt_version?: string, error: ?string}
     */
    private function evaluateRow(array $row, ?string $promptVersion, array $providers, ?string $modelOverride = null): array
    {
        $rubricKey = $row['rubric_key'];
        $rule = RuleChecker::check($row['essay'], $row['prompt'], $rubricKey);

        if ($rule->matched) {
            return [
                'ok' => true,
                'word_count' => $rule->wordCount,
                'source' => 'rule',
                'predicted' => $rule->taskScore,
                'model' => '',
                'error' => null,
            ];
        }

        [$bundle, $item] = $this->makeInMemoryBundleAndItem($row);

        try {
            $built = PromptBuilder::build($item, $bundle, $row['essay'], $rule->wordCount, 'Indonesian', $promptVersion);
        } catch (RuntimeException $e) {
            return [
                'ok' => false,
                'word_count' => $rule->wordCount,
                'source' => 'ai',
                'predicted' => null,
                'model' => '',
                'error' => $e->getMessage(),
            ];
        }

        $lastError = 'Tidak ada provider AI yang terkonfigurasi.';

        foreach ($providers as $providerName) {
            $opts = ['provider' => $providerName];
            if ($modelOverride !== null) {
                $opts['model'] = $modelOverride;
            }
            $chatResult = ChatClient::complete($built['messages'], $opts);
            if (! $chatResult->ok || $chatResult->content === null) {
                $lastError = "{$providerName}: {$chatResult->errorType} - {$chatResult->errorMessage}";

                continue;
            }

            $validated = ResponseValidator::validate($chatResult->content, $rubricKey, $row['essay']);
            if (! $validated->ok || $validated->criteria === null || $validated->feedback === null) {
                $lastError = "{$providerName}: bad_response - {$validated->error}";

                continue;
            }

            return [
                'ok' => true,
                'word_count' => $rule->wordCount,
                'source' => "ai:{$providerName}",
                'predicted' => BandCalculator::taskScore($rubricKey, $validated->criteria),
                'model' => $modelOverride ?? (string) config("ai.providers.{$providerName}.model", ''),
                'prompt_version' => $built['prompt_version'],
                'error' => null,
            ];
        }

        return [
            'ok' => false,
            'word_count' => $rule->wordCount,
            'source' => 'ai',
            'predicted' => null,
            'model' => '',
            'error' => $lastError,
        ];
    }

    /**
     * @param  array{task_kind: string, rubric_key: string, prompt: string, key_points: string, essay: string, expected: float}  $row
     * @return array{0: AssessmentBundle, 1: AssessmentItem}
     */
    private function makeInMemoryBundleAndItem(array $row): array
    {
        $catalogKey = Rubrics::catalogKeyFor($row['rubric_key']);
        $catalogEntry = $catalogKey !== null ? config("assessment_catalog.{$catalogKey}") : null;
        $defaultSettings = is_array($catalogEntry['default_settings'] ?? null) ? $catalogEntry['default_settings'] : [];

        $settings = array_merge($defaultSettings, [
            'task_kind' => $row['rubric_key'],
        ]);

        if ($row['key_points'] !== '') {
            $settings['key_points'] = $row['key_points'];
        }

        $bundle = new AssessmentBundle([
            'catalog_key' => $catalogKey ?? $row['rubric_key'],
            'exam' => Rubrics::isIelts($row['rubric_key']) ? 'ielts' : 'toefl_ibt',
            'section' => 'writing',
            'instructions' => is_string($catalogEntry['default_instructions'] ?? null) ? $catalogEntry['default_instructions'] : null,
            'settings' => $settings,
        ]);

        $item = new AssessmentItem([
            'position' => 1,
            'mechanism' => AssessmentItem::MECHANISM_WRITING,
            'prompt' => $row['prompt'],
            'answer' => [],
            'points' => 0,
        ]);

        return [$bundle, $item];
    }

    /**
     * @param  list<string>  $providers
     */
    private function configuredModelsSummary(array $providers): string
    {
        $models = [];
        foreach ($providers as $provider) {
            $model = (string) config("ai.providers.{$provider}.model", '');
            if ($model !== '') {
                $models[] = $model;
            }
        }

        return $models !== [] ? implode(', ', array_unique($models)) : '-';
    }
}
