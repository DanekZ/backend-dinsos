# 06 — API Reference

Swagger UI lokal: `http://127.0.0.1:8000/api-docs`.

OpenAPI YAML: [`backend/public/openapi.yaml`](../backend/public/openapi.yaml).

> Kontrak publik: `backend/public/openapi.yaml`. Route Laravel wajib sinkron lewat test kontrak; tabel di bawah hanya ringkasan baca cepat per 2026-06-28.

## Konvensi

- Prefix global: `/api`. Format: JSON. Bahasa pesan: Indonesia.
- Envelope error: `{message, errors, code}` + HTTP status sesuai.
- Auth: header `Authorization: Bearer <sanctum-token>`.
- Throttle ditandai per-group.

## Publik (tanpa auth) — `throttle:60,1`

| Method | Path | Controller | Keluaran |
|--------|------|-----------|----------|
| GET | `/api/public/dashboard` | `Public\PublicController@dashboard` | Agregat: `summary{total_penerima,total_dana,jumlah_difabel}`, `total_dana`, `distribusi_desil{1..10}`, `difabel_per_jenis`, `penerima_per_kelurahan`. **Tanpa PII.** |
| GET | `/api/public/privacy-notice` | `Public\PublicController@privacyNotice` | Notice PDP aktif untuk portal dan binding warga. |
| GET | `/api/public/desil` | `Public\PublicController@desil` | Agregat distribusi desil 1-10: `data.distribusi`. **Tanpa NIK, No.KK, alamat.** |
| GET | `/api/public/difabel` | `Public\PublicController@difabel` | Agregat difabel: `data.total`, `data.per_jenis`. **Tanpa NIK, nama, alamat.** |
| GET | `/api/public/penerima` | `Public\PublicController@penerima` | Daftar **masked** terpaginasi: `data[]{nama_mask,kelurahan,program,jenis,periode,status}`, `meta{...}`. Query: `program_id,kelurahan_id,periode,jenis,page`. |

## Auth — `/api/auth/*`

| Method | Path | Auth | Catatan |
|--------|------|------|---------|
| POST | `/auth/login` | — | Break-glass Sanctum login. |
| POST | `/auth/logout` | sanctum | Revoke token saat ini. |
| GET | `/auth/me` | sanctum | Profil user terautentikasi. |
| GET | `/auth/sso/redirect` | — (`throttle:30,1`) | Mulai Auth Code + PKCE. |
| GET | `/auth/sso/callback` | — (`throttle:30,1`) | Browser → 302 ke SPA `?token=`; XHR → `200 {token,user}`. |
| POST | `/auth/sso/logout` | sanctum | Revoke + URL end_session SSO. |
| POST | `/auth/sso/backchannel` | — (`throttle:60,1`) | SSO memanggil; validasi `logout_token`. |
| POST | `/auth/pin/login` | — (`throttle:pin-login`) | NIK+PIN → token penerima. |
| POST | `/auth/pin/set` | sanctum + `ability:penerima` + `role:penerima` | Set PIN. |
| POST | `/auth/recipient/bind` | sanctum + `ability:penerima` + `role:penerima` (`throttle:20,1`) | One-time binding NIK+nama+tgl_lahir + `privacy_notice_version` aktif. |

## Penerima — `/api/penerima/*` (sanctum + `ability:penerima` + `role:penerima`)

| Method | Path | Catatan |
|--------|------|---------|
| GET | `/penerima/cek-status` | Data diri sendiri (own-data only). Belum tertaut → 409. |
| GET/POST | `/penerima/data-right-requests` | List/ajukan akses, koreksi, atau keberatan data pribadi milik warga sendiri. |

## Staff — `/api/staff/*` (sanctum + `ability:staff` + `role:admin,operator,viewer`)

Baca = peran staff apa pun. Tulis = `role:admin,operator`. User & audit = `role:admin`.

| Method | Path | Peran | Controller |
|--------|------|-------|-----------|
| GET | `/staff/dashboard` | semua staff | `Staff\DashboardController` |
| GET | `/staff/kecamatan`, `/staff/kelurahan` | semua staff | `Staff\WilayahController` |
| GET | `/staff/households`, `/staff/households/{id}` | semua staff | `Staff\HouseholdController` |
| POST/PUT/DELETE | `/staff/households...` | admin,operator | `Staff\HouseholdController` |
| GET | `/staff/individuals`, `/{id}` | semua staff | `Staff\IndividualController` |
| POST/PUT/DELETE | `/staff/individuals...` | admin,operator | `Staff\IndividualController` |
| GET | `/staff/bansos-programs`, `/{id}` | semua staff | `Staff\BansosProgramController` |
| POST/PUT/DELETE | `/staff/bansos-programs...` | admin,operator | `Staff\BansosProgramController` |
| GET | `/staff/disbursements`, `/{id}` | semua staff | `Staff\BansosDisbursementController` |
| POST/PUT/DELETE | `/staff/disbursements...` | admin,operator | `Staff\BansosDisbursementController` |
| GET | `/staff/imports`, `/{batch}` | semua staff | `Staff\ImportController` |
| POST | `/staff/imports`, `/{batch}/stage`, `/{batch}/commit` | admin,operator | `Staff\ImportController` |
| GET/POST/PUT/DELETE | `/staff/users...` | admin | `Staff\UserController` |
| GET | `/staff/audit` | admin | `Staff\AuditController` |
| GET/PUT | `/staff/data-right-requests...` | admin,operator | `DataRightRequestController` |

## Catatan & utang teknis

- Resource khusus tier menjamin masking: `app/Http/Resources/Public/*` (publik, tanpa PII) vs `app/Http/Resources/Staff/*` (PII penuh utk staff terotorisasi).
- Swagger route coverage dikunci oleh `backend/tests/Feature/Documentation/OpenApiContractTest.php`.
- Response schema + public PII gate dikunci oleh `backend/tests/Feature/OpenApiDocsTest.php` dan `backend/tests/Feature/Public/PublicTransparencyTest.php`.
- Belum ada **versioning** (`/api/v1`).

> **KEPUTUSAN DIBUTUHKAN:** apakah perlu API versioning (`/api/v1`) sebelum Flutter rilis & klien eksternal? Pertimbangkan di [`phases/02-flutter-android-app.md`](phases/02-flutter-android-app.md).
