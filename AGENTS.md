# AGENTS.md

Instructions for AI coding agents (Antigravity, Cursor, Claude Code, Copilot, etc.) and human developers working in this repository.

The binding project rules live in **[.claude/CLAUDE.md](.claude/CLAUDE.md)** and **[.cursor/rules/](.cursor/rules/)**.
Read both before starting any non-trivial task.

---

## The Five Golden Rules

1. **Verify Before Saying It Works ("Run the thing")**:
   Never mark a task complete or state that something is fixed without command output proving it.
   Run `./scripts/verify.sh` (Pint, PHPUnit, Vite build). If a test failed or was skipped, explicitly state so.

2. **Schema Changes Go Through Migrations Only**:
   Never execute manual DDL against the database (no ALTER/CREATE from phpMyAdmin, tinker, or `DB::statement`
   outside a migration). Every table, column, index, and constraint change is a new file in `database/migrations/`.
   Never edit a migration that has already run on a shared environment; add a new one instead.

3. **Database Seeding Must Be 100% Idempotent**:
   Running `php artisan db:seed` twice must not create duplicates or fail on unique/foreign key constraints.
   Use `updateOrCreate` / `firstOrCreate` / `upsert` keyed on natural keys (slug, email, role name).
   Keep reference data (roles, categories, site settings) separate from demo fixtures (factories).

4. **Self-Improvement Loop (`tasks/lessons.md`)**:
   Whenever a bug is fixed, a merge conflict occurs, or a user correction is made, document the symptom,
   root cause, and prevention rule in `tasks/lessons.md`. Review this file before starting new work.

5. **Plain ASCII Punctuation in New Code and UI Strings**:
   Do not use smart curly quotes, em-dash, en-dash, or Unicode ellipsis in code, Blade views, or translations.
   Use standard plain ASCII quotes and hyphens.

---

## Project Overview

- **Product**: ruangstudi.id, a Learning Management System (courses, quizzes, assignments, gamification, payments).
- **Backend**: Laravel 12 (`laravel/framework ^12`), Fortify (auth, 2FA), Spatie Permission (roles:
  superadmin, admin, instructor, student), Hashids, Maatwebsite Excel, DomPDF, Xendit (Invoice API, plain HTTP).
- **Frontend**: Blade + Tailwind CSS 4 + Alpine.js, bundled with Vite. No public JSON API (only `routes/web.php`).
- **Branching**: GitFlow, see [docs/branching-strategy.md](docs/branching-strategy.md). `main` auto-deploys to production.

---

## Local Development Environment

- PHP: 8.4 locally via `mise.toml` (CI runs 8.3; do not use syntax newer than 8.3). In non-interactive shells, prefix commands with `mise exec -- php` (system `php` 8.5 prints deprecation output before HTTP headers and breaks `artisan serve` cookies)
- Node.js: >= 22 (CI uses 22)
- Database: MySQL 8 via `docker-compose.yaml` on `localhost:3306`
- Mail: MailHog via `docker-compose.yaml` (SMTP `1025`, web UI `http://localhost:8025`)
- Tests: SQLite in-memory (configured in `phpunit.xml`), never the dev MySQL database
- App timezone: `UTC` (`config/app.php`); per-user display timezone lives in `users.timezone`
- Environment file: `.env` (keep `.env.example` up to date when adding a new variable)
- Dev server: `composer dev` (serve + queue + vite). Before browser QA against local MySQL, check `mise exec -- php artisan migrate:status` (PHPUnit uses SQLite in-memory so local MySQL can lag behind) and use existing model factories for temporary `zz-test-*` fixtures.
- Xendit: callback URL for "Invoices paid" in the Xendit dashboard must be `https://<domain>/xendit/callback`; set `XENDIT_SECRET_KEY` and `XENDIT_CALLBACK_TOKEN`. Locally use a tunnel (ngrok) or rely on the status check on the success page. The dashboard "Test" button sends a fake `external_id`, so a 404 `Order not found` answer is expected. The callback also relays FlowPlay invoices (`external_id` prefix `sub_`) to `XENDIT_FLOWPLAY_CALLBACK_URL` (empty = off, must be the final `https://` URL because redirects are not followed); an upstream 3xx/5xx or connection error answers 502 so Xendit retries. The Xendit account and callback token are shared with FlowPlay.
- Scheduler: Production needs the Laravel scheduler cron (`* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`) for `orders:sync-pending`; the Xendit callback stays the primary path.

---

## Verification Commands

Run these before opening a pull request or finishing a task:

```bash
# All-in-one (Pint, PHPUnit, Vite build, public/js checks, plain ASCII check)
./scripts/verify.sh        # or: composer verify

# Individual steps
vendor/bin/pint --dirty    # fast style fix on changed files before full verify.sh (or: composer pint)
vendor/bin/pint --test     # code style check (run vendor/bin/pint to fix all)
php artisan test           # PHPUnit, SQLite in-memory
npm run build              # Vite build
node --test tests/Js/*.test.mjs  # first-party public/js unit tests
./scripts/check-ascii.sh   # plain ASCII punctuation check on diff & new files
```

---

## Agent skills

### Issue tracker

Obsidian vault only: `~/Works/second-brain/1_Projects/LMS2025/Tasks/<feature-slug>/` (`<PREFIX> Spec.md` + `issues/<PREFIX>-NN <Title>.md`). See `docs/agents/issue-tracker.md`.

### Triage labels

Default five canonical triage roles (`needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`). See `docs/agents/triage-labels.md`.

### Domain docs

Single-context (`GLOSSARY.md` and `docs/adr/` at repo root). See `docs/agents/domain.md`.
