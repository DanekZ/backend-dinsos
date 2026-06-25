# Dinas-Sosial-BLT

Aplikasi transparansi penyaluran Bantuan Sosial (Bansos), data Desil, dan data Difabel untuk **Dinas Sosial Kota Bontang**.

Transparansi publik atas penyaluran bantuan sosial, dengan perlindungan data pribadi sesuai **UU No. 27/2022 (PDP)**: NIK/No. KK/alamat dienkripsi at-rest, tier publik tidak pernah mengekspos PII, setiap perubahan data tercatat di audit log.

## Arsitektur

Monorepo:

| Folder | Isi | Status |
|--------|-----|--------|
| `backend/` | API Laravel 13 (PHP 8.4) + PostgreSQL | Plan 1 + Plan 2 ✅ |
| `web/` | Vue 3 SPA (staff admin + portal publik) | Plan 3 (belum) |
| `mobile/` | Flutter (Android, warga) | Plan 5 (belum) |
| `docs/superpowers/` | Spec & rencana implementasi | — |

Backend = sumber kebenaran tunggal; melayani web + mobile lewat REST JSON. Integrasi SSO (`Project_SSO`, OIDC) menyusul di Plan 4.

## Stack

- **Backend:** Laravel 13, PHP 8.4+, PostgreSQL, Laravel Sanctum, Pest
- **Web (rencana):** Vue 3.5 + Vite + Pinia + Vue Router
- **Mobile (rencana):** Flutter 3.44
- **Infra (rencana):** Cloudflare (CDN/WAF/R2), Firebase FCM

## Yang sudah jalan (backend)

- 3-tier privasi: publik (agregat + masked) · penerima · staff
- Enkripsi PII at-rest + `nik_hash`/`no_kk_hash` deterministik (UNIQUE) untuk lookup & dedup
- Auth Sanctum break-glass + middleware role (admin/operator/viewer); token user non-aktif ditolak
- CRUD staff: households, individuals (+disabilities), program bansos, penyaluran, manajemen user
- Pipeline impor Excel/CSV: upload → stage (validasi per-baris) → preview → commit (dedup, error report, queued)
- Endpoint publik (dashboard agregat + daftar penerima masked) + dashboard staff + audit viewer
- Audit log tanpa PII plaintext di setiap penulisan

## Menjalankan lokal (smoke test)

Butuh PHP 8.4+, Composer, PostgreSQL 16+.

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
# set DB_* di .env (pgsql), buat database `dinsos`, isi DINSOS_PII_PEPPER
createdb dinsos
php artisan migrate
php artisan serve   # http://127.0.0.1:8000
```

Tes:

```bash
cd backend
# butuh database `dinsos_test`
vendor/bin/pest
```

> Catatan: belum dideploy ke VPS. Tahap saat ini = smoke test lokal.
