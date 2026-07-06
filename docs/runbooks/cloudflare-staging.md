# Cloudflare Staging Runbook

Status: draft operasional. Jangan isi token, secret, URL private, atau bukti mentah di repo.

## Scope

- Web Vue deploy ke Cloudflare Pages via GitHub Actions + Wrangler Direct Upload.
- Laravel API tetap container origin sendiri, lalu diproxy Cloudflare.
- API staging dapat di-deploy ke VPS lewat workflow `Deploy API Staging`.
- Cloudflare R2 dipakai untuk import/laporan setelah credentials staging final.
- 10K RPS hanya boleh diklaim untuk endpoint publik agregat yang cache-safe setelah Phase09 evidence hijau.

## GitHub setup

Secrets:

| Secret | Isi |
|---|---|
| `CLOUDFLARE_API_TOKEN` | Token Cloudflare untuk deploy Pages |
| `STAGING_SSH_PRIVATE_KEY` | Private key deploy khusus VPS |
| `STAGING_SSH_KNOWN_HOSTS` | Output host key VPS yang dipin |
| `AWS_ACCESS_KEY_ID` | R2 access key untuk release gate, bila gate prod diaktifkan |
| `AWS_SECRET_ACCESS_KEY` | R2 secret key untuk release gate, bila gate prod diaktifkan |

Variables:

| Variable | Isi |
|---|---|
| `DINSOS_DEPLOY_CLOUDFLARE_STAGING` | `true` hanya setelah project Pages siap |
| `DINSOS_STAGING_BASE_URL` | Host Laravel staging, tanpa `/api` |
| `DINSOS_STAGING_API_BASE_URL` | Host API Vue staging, dengan `/api` |
| `CLOUDFLARE_ACCOUNT_ID` | Account ID Cloudflare |
| `CLOUDFLARE_PAGES_PROJECT` | Nama project Cloudflare Pages |
| `CLOUDFLARE_PAGES_BRANCH` | Branch deployment Pages, default `staging` |
| `DINSOS_DEPLOY_API_STAGING` | `true` bila push `main` boleh deploy API staging otomatis |
| `DINSOS_STAGING_REPO_PATH` | Path repo di VPS, mis. `/home/deploy/dinsos-bontang` |
| `DINSOS_STAGING_STORAGE_DISK` | Disk smoke staging, default `local` |
| `DINSOS_IMPORT_DISK` | `s3` setelah R2 staging siap |
| `AWS_DEFAULT_REGION` | `auto` untuk R2 |
| `AWS_BUCKET` | Nama bucket R2 staging/prod |
| `AWS_ENDPOINT` | Endpoint R2 account, tanpa secret |
| `STAGING_SSH_HOST` | Host/IP VPS staging |
| `STAGING_SSH_PORT` | Port SSH, default `22` |
| `STAGING_SSH_USER` | User deploy tanpa password di CI |

## Status staging saat ini

- Pages project: `dinsos-bontang-staging`.
- Branch deploy: `staging`.
- Web URL: `https://staging.dinsos-bontang-staging.pages.dev`.
- Status: static Vue SPA dan Laravel API staging HTTPS sudah hidup; full-stack staging awal tersedia.
- Deploy terakhir: 2026-07-06 15:44 WITA, preview `https://ad78f5ab.dinsos-bontang-staging.pages.dev`, alias `https://staging.dinsos-bontang-staging.pages.dev`.
- API URL: `https://api-staging-dinsos.timeh.my.id`.
- Caveat: R2/evidence release gate belum final, jadi staging belum production-ready.
- Security headers staging didefinisikan di `web/public/_headers`.

Sebelum menyalakan CI deploy otomatis, rotate token Cloudflare yang pernah terlihat di chat/log, isi secret baru di GitHub, lalu pastikan `DINSOS_STAGING_API_BASE_URL` mengarah ke Laravel API HTTPS final.

## Langkah deploy

1. Buat Cloudflare Pages project kosong untuk Direct Upload.
   Direct Upload project tidak bisa langsung diubah ke Git integration; buat project baru bila strategi deploy berubah.
2. Buat API token Cloudflare dengan akses edit Pages untuk account staging.
3. Isi GitHub secret/variables di environment staging.
4. Buat SSH key deploy khusus, pasang public key di VPS, simpan private key di GitHub secret.
5. Siapkan `backend/.env` di VPS; jangan ikut rsync dari repo.
6. Jalankan workflow `Deploy API Staging`; workflow sync file, `docker compose`, migrate, cache, restart, dan runtime smoke.
7. Set `DINSOS_STAGING_API_BASE_URL` ke host API public HTTPS + `/api`; workflow web menolak nilai non-HTTPS atau tanpa `/api`.
8. Push ke `main`; workflow menjalankan test web, build, lalu `wrangler pages deploy`.
9. Buka URL Pages staging dan refresh route selain `/`; `_redirects` harus mengarah ke `index.html`.
10. Jalankan smoke API:

```bash
cd backend
php artisan dinsos:public-api:smoke --base-url="$DINSOS_STAGING_BASE_URL"
```

11. Jalankan runtime smoke dari dalam API container:

```bash
php artisan dinsos:deployment:smoke --base-url="$DINSOS_STAGING_BASE_URL" --storage-disk=s3
```

12. Setelah R2 siap, set `DINSOS_IMPORT_DISK=s3` di `backend/.env` VPS dan set GitHub var `DINSOS_STAGING_STORAGE_DISK=s3`.
13. Simpan evidence ref privat lalu isi gate Phase03/09.

## Tidak boleh

- Jangan deploy Laravel ke Pages; Pages hanya static web.
- Jangan pakai password SSH di GitHub Actions; pakai deploy key.
- Jangan cache `/api/public/penerima`, auth, staff, warga, import, atau endpoint PII.
- Jangan commit `.env`, API token, account secret, cookie, log smoke mentah, atau URL dengan token query.
