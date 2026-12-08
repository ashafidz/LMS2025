# CLAUDE.md

Binding rules and instructions for coding agents and engineers.

## Single Source of Truth (Context Pointers)

- Project overview, environment, verification commands, and agent skills config (issue tracker = Obsidian vault): `@../AGENTS.md`
- Workflow orchestration (plan mode, `tasks/lessons.md`, verification before done, root-cause fixes): `@../.cursor/rules/workflow.mdc`
- Database & schema governance (migrations only, zero drift, SQLite portability, idempotent seeders, honest metrics): `@../.cursor/rules/database-governance.mdc`
- Code hygiene, plain ASCII punctuation, `HasLocalDates` timezone safety, authorization/validation, and upstream error hygiene: `@../.cursor/rules/code-hygiene.mdc`

## Additional Notes

- Record major architectural decisions in `docs/adr/` and user-visible changes in `CHANGELOG.md`.
- Keep `APP_DEBUG=false` in production and check `storage/logs/laravel.log` (or `php artisan pail`) when diagnosing runtime errors.
