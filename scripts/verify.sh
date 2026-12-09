#!/usr/bin/env bash
# One-command verification for this Laravel project. Mirrors .github/workflows/ci.yml.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

if command -v mise >/dev/null 2>&1; then
  eval "$(mise env -s bash)"
fi

echo "========================================"
echo " Running Project Sanity Verification    "
echo "========================================"

FAILED=0

run_step() {
  local name="$1"
  local cmd="$2"
  echo ""
  echo "--> Running: $name ($cmd)..."
  if eval "$cmd"; then
    echo "    [PASS] $name"
  else
    echo "    [FAIL] $name"
    FAILED=1
  fi
}

# 1. Code style (Laravel Pint)
run_step "Code Style (Pint)" "vendor/bin/pint --test"

# 2. Blade compilation (catches syntax/parse errors in views without render tests)
run_step "Blade Compilation" "php artisan view:cache --ansi >/dev/null && php artisan view:clear --ansi >/dev/null"

# 3. Automated tests (PHPUnit, SQLite in-memory via phpunit.xml)
run_step "Tests (PHPUnit)" "php artisan config:clear --ansi >/dev/null && php artisan test"

# 4. Frontend build (Vite)
run_step "Build (Vite)" "npm run build"

# 5. First-party JS syntax & Node unit tests (public/js/*.js is not bundled by Vite)
run_step "JS Syntax & Unit Tests" "find public/js -maxdepth 1 -type f -name '*.js' -print0 | xargs -0 -n1 node --check && node --test tests/Js/*.test.mjs"

# 6. Plain ASCII punctuation check on added lines and new files
run_step "Plain ASCII Punctuation" "./scripts/check-ascii.sh"

echo ""
echo "========================================"
if [ "$FAILED" -eq 0 ]; then
  echo " ALL CHECKS PASSED. Ready for commit!  "
  echo "========================================"
  exit 0
else
  echo " CHECKS FAILED. Please fix the errors!  "
  echo "========================================"
  exit 1
fi
