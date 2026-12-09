#!/usr/bin/env bash
# Preflight checks before local browser QA against MySQL.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

if command -v mise >/dev/null 2>&1; then
  eval "$(mise env -s bash)"
fi

echo "=== Local Browser QA Preflight ==="
echo "PHP: $(php -r 'echo PHP_VERSION;')"

echo ""
echo "[1/4] Chrome remote debugging"
if [ -f "$HOME/.config/google-chrome/DevToolsActivePort" ]; then
  if pgrep -f "google-chrome|chrome" >/dev/null 2>&1; then
    echo "  OK: DevToolsActivePort exists and Chrome is running."
  else
    echo "  WARN: DevToolsActivePort exists, but Chrome does not appear to be running."
  fi
else
  echo "  WARN: DevToolsActivePort missing. Enable chrome://inspect/#remote-debugging in Chrome."
fi

echo ""
echo "[2/4] Local dev server (http://127.0.0.1:8000)"
HTTP_CODE="$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:8000 || true)"
if [ "$HTTP_CODE" = "000" ] || [ -z "$HTTP_CODE" ]; then
  echo "  WARN: Nothing listening on 127.0.0.1:8000 (start with: composer dev or mise exec -- php artisan serve)."
else
  echo "  OK: 127.0.0.1:8000 responded with HTTP $HTTP_CODE."
fi

echo ""
echo "[3/4] Local MySQL migration status"
PENDING="$(php artisan migrate:status --no-ansi | grep 'Pending' || true)"
if [ -n "$PENDING" ]; then
  echo "  WARN: Pending migrations on local DB (run: mise exec -- php artisan migrate):"
  echo "$PENDING"
else
  echo "  OK: No pending migrations."
fi

echo ""
echo "[4/4] .env vs .env.example (non-secret drift)"
if [ ! -f .env ]; then
  echo "  WARN: .env file not found."
else
  php -r '
    $parse = function (string $file): array {
        $vars = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === "" || str_starts_with($trimmed, "#") || ! str_contains($trimmed, "=")) {
                continue;
            }
            [$k, $v] = explode("=", $trimmed, 2);
            $vars[trim($k)] = trim($v, " \t\n\r\0\x0B\"'\''");
        }
        return $vars;
    };
    $example = $parse(".env.example");
    $env = $parse(".env");
    $secretPattern = "/(KEY|SECRET|PASSWORD|TOKEN|USERNAME|HOST|PORT|DATABASE|URL|FROM_ADDRESS)$/i";
    $missing = array_diff_key($example, $env);
    if ($missing !== []) {
        echo "  WARN: Keys in .env.example missing from .env: " . implode(", ", array_keys($missing)) . "\n";
    }
    $diffs = [];
    foreach ($example as $k => $v) {
        if (! array_key_exists($k, $env) || $v === "" || preg_match($secretPattern, $k)) {
            continue;
        }
        if ($env[$k] !== $v) {
            $diffs[] = "{$k}: .env={$env[$k]} (example={$v})";
        }
    }
    if ($diffs !== []) {
        echo "  INFO: Non-secret values differing from .env.example:\n";
        foreach ($diffs as $d) {
            echo "    - {$d}\n";
        }
    } elseif ($missing === []) {
        echo "  OK: .env has all .env.example keys and matching non-secret defaults.\n";
    }
  '
fi
