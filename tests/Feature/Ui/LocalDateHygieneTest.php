<?php

namespace Tests\Feature\Ui;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Prevent new manual timezone conversions in Blade views.
 * Models with display timestamps must use App\Traits\HasLocalDates instead so
 * Auth::user()->timezone -> session('user_timezone') -> config('app.timezone')
 * fallback is applied consistently.
 */
class LocalDateHygieneTest extends TestCase
{
    /**
     * Existing legacy Blade views with manual timezone conversion.
     * Do not add new entries here; add App\Traits\HasLocalDates to the model instead.
     */
    private const ALLOWLIST = [
        'resources/views/instructor/assessments/writing/index.blade.php',
        'resources/views/instructor/assessments/writing/show.blade.php',
        'resources/views/instructor/assignments/partials/_submission_table.blade.php',
        'resources/views/instructor/courses/index.blade.php',
        'resources/views/instructor/dashboard.blade.php',
        'resources/views/instructor/lessons/edit-lessonpolling.blade.php',
        'resources/views/instructor/quizzes/results/index.blade.php',
        'resources/views/student/assessments/partials/_attempt_history.blade.php',
        'resources/views/student/assessments/partials/_summary.blade.php',
        'resources/views/student/assessments/result.blade.php',
        'resources/views/student/certificates/index.blade.php',
        'resources/views/student/checkout/show.blade.php',
        'resources/views/student/checkout/success.blade.php',
        'resources/views/student/dashboard.blade.php',
        'resources/views/superadmin/impersonation-logs/index.blade.php',
    ];

    public function test_blade_views_do_not_introduce_manual_timezone_conversion(): void
    {
        $found = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $relative = str_replace('\\', '/', str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()));
            if (in_array($relative, self::ALLOWLIST, true)) {
                continue;
            }

            foreach (explode("\n", File::get($file->getPathname())) as $i => $line) {
                if (preg_match('/(?:->(?:set)?timezone\s*\(|(?:auth\(\)|Auth::user\(\))\??->timezone\b)/i', $line)) {
                    $found[] = $relative.':'.($i + 1);
                }
            }
        }

        $this->assertSame(
            [],
            $found,
            "Manual timezone conversion found in Blade views (use App\\Traits\\HasLocalDates on the model instead):\n".implode("\n", $found),
        );
    }
}
