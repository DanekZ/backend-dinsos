# Phase 03 - Deployment + Infrastructure

> **Memblok rilis: Ya.** Status: staging API/web hidup; API deploy self-hosted runner hijau; evidence gate final belum hijau karena capacity/prod controls belum final.

## Target

| Komponen | Target | Status |
|---|---|---|
| Backend | Docker, region Indonesia/PDN, queue worker, scheduler | Docker/compose awal + staging workflow tersedia; runtime smoke command tersedia; template evidence tersedia |
| Web | Vue static build ke Cloudflare Pages | Pages project hidup; CI deploy opt-in; API base staging belum |
| Mobile | Flutter internal track | Belum, Phase 02 |
| Storage | Cloudflare R2 untuk import/laporan | Bucket/credentials staging terpasang; deploy smoke `s3` hijau; evidence final belum |
| CI/CD | GitHub Actions test/build/deploy staging | CI main hijau; Pages deploy hijau; API deploy self-hosted runner hijau |
| Environments | dev/staging/prod | Dev + staging awal tersedia; prod belum |
| Monitoring | uptime/error tracking/audit dashboard | Belum, Phase 04 |

## Sudah dikerjakan

- `.github/workflows/ci.yml` dibuat.
- Web staging deploy ke Cloudflare Pages tersedia via Wrangler Direct Upload, opt-in `DINSOS_DEPLOY_CLOUDFLARE_STAGING=true`.
- API staging deploy ke VPS tersedia via workflow `Deploy API Staging`, opt-in `DINSOS_DEPLOY_API_STAGING=true` atau manual dispatch.
- API staging workflow memakai self-hosted runner `dinsos-staging` di VPS, build/push image backend ke GHCR, lalu compose pull image immutable SHA tag sebelum restart container.
- Cloudflare Pages project `dinsos-bontang-staging` sudah hidup di `https://staging.dinsos-bontang-staging.pages.dev`; bundle sudah memakai API staging HTTPS.
- API staging HTTPS sudah hidup di `https://api-staging-dinsos.timeh.my.id` dengan public aggregate cache header.
- Runtime smoke staging manual hijau pada 2026-07-06 WITA; workflow self-hosted `Deploy API Staging` run `28809947477` hijau pada 2026-07-07 01:26 WITA.
- R2 staging bucket `dinsos-staging-storage` terpasang dan workflow self-hosted `Deploy API Staging` run `28809947477` hijau dengan `DINSOS_STAGING_STORAGE_DISK=s3`.
- Upload, mapping, dan error report import dikunci test end-to-end agar memakai `DINSOS_IMPORT_DISK` terkonfigurasi, bukan disk lokal.
- Workflow deploy API staging gagal bila self-hosted runner bukan `dinsos-staging` atau service `api`, `queue`, atau `scheduler` tidak berstatus running setelah `docker compose up`.
- CI staging public API smoke diaktifkan via `DINSOS_RUN_STAGING_PUBLIC_API_SMOKE=true`; push `main` menjalankannya lewat workflow deploy setelah container restart.
- Backend CI: PHP 8.4, Postgres service, Composer install, migrate fresh seed, Pest.
- Web CI: Node 24.12.0, `npm ci`, type-check, unit test, build.
- `backend/Dockerfile` dibuat untuk Laravel API.
- `compose.yml` lokal dan `compose.staging.yml` dibuat untuk API, queue, scheduler, PostgreSQL, Redis.
- Docker healthcheck memakai Laravel `/up`.
- Import upload/mapping/error-report memakai `DINSOS_IMPORT_DISK`; adapter `s3` tersedia untuk R2.
- Deployment readiness gate tersedia: `php artisan dinsos:deployment:check`.
- Runtime smoke tersedia: `php artisan dinsos:deployment:smoke --base-url=<url>`; jalankan dari runtime API, lihat [`../runbooks/deployment-smoke.md`](../runbooks/deployment-smoke.md).
- Template evidence deployment tersedia: [`../evidence-templates/phase03-deployment.md`](../evidence-templates/phase03-deployment.md).
- Cloudflare staging runbook tersedia: [`../runbooks/cloudflare-staging.md`](../runbooks/cloudflare-staging.md).
- Untuk target 10K public cached traffic, deployment gate juga mewajibkan Phase09 capacity gate hijau: Octane + FrankenPHP, Redis, PgBouncer transaction, cache/load/no-PII/no-cookie evidence.

## Pekerjaan berikutnya

1. Nyalakan Docker/Colima lalu verifikasi `docker build` dan `docker compose up`.
2. Jalankan `php artisan dinsos:deployment:smoke --base-url=<local-or-staging-url>` inside API container/runtime.
3. Jaga self-hosted runner `bth-staging` tetap online dan `backend/.env` tersedia di VPS staging.
4. Tentukan Postgres managed vs self-host.
5. Pantau deploy dari `main` untuk memastikan self-hosted runner tetap pull image GHCR, bukan build lokal.
6. Pantau staging public API smoke di CI; naikkan threshold hanya bila ada evidence latency normal yang defensible.
7. Setup secret per environment production.
8. Isi evidence refs `DINSOS_CONTAINER_BOOT_EVIDENCE`, `DINSOS_RUNTIME_SMOKE_EVIDENCE`, `DINSOS_QUEUE_WORKER_EVIDENCE`, `DINSOS_SCHEDULER_EVIDENCE`, dan `DINSOS_R2_STORAGE_EVIDENCE`.
9. Simpan bukti final dengan format [`../evidence-templates/phase03-deployment.md`](../evidence-templates/phase03-deployment.md).

## Definition of Done

- [x] Dockerfile + compose awal tersedia.
- [x] Backend jalan di container terverifikasi.
- [x] GitHub Actions test/build awal tersedia.
- [x] GitHub Actions deploy API staging tersedia dan opt-in.
- [x] Deployment readiness gate tersedia.
- [x] Deployment runtime smoke command tersedia.
- [x] Deployment readiness gate memblokir bila capacity gate 10K belum hijau.
- [x] Cloudflare Pages staging deploy workflow tersedia dan opt-in.
- [ ] GitHub Actions hijau sebagai required check di remote.
- [x] Runtime smoke hijau di staging secara manual.
- [x] Runtime smoke hijau di staging via workflow self-hosted `Deploy API Staging`.
- [x] Workflow deploy memverifikasi service API, queue worker, dan scheduler running.
- [x] Workflow deploy API staging build/push image GHCR lalu VPS pull image tanpa build lokal.
- [x] SPA staging static ter-deploy.
- [x] SPA staging memanggil API staging.
- [x] Import/report tidak hardcode disk lokal.
- [x] Storage smoke staging memakai R2, bukan disk lokal.
- [x] Upload import end-to-end tersimpan ke disk `DINSOS_IMPORT_DISK`/R2, bukan disk lokal.
- [x] Secret staging terpasang; tidak ada secret di repo.
- [ ] Secret production terpasang; tidak ada secret di repo.
- [x] API staging hidup di VPS dan diproxy Cloudflare HTTPS.
- [x] Staging hidup untuk Phase 02/04/07.
- [ ] `php artisan dinsos:deployment:check` hijau dengan evidence final deployment + capacity.

## Keputusan Dibutuhkan

- Provider hosting container API: VPS Indonesia + Docker dipilih untuk staging awal; production/PDN final masih perlu keputusan.
- Postgres: managed atau self-host.
- Registry image: GHCR dipilih untuk staging; registry production final boleh tetap GHCR atau registry pemerintah/PDN bila diwajibkan.
- Staging URL final dan lokasi evidence privat untuk container/worker/scheduler/R2.
- Lokasi evidence privat untuk smoke API dan runtime deploy.

Jangan asumsi keputusan infra di atas.
