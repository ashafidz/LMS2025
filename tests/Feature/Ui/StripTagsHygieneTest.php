<?php

namespace Tests\Feature\Ui;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Prevent raw strip_tags() in app/ without block-tag normalization (tasks/lessons.md 2026-11-05).
 * New HTML-to-plain-text conversions must use App\Support\HtmlText::toPlainText().
 */
class StripTagsHygieneTest extends TestCase
{
    /**
     * Existing intentional usages (empty-HTML checks preserving media tags, or already preceded by block spacing).
     * Do not add new entries here for HTML-to-plain-text conversion; use HtmlText::toPlainText() instead.
     */
    private const ALLOWLIST = [
        'app/Support/HtmlText.php',
        'app/Models/Question.php',
        'app/Http/Requests/StoreAssessmentBundleRequest.php',
        'app/Http/Controllers/Instructor/QuestionController.php',
        'app/Services/Assessment/BundleView.php',
        'app/Services/Assessment/Layout/InlineGapsBuilder.php',
    ];

    public function test_app_code_does_not_introduce_raw_strip_tags_calls(): void
    {
        $found = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace('\\', '/', str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()));
            if (in_array($relative, self::ALLOWLIST, true)) {
                continue;
            }

            foreach (explode("\n", File::get($file->getPathname())) as $i => $line) {
                if (preg_match('/(?<![\w$])strip_tags\s*\(/', $line)) {
                    $found[] = $relative.':'.($i + 1);
                }
            }
        }

        $this->assertSame(
            [],
            $found,
            "Raw strip_tags() found in app/ (use App\\Support\\HtmlText::toPlainText() so block tags do not glue words):\n".implode("\n", $found),
        );
    }
}
