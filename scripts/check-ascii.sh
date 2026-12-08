#!/usr/bin/env bash
# Checks added lines (and untracked new files) for non-ASCII punctuation:
# em-dash, en-dash, curly quotes, Unicode ellipsis.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

PATTERN='[\x{2014}\x{2013}\x{201C}\x{201D}\x{2018}\x{2019}\x{2026}]'
PATHSPECS=(
  'app/'
  'config/'
  'database/'
  'public/js/'
  'resources/'
  'routes/'
  'scripts/'
  'tests/'
  'docs/'
  'CHANGELOG.md'
  ':!public/js/*/*'
  ':!*.min.js'
)

FOUND=0

check_diff_added() {
  local label="$1"
  shift
  local hits
  hits="$(git diff -U0 "$@" -- "${PATHSPECS[@]}" | grep -E '^\+[^+]' | grep -nP "$PATTERN" || true)"
  if [[ -n "$hits" ]]; then
    echo "Non-ASCII punctuation found in $label:"
    echo "$hits"
    FOUND=1
  fi
}

# 1. Check uncommitted changes against HEAD.
check_diff_added "working tree diff" HEAD

# 2. Check untracked new files.
UNTRACKED=()
while IFS= read -r -d '' f; do
  case "$f" in
    *.min.js|public/js/*/*|package-lock.json|composer.lock) continue ;;
    app/*|config/*|database/*|public/js/*|resources/*|routes/*|scripts/*|tests/*|docs/*|CHANGELOG.md)
      UNTRACKED+=("$f")
      ;;
  esac
done < <(git ls-files --others --exclude-standard -z)

if [[ ${#UNTRACKED[@]} -gt 0 ]]; then
  hits="$(grep -nP "$PATTERN" -- "${UNTRACKED[@]}" || true)"
  if [[ -n "$hits" ]]; then
    echo "Non-ASCII punctuation found in untracked files:"
    echo "$hits"
    FOUND=1
  fi
fi

# 3. Also check branch diff against main/origin/main when not on main.
BASE=""
if git rev-parse --verify --quiet origin/main >/dev/null; then
  BASE="origin/main"
elif git rev-parse --verify --quiet main >/dev/null; then
  BASE="main"
fi

if [[ -n "$BASE" ]]; then
  HEAD_SHA="$(git rev-parse HEAD)"
  BASE_SHA="$(git rev-parse "$BASE")"
  if [[ "$HEAD_SHA" != "$BASE_SHA" ]]; then
    check_diff_added "$BASE...HEAD" "$BASE...HEAD"
  fi
fi

exit "$FOUND"
