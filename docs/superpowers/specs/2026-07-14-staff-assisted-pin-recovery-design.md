# Staff-Assisted PIN Recovery — Design

**Date:** 2026-07-14
**Status:** Approved (design), pending implementation plan
**Scope (from "Missing APIs" list):** #5 (staff reset PIN), #1 (forgot PIN), + a new change-PIN endpoint. #13 (self-service identity gate) is **deferred**.

## Problem

A `penerima` (warga) authenticates with NIK + PIN after onboarding (SSO → `recipient/bind` → `pin/set`). If they **forget their PIN and cannot use SSO**, there is currently **no recovery path** — they are permanently locked out. Staff also have no way to reset a specific warga's PIN.

## Goals

- A warga who forgot their PIN can regain access via **in-person, staff-assisted reset**.
- Reset is **secure for a funds/PII system**: no self-service reset using only KTP/KK-derived factors (NIK, nama, tgl_lahir, No.KK are all on the physical card and commonly photocopied).
- Every reset is **audited** (who reset, which NIK, when).
- Warga sets their **own** secret PIN — staff never learns it.

## Non-goals (out of scope)

- **#13 self-service identity gate** (NIK + tgl_lahir + nama_ibu_kandung + No.KK → set PIN). Deferred: unnecessary with staff-assisted recovery, and `nama_ibu_kandung` does not exist in the data model (would need a new column + DTKS source). May become a separate spec to strengthen the SSO→bind gate.
- OTP / SMS / WhatsApp recovery (no phone number in the data model; needs a gateway).
- Notifications about resets (separate cluster E).

## Key decisions

1. **Recovery model:** staff-assisted (warga comes in person, staff verifies KTP asli, then resets).
2. **Reset mechanic:** system generates a **one-time temporary PIN**; warga **must change it on first login**.
3. **Reset authorization:** `admin` + `operator` (any operator, not kelurahan-scoped), fully audited.
4. **Warga is identified by NIK** (staff has the person + KTP in front of them).

## Approach (chosen)

**Temp-PIN + `must_change` guard**, reusing the existing `PinCredential`.

Reset writes a hashed temp PIN into `PinCredential` with `must_change=true` + `temp_expires_at`. The warga logs in normally via `pin/login`; a middleware `pin.must-change` **blocks every penerima endpoint except change-PIN and logout** until the PIN is changed. Reuses existing lockout + weak-PIN logic.

*Alternatives considered:* (a) a separate one-time reset **token** instead of a temp PIN — rejected: diverges from the existing NIK+PIN UX and adds a new flow. (b) reset = clear credential only, warga re-onboards — rejected: contradicts the assisted+temp-PIN decision and forces an SSO/identity gate.

## Components

### 1. Staff reset PIN — `POST /api/staff/penerima/reset-pin`
- Middleware: `auth:sanctum`, `ability:staff`, `role:admin,operator`.
- Body: `{ "nik": "<16 digit>" }`.
- Flow: hash NIK → find `recipient_link` by `nik_hash`.
  - Link found → generate CSPRNG 6-digit temp PIN; upsert `PinCredential` (keyed by `nik_hash`) with the temp PIN **hashed**, `must_change=true`, `temp_expires_at = now()+72h`, `failed_attempts=0`, `locked_until=null`.
  - No link (NIK not an onboarded penerima) → generic 422 (no enumeration of who is/ isn't registered).
- **Response returns the temp PIN once** (plaintext) for staff to relay verbally to the warga. It is never stored plaintext and never shown again.
- Audit: `action=pin.reset`, actor = resetting staff id, `entity_id`/snapshot = `nik_hash` (never raw NIK).
- Rate-limited per staff actor + per NIK.

### 2. Change PIN — `POST /api/auth/pin/change`
- Middleware: `auth:sanctum`, `ability:penerima`, `role:penerima`.
- Body: `{ "old_pin", "new_pin" }`.
- Verify `old_pin` against the stored hash; on success set `new_pin` (hashed), `must_change=false`, `temp_expires_at=null`. Weak-PIN blocklist applies to `new_pin` (reuse existing). Serves both the forced post-reset change and voluntary changes.
- Wrong `old_pin` → generic 422 (same lockout accounting as `pin/login`).

### 3. `pin/login` temp handling
- Login with a temp PIN **succeeds** but the response includes `must_change: true`.
- If `temp_expires_at` is in the past → reject with `"PIN sementara sudah kedaluwarsa. Minta reset ke petugas."`.
- Middleware `pin.must-change`: while `must_change=true`, any penerima route except `pin/change` and `logout` returns 403 with a clear message telling the warga to change their PIN first.

### 4. Forgot PIN (#1)
- No self-service endpoint. Documented recovery path: **warga contacts DinSos/kelurahan → staff verifies KTP → staff reset-pin**. This is the answer to #1, delivered by component 1.

## Data model — `pin_credentials` migration (additive)
- `+ must_change` boolean, default `false`.
- `+ temp_expires_at` timestamp, nullable.

`PinCredential` model: add both to `$fillable`/`$casts` (`must_change` → boolean, `temp_expires_at` → datetime). PIN already stored via a hashed cast.

## Security & anti-abuse
- Temp PIN: CSPRNG, hashed at rest, shown once, 72h expiry.
- Reset audited (actor, nik_hash, timestamp); generic errors → no NIK enumeration.
- Weak-PIN blocklist enforced on `new_pin`.
- `must_change` restricts the token to change-PIN/logout only.
- Reset + change + login rate-limited (reuse `throttle:pin-login` pattern; add one for reset).

## Repo quality gates (must satisfy — enforced by tests)
- **OpenAPI contract:** add `POST /api/staff/penerima/reset-pin` and `POST /api/auth/pin/change` to `backend/public/openapi.yaml` (path + method + security + responses). CI `OpenApiDocsTest`/`OpenApiContractTest` fail otherwise.
- **≤20 LOC/function** (`BackendSizeLimitTest`) — extract helpers.
- **Feature tests:** reset (found/not-found, temp returned once, audit, authz admin+operator, viewer/penerima forbidden), temp-PIN login flags `must_change`, `must_change` blocks cek-status until changed, change-PIN success + wrong-old + weak-new, temp expiry rejected, rate-limit.

## Rollout
Additive migration + new endpoints; no change to existing onboarding (SSO→bind→pin/set) or `pin/login` happy path. Backward compatible.

## Open questions
None — resolved during brainstorming (temp-PIN mechanic, 72h expiry, admin+operator, #13 deferred).
