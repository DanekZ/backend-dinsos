# Auth Account Management — Design (Cluster B)

**Date:** 2026-07-14
**Status:** Approved (design), pending implementation plan
**Scope (from "Missing APIs" list):** #2 (refresh token / token lifetime), #4 (staff change-password). Penerima `pin/change` shipped separately (Cluster A).

## Problem

1. **Tokens never expire.** `config('sanctum.expiration')` is `null`, so a Sanctum PAT — staff or penerima — is valid forever until explicitly revoked. A leaked token grants indefinite access.
2. **No staff self-service change-password.** Today a staff password can only be changed by an `admin` via the users CRUD. A staff member cannot rotate their own password, and there is no "changing your password logs out other devices" behaviour.

## Goals

- Every issued token has a bounded lifetime; active users are not kicked mid-work.
- Any authenticated staff member can change their own password, verifying the current one.
- Changing a password revokes the user's other sessions (keeps the current one).
- No privilege drift: refreshing a token preserves its exact abilities (`staff` stays `staff`, `penerima` stays `penerima`).
- Repo quality gates hold (≤20 LOC/function, OpenAPI contract, no secret/PII in audit).

## Non-goals (out of scope)

- OAuth-style separate refresh tokens (Sanctum PATs are not designed for it).
- Per-role or per-token-type differing TTLs (one global TTL; revisit only if needed).
- Penerima change-password (penerima are PIN-only, `password = null`; covered by `pin/change`).
- Scheduled reaping of expired token rows — noted as an optional follow-up, not built here.

## Key decisions

1. **Token strategy:** global TTL + a refresh endpoint that rotates (mint new, delete current) while the presented token is still valid → sliding window.
2. **TTL:** 8 hours (a workday), env-configurable. Shared by staff and penerima.
3. **Change-password session policy:** revoke all *other* tokens, keep the current session.
4. **Password policy:** `min:8` + letters + numbers, `confirmed`, and `different` from the current password.

## Components

### 1. Token TTL — `config/sanctum.php`
- `expiration` → `(int) env('SANCTUM_EXPIRATION_MINUTES', 480)`.
- Enforced by Sanctum's guard off the token's `created_at` (no migration; `personal_access_tokens.expires_at` already exists and is unused by the global-expiration path).
- Applies to every new token: staff login, penerima `pin/login`, break-glass, and refreshed tokens.

### 2. Refresh — `POST /api/auth/refresh`
- Middleware: `auth:sanctum`, `throttle` (reuse a modest per-user/IP limit).
- Flow: read the current token's `abilities` and `name` → `createToken(name, abilities)` → delete the current token → return `{ token, user }` with the new plaintext token.
- **Sliding window:** each refresh writes a fresh `created_at`, granting another full TTL. Because `auth:sanctum` rejects an already-expired token, refresh only succeeds while the current token is valid — an expired token cannot be resurrected; the user must fully re-login (email+password for staff, NIK+PIN for penerima).
- `aktif` is already checked on every request by `Sanctum::authenticateAccessTokensUsing`, so a deactivated user cannot refresh.
- Abilities are copied verbatim → no privilege escalation on rotation.
- **Not** gated by `pin.must-change`: refresh does not bypass the recovery gate (penerima routes stay blocked); it only extends the session, so gating it adds nothing.

### 3. Staff change-password — `POST /api/auth/password`
- Middleware: `auth:sanctum`, `ability:staff`, `throttle`. (All staff roles — admin/operator/viewer — may change their own password; no role sub-restriction.)
- Body: `{ current_password, new_password, new_password_confirmation }`.
- Flow:
  - Verify `current_password` via `Hash::check` against `$user->password`; mismatch → generic `422`.
  - Validate `new_password`: `Password::min(8)->letters()->numbers()`, `confirmed`, `different:current_password`.
  - Assign `$user->password = new_password` (the model's `hashed` cast hashes once) and save.
  - Revoke all other tokens: `$user->tokens()->where('id', '!=', $current->id)->delete()`; the current session survives.
- Audit: `action = auth.password.change`, actor = the user, snapshot carries **no** password (never the hash or plaintext) — only that the event occurred.

## Data model

None. No migration. `personal_access_tokens` already has the columns Sanctum needs; enabling `expiration` is a config change.

## Security & anti-abuse

- Bounded token lifetime caps the blast radius of a leaked token to ≤ 8h of inactivity.
- Refresh preserves abilities and honours the `aktif` guard → no escalation, no reactivation of disabled accounts.
- Change-password requires the current password (generic error on mismatch), enforces a strength floor, forbids reusing the current password, and logs out other devices.
- Both endpoints are rate-limited. Neither logs a password.

## Repo quality gates (must satisfy — enforced by tests)

- **OpenAPI contract:** add `POST /api/auth/refresh` and `POST /api/auth/password` (path + method + security + responses) to `backend/public/openapi.yaml`. `OpenApiDocsTest` / `OpenApiContractTest` fail otherwise.
- **≤20 LOC/function** (`BackendSizeLimitTest`) — extract helpers; keep both methods in `AuthController` (cohesive; no new controller).
- **Feature tests:**
  - Refresh: valid token → new token issued and old one 401s; expired token → 401 (no refresh); abilities preserved (staff & penerima); inactive user rejected.
  - Change-password: success; wrong current → 422; weak new → 422; new == current → 422; other sessions revoked; current session still works; audit row written without a password; penerima → 403, unauthenticated → 401.
  - TTL: a token older than the configured expiration → 401 on a protected route.

## Rollout

Config + two additive endpoints; no change to existing login, `pin/login`, or onboarding. Setting a non-null `SANCTUM_EXPIRATION_MINUTES` means existing long-lived tokens become subject to the `created_at + TTL` rule — pre-existing staging/dev tokens older than 8h will require a fresh login. Acceptable (staging seeds fresh logins; no prod users yet).

## Open questions

None — token strategy (refresh rotation), TTL (8h), session policy (revoke others), and password policy resolved during brainstorming.
