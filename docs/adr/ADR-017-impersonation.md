# ADR-017: "Masuk sebagai" (impersonation) for support

- **Status**: Accepted
- **Date**: 2026-11-26
- **Deciders**: Project owner

---

## Context and Problem Statement
Support questions from students and instructors ("my course does not open", "I cannot see my quiz") need staff to see the
page exactly as that user sees it. Asking for the user's password is unsafe, and rebuilding the state by hand is slow.

## Decision
- **Who may impersonate**: superadmin always; admin only when a superadmin ticks "Boleh masuk sebagai user" on that admin
  (`users.can_impersonate`, default false). No new Spatie permission.
- **Who may be impersonated**: users with role `student` or `instructor` and without `admin`/`superadmin`. Never yourself,
  never nested (starting a second session while one is active).
- **Time limit**: one global number of minutes, `site_settings.impersonation_minutes` (default 30, 5 to 240), editable by
  superadmin only. When it runs out the next request returns the staff member to their own account.
- **State lives in the session** (`App\Services\Impersonation`): `impersonator_id`, `impersonation_log_id`,
  `impersonation_expires_at` (unix, UTC) and `impersonator_active_role`. Start and stop call `Auth::login()` and regenerate
  the session id. No third-party package (lab404/laravel-impersonate): the logic is small and we need our own audit log,
  role rules and block list.
- **Sensitive actions are blocked by route name** in `App\Http\Middleware\ImpersonationGuard::BLOCKED_ROUTES`: profile,
  password, email verification, two-factor, cart, coupon, checkout, diamond purchase, point conversion, instructor
  application and starting another impersonation. A blocked request returns to the previous page with a message (403 JSON
  for AJAX). Blocking by route name keeps the list in one place and is easy to test.
- **Audit log**: every session is a row in `impersonation_logs` (actor, target, start, expiry, end, reason
  `manual`/`expired`/`logout`, IP, user agent). Superadmin reads it at `/superadmin/impersonation-logs`. Logout during a
  session is a full logout; the listener only closes the log row.
- **UI**: a sticky warning banner on every layout with the target, the actor, a countdown and "Kembali ke akun saya".
  "Masuk sebagai" buttons only on the student list and the approved instructor list.

## Consequences
- A new sensitive route must be added to `BLOCKED_ROUTES` (with a test) or it is allowed during impersonation.
- Actions done while impersonating are stored as the target user (for example quiz answers); the audit log tells who was
  behind them in that time window.
- A session that is never used again after expiry has no end time in the log; the log page shows it as
  "Kedaluwarsa (tidak tercatat berhenti)".
- The countdown script is `public/js/impersonation.js` (loaded by the banner), because no layout loads Vite yet.
