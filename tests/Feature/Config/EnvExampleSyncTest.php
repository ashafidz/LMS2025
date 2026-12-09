<?php

namespace Tests\Feature\Config;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Keep .env.example in sync with application env() keys in config/*.php (AGENTS.md).
 */
class EnvExampleSyncTest extends TestCase
{
    /** Standard Laravel skeleton config files whose optional framework env vars are intentionally omitted. */
    private const FRAMEWORK_CONFIG_FILES = [
        'app.php',
        'auth.php',
        'cache.php',
        'database.php',
        'filesystems.php',
        'fortify.php',
        'logging.php',
        'mail.php',
        'permission.php',
        'queue.php',
        'services.php',
        'session.php',
    ];

    /** App-owned prefixes that must be documented in .env.example even inside standard Laravel config files. */
    private const APP_ENV_PREFIXES = [
        'AI_',
        'XENDIT_',
        'RECAPTCHA_',
        'AUTH_REGISTER_',
    ];

    public function test_custom_config_env_variables_are_documented_in_env_example(): void
    {
        $envExample = File::get(base_path('.env.example'));
        preg_match_all('/^\s*#?\s*([A-Z][A-Z0-9_]*)=/m', $envExample, $documentedMatches);
        $documented = array_fill_keys($documentedMatches[1] ?? [], true);

        $missing = [];

        foreach (File::glob(config_path('*.php')) as $path) {
            $filename = basename($path);
            $isCustomFile = ! in_array($filename, self::FRAMEWORK_CONFIG_FILES, true);
            $contents = File::get($path);

            preg_match_all("/\benv\s*\(\s*['\"]([A-Z][A-Z0-9_]*)['\"]/", $contents, $matches);

            foreach (array_unique($matches[1] ?? []) as $var) {
                $isAppPrefixed = false;
                foreach (self::APP_ENV_PREFIXES as $prefix) {
                    if (str_starts_with($var, $prefix)) {
                        $isAppPrefixed = true;
                        break;
                    }
                }

                if (($isCustomFile || $isAppPrefixed) && ! isset($documented[$var])) {
                    $missing[] = "config/{$filename}: {$var}";
                }
            }
        }

        $this->assertSame(
            [],
            $missing,
            "Undocumented env() variables found in config/ (add them to .env.example):\n".implode("\n", $missing),
        );
    }
}
