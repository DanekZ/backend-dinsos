# Design Spec — Aplikasi Transparansi Bansos Dinas Sosial Bontang

- **Date:** 2026-06-25
- **Status:** Approved design (pre-implementation)
- **Owner:** tiohadybayu@gmail.com
- **Related project:** `Project_SSO` (`/Users/leavend/Project_SSO`) — citizen + staff OIDC identity provider, integration target

---

## 1. Purpose

A transparency application for Dinas Sosial (DinSos) Kota Bontang. Primary benefit: make social-assistance data open and accountable to citizens, while protecting personal data per UU No. 27/2022 (Pelindungan Data Pribadi / PDP).

Three transparency domains, all derived from DTKS / SIKS-NG data:

1. **Penyaluran Bansos** — distribution of social assistance (who/where/how much/which program).
2. **Data Desil** — socioeconomic decile ranking (Desil 1 = poorest 10% … Desil 10), the targeting basis for aid.
3. **Data Difabel** — persons with disabilities registry and the assistance they receive.

## 2. Scope & non-goals

**In scope (build together — owner chose "semua sekaligus"):**
- Laravel REST API backend (single source of truth, serves web + mobile).
- Vue 3 SPA — public transparency portal + staff admin (one app, role-gated).
- Flutter Android app — warga: browse, login, cek status, push notifications.
- All three data domains (Bansos, Desil, Difabel).
- Excel/CSV import pipeline + manual CRUD.
- SSO integration (staff + warga) against `Project_SSO`.

**Non-goals (YAGNI):**
- iOS app (Android only this cycle).
- Pengaduan/complaint module.
- Direct SIKS-NG/DTKS live API pull (built as an optional adapter interface only; manual import is the real path).
- DinSos issuing its own passwords for normal users — identity is delegated to SSO (one seeded break-glass admin excepted).

**Recommended internal build order** (despite "all at once"): backend API + data model + import → staff admin web → public portal (web) → SSO auth wiring → Flutter. Reduces risk; each layer is testable before the next.

## 3. Users & roles

| Audience | Tier | Access |
|----------|------|--------|
| Public / warga (anon) | **Public** | Aggregate dashboards + masked individual list. No PII. |
| Penerima manfaat (warga login) | **Penerima** | Own full record + disbursement history + status. |
| Staff DinSos | **Staff** | Full data, scoped by role. |

Staff roles (authorization source = SSO `roles`/`permissions` claims, mapped to a local user record):

| Role | Access |
|------|--------|
| **Admin** | Everything + user/role admin + program management + audit. |
| **Operator** | Import + CRUD data. No user management. |
| **Viewer / Pimpinan** | Read full dashboards + reports. No edit. |

## 4. Architecture & tech stack

All versions verified GA/stable as of 2026-06-25 against official sources.

| Layer | Tech | Version | Notes |
|-------|------|---------|-------|
| Backend language | PHP | 8.5.7 | Active support → 2027-12-31. Min 8.4. |
| Backend framework | Laravel | 13.x (13.17) | Requires PHP ≥ 8.3. |
| Web | Vue | 3.5.38 | 3.6 still beta — stay on 3.5.x. |
| Web build | Vite | 8.1.0 | Check Node engine requirement. |
| Web state | Pinia | 3.0.4 | |
| Web routing | Vue Router | 5.1.0 | |
| Mobile | Flutter | 3.44.3 | Bundles Dart 3.12.2. Android only. |
| Mobile language | Dart | 3.12.2 | |
| Database | PostgreSQL | 18.4 | Supported → 2030. (Not MySQL.) |
| Push | firebase_messaging (FlutterFire) | 16.4.1 | Needs firebase_core + `flutterfire configure`. |
| Storage / CDN / WAF | Cloudflare R2 + WAF | service (GA) | R2 = S3-compatible, zero egress; WAF for rate-limit/anti-scrape. |
| OTP (binding step) | WhatsApp Business Cloud API / Fonnte | service | Optional reinforcement of NIK binding. |

**Components:**
- **Laravel 13 API (PHP 8.5)** — JSON REST. Acts as both an OAuth2 **Resource Server** (validates SSO access tokens) and the **BFF** confidential OIDC client for the web SPA. Modules: `auth`, `bansos`, `desil`, `difabel`, `import`, `public`, `cek-status`, `audit`.
- **Vue 3.5 SPA** (Vite 8 + Pinia 3 + Vue Router 5) — one app, two faces (public portal, staff admin). Holds no SSO tokens (BFF cookie session).
- **Flutter 3.44 app (Android)** — warga: public browse, SSO login, cek status, FCM push.
- **PostgreSQL 18** — primary store; NIK/KK/alamat encrypted at rest, deterministic `nik_hash` for lookup/dedup.
- **Cloudflare** — CDN, WAF rate-limiting (anti-scrape), R2 object storage (Excel uploads + generated reports).
- **Firebase FCM** — push to Flutter.

## 5. Privacy & access tiers

Driven by UU PDP No. 27/2022 — NIK and disability data are *data pribadi yang bersifat spesifik* requiring extra protection.

| Tier | Auth | Sees |
|------|------|------|
| **Public** | none | Aggregate dashboards (counts, dana totals, per kelurahan, distribusi desil, jenis difabel) + masked list (`B*** S***`, kelurahan, program — **no NIK / alamat / DOB / reversible id**). |
| **Penerima** | SSO login + NIK link | Own full record + disbursement history + status. |
| **Staff** | SSO login + role | Full data per role. |

**Privacy mechanics (enforced in code):**

1. **PII at rest** — `nik`, `no_kk`, `alamat` stored **encrypted** (Laravel encrypted cast / pgcrypto). A separate **`nik_hash = HMAC-SHA256(nik, app_pepper)`** (deterministic) column powers lookup and import-dedup so plaintext never appears in `WHERE`/indexes. Pepper held in secret store, never in repo.
2. **Masking at the serializer layer** — Laravel API Resources keyed by tier policy. `PublicResource` *structurally* omits PII fields (a compile-time guarantee, not a runtime filter that could be bypassed). `nama_mask` computed (`Budi Santoso` → `B*** S***`). Public rows expose no reversible identifier.
3. **Desil** — public sees distribution (counts per desil per kelurahan); penerima sees own desil; staff sees all. Never "household X = desil Y" publicly.
4. **Difabel** — public sees counts per jenis/tingkat per kelurahan; individual detail only to self (penerima) or staff.
5. **Data lineage** — every data row FKs to its `import_id` + `periode`, so any published number is reproducible to source. The audit log (every change + every cek) is the transparency backbone.

## 6. SSO integration (authentication)

`Project_SSO` is a Laravel 13 OIDC provider (OAuth 2.1 / OpenID Connect 1.0). Verified integration contract:

- **Flow:** `authorization_code` + **PKCE S256** (mandatory) + `refresh_token`. No password / client_credentials grant.
- **Tokens:** JWT **ES256** (P-256). Access/ID TTL **15 min**; refresh 30 days (family 90 days) with **rotation + reuse detection**.
- **Discovery:** `/.well-known/openid-configuration`. **JWKS:** `/.well-known/jwks.json` (cache ~5 min via ETag; kid `prototype-key-1`).
- **Client categories:** `publik` (open to all users) vs `kepegawaian` (staff-only — requires a staffing role *and* a per-user `OidcClientEntitlement`, fail-closed).
- **Scopes available:** `openid profile email roles permissions offline_access`, plus `staff_identity` (`nik, nip, nisn, birth_date` — staff-only, `default_allowed=false`, masked).
- **User population:** SSO serves **both** citizens (public self-registration, default role `user`) and staff (`pegawai`/`admin`).

### 6.1 Staff authentication

- DinSos staff web registers as a **`kepegawaian` confidential client** (BFF). Staff users need a staffing role + an `OidcClientEntitlement` row in SSO.
- Scopes requested: `openid profile email roles permissions staff_identity offline_access`.
- DinSos consumes `roles`/`permissions` claims → maps to its Admin/Operator/Viewer authorization. A **local user row keyed by `sub`** stores app-specific context (e.g. kelurahan scope) and caches role mapping.
- Audit entries record the staff member's SSO `nik`/`nip` (from `staff_identity`) → real-identity accountability.

### 6.2 Penerima (warga) authentication

- Warga log in via DinSos's **`publik` client** with their Bontang ID (SSO). No per-visit NIK typing — eliminates the enumeration attack surface of a standalone NIK lookup.
- **Linking `sub` ↔ `nik_hash`** (records are keyed by NIK; SSO does not give warga NIK by default). Chosen approach = **both**:
  - **Auto-link** when the SSO token carries a verified citizen NIK claim (requires a `citizen_identity` scope to be added to `Project_SSO`, owner-controlled, and the warga to have a verified NIK on their SSO profile).
  - **Fallback one-time binding** otherwise: after first login, warga verifies **NIK + nama + tgl lahir** once (optionally reinforced by **OTP** to a registered phone) → store the `sub ↔ nik_hash` link. Subsequent logins need no re-verification.
- If no matching bansos record exists for the linked NIK → show "tidak terdaftar sebagai penerima."
- Binding attempts are logged + rate-limited + lockout after N failures.

### 6.3 DinSos as Resource Server & OAuth client roles

- **Web SPA → BFF pattern:** the Vue SPA never holds tokens. Laravel (confidential client) performs Auth Code + PKCE, holds access/refresh **server-side**, and issues the SPA a `__Host-` Secure HttpOnly SameSite session cookie. Mitigates XSS token theft.
- **Flutter → public client + PKCE**, tokens in `flutter_secure_storage` (Android Keystore). Redirect = **Android App Links (verified HTTPS)** — SSO's `RedirectUriWellFormedness` rejects non-HTTPS custom schemes.
- **API Resource Server:** validates access tokens (ES256 via JWKS; checks `iss`, `exp`, `nbf`, `jti` revocation, and `aud`). Recommended: register a dedicated **`dinsos-bansos-api`** audience in SSO rather than sharing `sso-resource-api` (cleaner isolation).
- **Lifecycle:** handle 15-min access expiry via refresh (BFF server-side; Flutter rotates and respects reuse-detection). Register a **`backchannel_logout_uri`** so SSO logout terminates the DinSos session. Handle confidential **client_secret rotation** (Argon2id, ~90-day expiry).

### 6.4 Client registrations to create in SSO (pre-integration)

- `kepegawaian` confidential client — staff web (BFF). Redirect: web callback. + post-logout + backchannel URIs.
- `publik` client — warga web (BFF) + Flutter (public, PKCE, App Link redirect).
- (Staff Flutter client if staff use mobile.)
- Add DinSos web origin(s) to SSO `SSO_CORS_ALLOWED_ORIGINS`.

### 6.5 Bootstrap

SSO is already live → build OIDC auth from day one. Keep **one seeded break-glass local admin** (MFA-protected) for initial setup and emergencies only.

## 7. Data model

**Reference / geography**
- `kecamatan` (3) · `kelurahan` (15, FK → kecamatan).

**Core people / household**
- `households` — `no_kk` (encrypted + hash), `kelurahan_id`, `alamat` (encrypted), `desil` (1–10), `source_import_id`.
- `individuals` — `nik` (encrypted) + `nik_hash`, `nama`, `tgl_lahir`, `jenis_kelamin`, `household_id`, `hubungan_keluarga`, `is_difabel`, `source_import_id`.
- `disabilities` — `individual_id`, `jenis` (fisik/netra/rungu/wicara/intelektual/mental/ganda), `tingkat` (ringan/sedang/berat), `keterangan`.

**Bansos**
- `bansos_programs` — `nama`, `jenis` (PKH/BPNT-Sembako/BLT/PBI-JK/ASPDB/bansos daerah), `sumber_dana` (APBN/APBD prov/APBD kota), `periode_mulai`, `aktif`.
- `bansos_disbursements` — `program_id`, `individual_id`|`household_id`, `periode`, `nominal`, `status` (disalurkan/pending/gagal/dibatalkan), `tanggal_salur`, `metode`, `source_import_id`.

**Identity / linking**
- `users` (staff) — `sso_sub` (nullable for break-glass), `nama`, `email`, `role` (cached SSO mapping), `kelurahan_scope` (nullable), `is_break_glass`, `aktif`.
- `recipient_links` — `sso_sub`, `nik_hash`, `linked_via` (auto|manual), `verified_at`, `created_at`.
- `recipient_devices` — `sso_sub`, `fcm_token`, `verified_at` (push targeting).

**Operational**
- `imports` — `file` (R2 path), `jenis` (bansos/desil/difabel), `uploader_id`, `status` (uploaded→validating→preview→committed/failed), `total_rows`, `ok_rows`, `error_rows`, `error_report` (R2), `created_at`.
- `import_rows` (staging) — `import_id`, `row_no`, `raw_json`, `errors`.
- `recipient_check_logs` — `nik_hash`, `sso_sub`, `ip`, `success`, `created_at` (rate-limit / abuse detection).
- `audit_logs` — `actor` (`sso_sub` + `nik`/`nip`), `action`, `entity`, `entity_id`, `before_json`, `after_json`, `ip`, `created_at` (append-only).

## 8. Features per surface

**Public portal (Vue web + Flutter, open):**
- Dashboard transparansi: total penerima, total dana tersalur, breakdown per kecamatan/kelurahan, per program, distribusi desil (chart), jumlah/jenis difabel.
- Filters: program, jenis bansos, kelurahan, periode.
- Masked recipient browse (paginated).
- Export laporan PDF — aggregate only.

**Penerima (after SSO login + link):**
- Own record, disbursement history, status.
- Manage FCM device; receive push on new disbursement / status change.

**Staff admin (Vue web, login):**
- Import wizard (§9).
- CRUD: kelurahan, households, individuals, disabilities, programs, disbursements.
- Full-detail dashboards + filters.
- User & role management (admin).
- Audit log viewer.
- Report generation (full).

**Flutter app (warga, Android):**
- Public dashboard (mobile).
- SSO login → cek status → riwayat.
- FCM push.

## 9. Import pipeline (Excel/CSV — primary path)

1. Upload file → R2; select `jenis` (bansos/desil/difabel).
2. **Column-mapping UI** — map file headers → schema fields; save a reusable mapping template per source (e.g. SIKS-NG export format).
3. Parse → `import_rows` staging; per-row validation (NIK 16 digits, valid date, desil 1–10, kelurahan match, required fields).
4. **Preview + diff** — new vs update (dedup by `nik_hash`); error rows flagged; downloadable error report.
5. Confirm → **commit valid rows + error report** (not all-or-nothing); upsert into core tables, link `source_import_id`, write audit.
6. Large files → Laravel **queue job** with progress.

**SIKS-NG API** built as an optional `DataSourceAdapter` interface: default `ExcelImport`; a future `SiksNgApi` implements the same contract. Does not block MVP.

## 10. Security

- **Auth:** SSO OIDC (Auth Code + PKCE) for staff and warga; BFF cookie session for web; secure-storage tokens for Flutter; DinSos API as resource server validating ES256 JWTs via JWKS.
- **Authorization:** Laravel Policies per role; SSO `kepegawaian` entitlement gating for staff; tier-keyed API Resources enforce masking by construction.
- **PII:** NIK/KK/alamat encrypted at rest; `nik_hash` HMAC pepper in secret store; TLS everywhere.
- **UU PDP compliance:** consent notice, data minimization, retention policy, hak akses (penerima sees own data), **data residency Indonesia** (cloud ID / PDN).
- **Anti-abuse:** Cloudflare WAF + rate-limiting; **Turnstile captcha** on binding & public list; lockout after N failed binds per IP/`nik_hash`; no bulk public export.
- **Secrets:** app_key, pepper, DB creds, FCM key, OTP key, SSO client_secret → env/secret store; client_secret rotation handled.
- **Audit:** append-only; PostgreSQL encrypted automated backups.

## 11. Error handling

- **API:** JSON envelope `{message, errors, code}`; messages in Bahasa Indonesia; correct HTTP status.
- **Import:** per-row validation → commit valid rows + downloadable error report; safe transactions; dedup by `nik_hash`.
- **Cek-status / binding:** generic "data tidak ditemukan atau tidak cocok" (no field-level leak); rate-limited; lockout.
- **Auth:** graceful token-refresh handling; clear re-login prompts on refresh failure / reuse-detection revocation.
- **Mobile:** offline cache for public dashboard; graceful network errors.

## 12. Testing

- **Backend (Pest):** unit (masking, `nik_hash`, validators, desil aggregation, claim mapping); feature (API, OIDC resource-server validation, import pipeline); policy / role-matrix; **security tests** (public resource never leaks PII, rate-limit, lockout, audience/issuer rejection).
- **Web (Vitest + Vue Test Utils):** component + store; **Playwright** e2e (SSO login via BFF, cek-status binding, import wizard, dashboard).
- **Flutter (`flutter_test` + `integration_test`):** SSO PKCE login, cek-status flow, dashboard render, push handling (mocked).
- **Test data:** synthetic only — never real DTKS.

## 13. Deployment

- **Backend:** Docker, region Indonesia (cloud ID / PDN), + queue worker + scheduler.
- **Web:** Vue SPA static build → Cloudflare Pages; API behind Cloudflare proxy.
- **Mobile:** Flutter → Google Play (internal track first).
- **Storage:** Cloudflare R2.
- **CI/CD:** GitHub Actions (test → build → deploy).
- **Environments:** dev / staging / prod.
- **Monitoring:** uptime, error tracking, audit dashboard.

## 14. Open coordination items (owner controls both projects)

1. **`citizen_identity` scope** — add to `Project_SSO` to expose verified warga NIK for auto-link (else only the one-time binding path is available).
2. **Flutter redirect** — confirm Android App Links (HTTPS) registered; custom schemes are rejected by SSO.
3. **API audience** — register dedicated `dinsos-bansos-api` audience in SSO (recommended) vs reuse `sso-resource-api`.
4. **Client registrations + CORS origin** — create `kepegawaian` and `publik` clients; add DinSos web origin to SSO `SSO_CORS_ALLOWED_ORIGINS`.
5. **OTP gateway** — choose WhatsApp Business Cloud API vs Fonnte for binding reinforcement (cost + registered-number coverage).

## 15. Phasing recommendation

Even with "build everything," sequence to de-risk:
1. Backend API + data model + encryption/masking + import pipeline.
2. Staff admin web (local break-glass auth) + CRUD + dashboards.
3. Public portal (web) — aggregate + masked views.
4. SSO wiring (staff `kepegawaian`, then warga `publik` + linking).
5. Flutter app (public browse → SSO login → cek status → push).
