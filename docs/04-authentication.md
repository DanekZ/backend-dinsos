# 04 — Authentication

> Referensi. Sumber: spec §6, `backend/routes/api.php`, `backend/app/Http/Controllers/Auth/*`, `backend/app/Services/Sso/*`, `backend/docs/sso-integration.md`, progress SDD Plan 4.

## Ringkasan

Tiga jalur masuk, semua bermuara ke **token Sanctum** dengan **ability** yang menentukan tier:

| Jalur | Untuk | Ability token |
|-------|-------|---------------|
| **SSO OIDC** (Auth Code + PKCE) | staff & warga | `staff` atau `penerima` (dari peran, **bukan** dari klaim) |
| **NIK + PIN** (fallback) | warga tanpa/sebelum SSO | `penerima` |
| **Break-glass** (Sanctum login) | admin darurat | `staff` |

> **Status SSO nyata:** provider deployed `api-sso.timeh.my.id` bersifat **identity-only** (`openid profile email`; ES256, kid `sso-main-key`). DinSos memegang **authz lokal**. Auto-link NIK warga (`citizen_identity` scope) = pekerjaan koordinasi masa depan (lihat [`phases/05-sso-coordination.md`](phases/05-sso-coordination.md)).

## Kontrak SSO (spec §6)

- **Flow:** `authorization_code` + **PKCE S256** (wajib) + `refresh_token`. Tanpa grant password/client_credentials.
- **Token:** JWT **ES256** (P-256). Access/ID TTL 15 menit; refresh 30 hari (family 90 hari) dengan rotasi + reuse-detection.
- **Discovery:** `/.well-known/openid-configuration`. **JWKS:** `/.well-known/jwks.json` (cache ~5 menit via ETag).
- **Client:** `publik` (semua user) vs `kepegawaian` (staff — perlu role staffing + `OidcClientEntitlement`, fail-closed).

## Alur web (BFF)

SPA tidak pernah memegang token SSO.

```
SPA → GET /api/auth/sso/redirect (PKCE verifier+nonce disimpan server, key by state)
    → SSO authorize → user login di SSO
    → SSO redirect ke GET /api/auth/sso/callback?state&code
        → backend: state single-use (Cache::pull), tukar code, validasi id_token (nonce-bound, ES256, iss/aud/exp)
        → provisioning user (upsert by sso_sub), mint token Sanctum (ability per peran)
        → browser: 302 ke config(sso.spa_callback_url)?token=...   ← Plan 5 Task 1
        → XHR/test (expectsJson): 200 {token, user}                ← kontrak Task 4 dipertahankan
SPA callback page: baca token → setTokenFromCallback → history.replaceState (HAPUS token dari URL, jangan di-log)
```

> **Catatan keamanan (Plan 5 Task 1):** token plaintext di query string adalah trade-off handoff first-party internal. Mitigasi: SPA **wajib** segera strip dari URL via `history.replaceState`. Backend tidak boleh me-log URL redirect.

## Alur NIK + PIN (fallback warga)

- `POST /auth/pin/login` (throttle `pin-login`) → cek `PinCredential` (PIN ter-hash, lockout) → token `penerima`.
- `POST /auth/pin/set` (auth + ability `penerima` + role `penerima`) → set PIN.
- Anti-enumerasi NIK: respons **byte-identical generic 422** untuk semua kegagalan (akun terkunci tidak dibedakan); throttle 5/menit per-NIK; reset `failed_attempts` setelah lock kedaluwarsa.

## Binding penerima ↔ record

Record bansos di-key by `nik_hash`; SSO tidak memberi NIK warga secara default. Solusi (spec §6.2): **dua jalur**:
1. **Auto-link** bila token membawa klaim NIK terverifikasi (butuh scope `citizen_identity` ditambahkan di SSO — belum).
2. **Fallback one-time binding** (sudah ada): `POST /auth/recipient/bind` — verifikasi **NIK + nama + tgl_lahir** sekali → simpan `recipient_links(user_id, sso_sub, nik_hash, linked_via=manual)`. Login berikutnya tak perlu verifikasi ulang.

Anti-abuse binding: generic 422 "Data tidak cocok" (no field-level leak), own-account only, throttle 20/menit, `UNIQUE(recipient_links.nik_hash)` (satu binding per individu).

## Cek status (penerima)

`GET /penerima/cek-status` (auth + ability `penerima` + role `penerima`): nik_hash diturunkan dari caller (no IDOR; A tidak bisa lihat B). Belum tertaut → `409`.

## Logout

- `POST /auth/sso/logout` (auth): revoke token Sanctum saat ini + kembalikan URL `end_session` SSO.
- `POST /auth/sso/backchannel` (publik, throttled): SSO memanggil langsung; validasi `logout_token` (JWKS ES256, iss/aud/events, **tanpa** nonce, guard replay exp/iat) → revoke **semua** token user yang cocok. Forged → ditolak.

## Resource Server (validasi token API)

API memvalidasi access token ES256 via JWKS: cek `iss`, `exp`, `nbf`, `jti` (revocation), `aud`. Regression test menolak `alg:none` & HS256-confusion. Rekomendasi: daftarkan audience khusus `dinsos-bansos-api` di SSO (lihat [`phases/05-sso-coordination.md`](phases/05-sso-coordination.md)).

## File kunci

| Hal | File |
|-----|------|
| Route auth | `backend/routes/api.php:24-47` |
| SSO controller | `backend/app/Http/Controllers/Auth/SsoController.php` |
| PIN controller | `backend/app/Http/Controllers/Auth/PinController.php` |
| Binding | `backend/app/Http/Controllers/Auth/RecipientLinkController.php` |
| Cek status | `backend/app/Http/Controllers/CekStatusController.php` |
| Validasi id_token | `backend/app/Services/Sso/IdTokenValidator.php` |
| JWKS client | `backend/app/Services/Sso/JwksClient.php` |
| Provisioning | `backend/app/Services/Sso/UserProvisioner.php` |
| Config | `backend/config/sso.php`, `backend/.env.example` |
| Catatan integrasi | `backend/docs/sso-integration.md` |
