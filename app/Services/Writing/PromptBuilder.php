<?php

namespace App\Services\Writing;

use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Support\HtmlText;
use RuntimeException;

/**
 * Membangun pesan system + user untuk penilaian Writing AI dari templat resources/prompts/writing/*.{version}.md.
 * Privasi (K-13): tidak pernah menyertakan nama, email, atau id siswa.
 * Prompt injection: esai dibungkus <essay>...</essay> (tag penutup di dalam esai dinetralkan).
 */
class PromptBuilder
{
    public const PROMPT_VERSION = 'v1';

    public const IELTS_PROMPT_VERSION = 'v2';

    public static function defaultVersionFor(string $rubricKey): string
    {
        return Rubrics::isIelts($rubricKey)
            ? self::IELTS_PROMPT_VERSION
            : self::PROMPT_VERSION;
    }

    public static function isValidVersion(string $version): bool
    {
        return preg_match('/^[a-z0-9_-]+$/i', $version) === 1;
    }

    /**
     * @return array{
     *     rubric_key: string,
     *     rubric_version: string,
     *     prompt_version: string,
     *     messages: list<array{role: string, content: string}>
     * }
     */
    public static function build(
        AssessmentItem $item,
        AssessmentBundle $bundle,
        string $essay,
        int $wordCount,
        string $feedbackLanguage = 'Indonesian',
        ?string $promptVersion = null,
    ): array {
        $rubricKey = Rubrics::resolveKeyForBundle($bundle);
        $rubricVersion = Rubrics::version();
        $promptVersion = ($promptVersion !== null && trim($promptVersion) !== '')
            ? trim($promptVersion)
            : self::defaultVersionFor($rubricKey);

        if (! self::isValidVersion($promptVersion)) {
            throw new RuntimeException("Versi prompt writing tidak valid: {$promptVersion}");
        }

        $templatePath = resource_path("prompts/writing/{$rubricKey}.{$promptVersion}.md");
        if (! is_file($templatePath)) {
            throw new RuntimeException("Templat prompt writing tidak ditemukan: {$templatePath}");
        }

        $template = (string) file_get_contents($templatePath);
        $systemPrompt = str_replace(
            ['{{RUBRIC}}', '{{FEEDBACK_LANGUAGE}}'],
            [Rubrics::formatForPrompt($rubricKey), $feedbackLanguage],
            $template,
        );

        $settings = (array) ($bundle->settings ?? []);
        $minWords = isset($settings['min_words']) && is_numeric($settings['min_words']) ? (int) $settings['min_words'] : null;
        $keyPoints = is_string($settings['key_points'] ?? null) ? trim($settings['key_points']) : '';
        $requiredPoints = is_array($settings['required_points'] ?? null)
            ? array_values(array_filter(array_map(fn ($p) => is_string($p) ? trim($p) : '', $settings['required_points']), fn (string $p) => $p !== ''))
            : [];

        $instructionsPlain = self::plainText($bundle->instructions);
        $promptPlain = self::plainText($item->prompt);

        $userParts = [];
        $userParts[] = 'Task type: '.Rubrics::get($rubricKey)['label'];
        if ($minWords !== null) {
            $status = $wordCount < $minWords ? ' (UNDER MINIMUM)' : '';
            $userParts[] = "Minimum word count: {$minWords}";
            $userParts[] = "Server word count (excluding copied prompt sentences): {$wordCount}{$status}";
        } else {
            $userParts[] = "Server word count (excluding copied prompt sentences): {$wordCount}";
        }

        if ($instructionsPlain !== '') {
            $userParts[] = "\nTask instructions:\n{$instructionsPlain}";
        }

        if ($promptPlain !== '') {
            $userParts[] = "\nTask prompt:\n{$promptPlain}";
        }

        if ($keyPoints !== '') {
            $userParts[] = "\nKey visual points (chart/table/diagram summary):\n{$keyPoints}";
        }

        if ($requiredPoints !== []) {
            $bullets = implode("\n", array_map(fn (string $p) => '- '.$p, $requiredPoints));
            $userParts[] = "\nRequired points checklist:\n{$bullets}";
        }

        $safeEssay = str_ireplace(['<essay>', '</essay>'], ['[essay]', '[/essay]'], trim($essay));
        $userParts[] = "\nStudent essay:\n<essay>\n{$safeEssay}\n</essay>";

        return [
            'rubric_key' => $rubricKey,
            'rubric_version' => $rubricVersion,
            'prompt_version' => $promptVersion,
            'messages' => [
                ['role' => 'system', 'content' => trim($systemPrompt)],
                ['role' => 'user', 'content' => implode("\n", $userParts)],
            ],
        ];
    }

    public static function plainText(?string $html): string
    {
        return HtmlText::toPlainText($html);
    }
}
