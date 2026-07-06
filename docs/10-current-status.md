# 10 - Current Status (YOU ARE HERE)

> Referensi status definitif per **2026-07-07**. Baca ini dulu sebelum fase apa pun.

## Ringkasan

Backend + web inti sudah selesai dan teruji lokal. Public portal + area warga sudah terimplementasi di branch kerja, belum commit/merge. Belum production: Flutter, deployment, hardening, PDP operasional, SSO production coordination.

## Status per plan

| Plan | Cakupan | Status | Test |
|---|---|---|---|
| 1 - Backend Foundation | Skema, enkripsi PII, masking, audit, import | Selesai di `main` | 63/63 |
| 2 - Staff Backend API | CRUD staff, dashboard, audit, import HTTP | Selesai di `main` | 180/180 |
| 3 - Vue Staff Admin | SPA staff, CRUD, dashboard, import wizard, audit | Selesai di `main` | 117/117 web |
| 4 - SSO + NIK/PIN | OIDC, Sanctum, NIK+PIN, binding, cek-status, logout | Selesai backend | 286/286 |
| 5 - Public Portal + Warga | Portal publik + area warga | Implementasi lokal selesai, belum commit/merge | Web 160/160 |
| 6 - Flutter Android | App warga | Belum mulai | - |

## Sudah ada

- PostgreSQL schema + hash PII deterministik.
- Auth Sanctum + role/audience guard.
- Staff CRUD + audit viewer.
- Import CSV pipeline dasar.
- Public portal masked.
- Warga login PIN/SSO, callback token-strip, binding, set PIN, cek status.
- TDD guide per backend, frontend, notification, Flutter, infra, domain restructure.
- Backend size gate menjaga file PHP `app/routes/tests` <=500 LOC dan function `app/routes` <=20 LOC.
- CI awal: backend Pest + web type-check/test/build + Docker build.
- Infra lokal awal: `backend/Dockerfile`, `.dockerignore`, `compose.yml`.
- Import/report storage sudah config-driven via `DINSOS_IMPORT_DISK`; adapter S3/R2 sudah tersedia, bucket R2 staging `dinsos-staging-storage` terpasang, dan deploy smoke `s3` hijau. Evidence final R2 tetap harus disimpan di arsip privat.
- Import upload -> stage -> commit dikunci test end-to-end agar upload, mapping, dan error report memakai `DINSOS_IMPORT_DISK`/R2, bukan disk lokal.
- Hardening backend awal: app-level rate-limit, structured JSON log redaction, backup/restore preflight, monitoring preflight, WAF preflight, public API smoke dengan content-type/body/schema PII guard, captcha gate server-side, PDF agregat publik/staff tanpa PII + runbook draft.
- Gate evidence hardening memblokir prod bila referensi bukti monitoring, restore backup, WAF, atau security review masih kosong/`TBD_*`.
- Template evidence Phase04/Phase06 tersedia di `docs/evidence-templates/`; bukti final tetap harus diisi owner/DinSos di arsip privat.
- Gate readiness gabungan tersedia: `php artisan dinsos:prod-config-check --force` untuk audit blocker prod/PDP legal-operasional/hardening/SSO tanpa perlu `APP_ENV=production`.
- Hardening web awal: Playwright e2e smoke tersedia untuk staff login/dashboard, warga SSO/status, binding warga, dan import wizard.
- SSO production coordination gate tersedia: `php artisan dinsos:sso:check` + runbook draft; client/redirect/CORS/audience/App Links/evidence final masih keputusan owner.
- Security review preflight + dependency audit evidence gate tersedia; audit lokal composer/npm bersih setelah `firebase/php-jwt` naik ke v7.1.0. Evidence final masih keputusan owner.
- CI dependency audit + release gate tersedia: `composer audit --locked`, `npm audit --audit-level=high`, opt-in `DINSOS_RUN_RELEASE_GATES=true` untuk `php artisan dinsos:deployment:check` + `php artisan dinsos:prod-config-check --force` + `php artisan dinsos:go-live:check`, `DINSOS_STAGING_BASE_URL` untuk smoke API publik staging, dan inventory vars/secrets di `docs/runbooks/ci-release-gates.md`.
- Release gate output contract tersedia: blocker key untuk `deployment:check`, `prod-config-check --force`, dan `go-live:check` dikunci agar CI menampilkan env key stabil tanpa nilai `TBD_*`/raw config.
- OpenAPI JSON schema contract gate tersedia: setiap response 2xx JSON wajib punya contoh sintetis + `required` field top-level, setiap response error JSON wajib memakai schema `Error`/`ValidationError`, dan setiap request body JSON wajib eksplisit `required: true/false`.
- API stabilization hardening tambahan tersedia: auth matrix + full route guard inventory staff/penerima/public/admin, OpenAPI `$ref` resolvable lintas format, runtime response contract public/staff utama, audit coverage aksi sensitif (staff login, PIN login, import, export/report, detail PII, perubahan data), import integrity retry/committed no-op/partial-failure, dan TDD command gate dikunci test dokumentasi.
- Phase09 performance/capacity gate tersedia: Octane + FrankenPHP runtime, OPcache runtime, `pcntl`/`SIGINT` guard, worker recycle cap, Docker boot smoke lokal+CI, Redis local compose healthcheck, PgBouncer mode `transaction`, public aggregate cache/header + OpenAPI cache contract + TTL positif/ordering, endpoint inventory sync + forbidden cache smoke no-store/private + aggregate exception no-store + cookie-free cached response + app-wide writer confinement, Cloudflare exact allowlist guard, DB hot-path indexes untuk agregat/public list/cek-status/data-right/audit/import, import stage batch insert, import commit chunking + batch >500 row, error report import tanpa raw source PII/exception raw, k6 public cached script dengan guard HTTPS non-local/non-private/reserved IPv4/IPv6/non-placeholder + edge-hit/`CF-Ray`/cookie-free/check/p95/error-rate threshold, threshold cached p95/origin p95/error-rate final, dan `php artisan dinsos:capacity:check` termasuk no-cookie evidence. Klaim 10K RPS tetap hanya valid untuk public cached traffic setelah evidence final diisi.
- Cloudflare Pages staging deploy workflow tersedia dan opt-in via `DINSOS_DEPLOY_CLOUDFLARE_STAGING=true`; Vue SPA memakai `DINSOS_STAGING_API_BASE_URL` saat build dan `_redirects` untuk refresh route di Pages.
- API staging deploy workflow ke VPS tersedia via `Deploy API Staging`; memakai self-hosted runner `dinsos-staging`, wajib `backend/.env` di server, dan runtime smoke inside container.
- Cloudflare Pages staging direct upload sudah hidup di `staging.dinsos-bontang-staging.pages.dev`; redeploy terakhir 2026-07-06 15:44 WITA sukses dengan security headers + route refresh 200 dan bundle memakai `https://api-staging-dinsos.timeh.my.id/api`.
- API staging HTTPS sudah hidup di `https://api-staging-dinsos.timeh.my.id`; smoke manual termasuk storage `s3` hijau pada 2026-07-06 WITA. Latest hosted-runner deploy gagal SSH timeout, jadi workflow dipindah ke self-hosted runner dan perlu run hijau terbaru. Belum dianggap production-ready sampai evidence Phase03/capacity dan release gates final diisi.
- Deploy API staging sekarang hard-fail bila service `api`, `queue`, atau `scheduler` tidak running setelah `docker compose up`.
- Deploy API staging sekarang build/push backend image ke GHCR dan self-hosted runner VPS pull image SHA tag; mode build lokal tetap tersedia untuk compose manual.
- Deployment readiness gate tersedia: `php artisan dinsos:deployment:check` untuk bukti container boot, runtime smoke, queue worker, scheduler, staging URL HTTPS publik, R2, dan capacity gate 10K sebelum staging/prod.
- Deployment runtime smoke tersedia: `php artisan dinsos:deployment:smoke --base-url=<url>` untuk `/up`, DB, queue, scheduler, dan storage sintetis; output dikunci `scope=current_app_runtime`.
- Evidence reference guard tersedia: release/deployment/PDP/hardening evidence menolak URL, log/prosa paste, token/secret/password/API key inline, dan angka 16 digit (NIK/No.KK plaintext).
- Evidence template field guard tersedia: template evidence tidak boleh meminta field raw NIK, No.KK, alamat, token, cookie, captcha token, secret, pepper, atau password.
- CI inventory guard tersedia: semua backend `*_EVIDENCE` env di `config/dinsos.php` wajib muncul di workflow release gate dan `docs/runbooks/ci-release-gates.md`.
- Template evidence Phase03 tersedia untuk container boot, queue worker, scheduler, dan R2; bukti final tetap harus diisi owner/DinSos di arsip privat.
- Go-live runbook Phase07 sekarang memuat final release gates (prod config, backup, monitoring, WAF, security review, SSO, public API smoke) dan dikunci test dokumentasi.
- Template evidence Phase07 tersedia untuk cutover, rollback, production smoke, dan onboarding data nyata; bukti final tetap harus diisi owner/DinSos di arsip privat.
- Go-live evidence gate tersedia: `php artisan dinsos:go-live:check` memblokir cutover bila evidence ref Phase07 masih kosong/`TBD_*`.

## Utang teknis tertunda

- Runtime impor sekarang **CSV-only** (`.csv`/`.txt`; `.xlsx` ditolak). Keputusan dukungan `.xlsx` native tetap future di `docs/08-import-pipeline.md`.

## Gap menuju production

| Gap | Fase |
|---|---|
| Commit/merge area warga | `phases/01` |
| Koordinasi SSO production | `phases/05` |
| Deployment + infra | `phases/03` |
| Kepatuhan UU PDP operasional | `phases/06` |
| Hardening production | `phases/04` |
| Flutter Android | `phases/02` |
| Go-live runbook | `phases/07` |
| Domain restructure opsional | `phases/08` |
| Klaim 10K public cached RPS | `phases/09` |

## Verifikasi cepat

```bash
cd web && npm run type-check && npm run test:unit -- --run && npm run build
cd web && npx playwright install chromium # first local run only
cd web && npm run test:e2e
cd backend && vendor/bin/pest # 477/477
cd backend && php artisan dinsos:capacity:check # wajib hijau sebelum klaim 10K RPS
```
