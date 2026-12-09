# Coding Standards (Review Reference)

Judgement-call standards enforced during code review (`/mp-code-review`).
Mechanical rules (Pint formatting, Blade compilation, JS syntax, plain ASCII punctuation, PHPUnit) are enforced by `./scripts/verify.sh` and `.github/workflows/ci.yml` and are intentionally omitted here.

See also: [.claude/CLAUDE.md](.claude/CLAUDE.md), [.cursor/rules/](.cursor/rules/), and [docs/adr/ADR-014-layout-patterns.md](docs/adr/ADR-014-layout-patterns.md).

## Views & Frontend

- **Keep Blade views presentational.** Prepare Eloquent queries, relationship plucks, and metadata reshaping in controllers or view-model services, not inside `@php` blocks of Blade partials.
- **Single source of truth for PHP-to-JS constants.** Do not duplicate domain thresholds or enum lists in `public/js/*.js` or Blade copy. Pass them from PHP via a `<script type="application/json">` payload (prepared as a PHP variable before `@json($payload)`) or `data-*` attributes.
- **No Alpine.js.** Dashboard and student interactive JS lives in `public/js/*.js` loaded via `asset('js/...')` and covered by `node --test tests/Js/*.test.mjs`.

## Services & Domain Boundaries

- **Enforce domain invariants at the service boundary.** Rules such as unlimited attempts for `placement` assessments or ownership/state guards belong in the service (`AttemptService`, etc.) as well as the controller, so non-HTTP callers (commands, jobs, tests) cannot bypass them.
- **Encapsulate serialized JSON shapes in one service.** When a JSON column supports multiple shapes (e.g. raw vs percent conversion tables in `assessments.conversion`), keep both encoding and decoding in a single service (`ScoreEstimator`), never assembled ad hoc in controllers or Blade.
- **Reuse domain helpers consistently.** When a model exposes a predicate (e.g. `$assessment->isPlacement()`) or a controller needs a shared traversal (e.g. `writingSections()`), call the helper instead of repeating raw field comparisons or nested loops.

## Data, Time & Security

- **Truth-in-Data.** Represent missing or uncomputed metrics as `null` in PHP/JSON and `"belum ada data"` in UI, never `0`.
- **UTC storage, local display.** Store timestamps in UTC (`config/app.php`) and format for users via `HasLocalDates` (`users.timezone`).
- **Role and ownership checks on every route.** Instructors may only manage their own courses/assessments; students may only access their own attempts.
- **SQLite test compatibility.** Avoid new MySQL-only ENUMs, JSON path queries, or raw MySQL functions; use `string` columns with model constants and server validation.
