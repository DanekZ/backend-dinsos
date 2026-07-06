# Phase 09 - Performance & Capacity Gate

> **Memblok klaim 10K RPS: Ya.** Target ini hanya untuk public cached traffic, bukan 10K dynamic origin RPS.

## Target

| Area | Target |
|---|---|
| Traffic | 10K RPS untuk endpoint publik agregat yang bisa di-cache |
| Runtime | Laravel Octane + FrankenPHP |
| Cache | Cloudflare edge cache + Redis app cache |
| DB | Postgres via pooler/PgBouncer, index hot path, EXPLAIN evidence |
| Import | Batch insert stage, chunk commit, transaksi pendek |
| Security/PDP | PII gate, WAF, captcha, PDP, backup, monitoring tetap wajib |

## Sudah dikerjakan

- `laravel/octane` terpasang.
- Docker backend memakai FrankenPHP Octane.
- Image backend memasang PHP ext `bcmath`, `intl`, `opcache`, `pcntl`, `pdo_pgsql`, `pgsql`, dan `redis`.
- Docker image mengaktifkan OPcache prod-safe.
- Octane worker memakai recycle cap `--max-requests=1000`.
- Docker image boot smoke lokal dan CI lulus `/up` dengan Octane + FrankenPHP.
- Compose lokal memakai Redis healthcheck untuk cache/queue/session.
- Endpoint publik agregat memakai app cache + `Cache-Control`.
- OpenAPI mendokumentasikan `Cache-Control` hanya untuk endpoint cache-safe.
- Inventory endpoint cache-safe dikunci agar runtime header, k6, runbook, dan TDD tidak drift.
- Cloudflare cache rule didokumentasikan sebagai exact path allowlist, bukan wildcard `/api/public/*`.
- Endpoint auth/staff/warga/public-penerima diberi `no-store, private`.
- Exception response endpoint agregat cache-safe diberi `no-store, private`.
- Cache agregat dihapus setelah import commit dan mutasi data inti.
- Index performa hot path tersedia untuk agregat, public list, cek-status, data-right, audit, dan import chunking.
- Error report import tidak menulis ulang raw source PII.
- Gate `php artisan dinsos:capacity:check` tersedia.
- Capacity gate memblokir klaim tanpa threshold cached p95, origin p95, dan error-rate max final.
- Template evidence dan runbook kapasitas tersedia.
- Script k6 public cached tersedia dan mewajibkan 10K run memakai `BASE_URL` HTTPS non-local/non-private/reserved IPv4/IPv6 non-placeholder, `DINSOS_CAPACITY_CACHED_P95_MS`, `DINSOS_CAPACITY_ERROR_RATE_MAX`, `REQUIRE_EDGE_HIT=true`, `CF-Ray`, cookie-free, dan threshold `checks`.

## Definition of Done

- [x] Runtime container tidak memakai `php artisan serve`.
- [x] Runtime container boot smoke lokal lulus.
- [x] CI menjalankan boot smoke image backend setelah build.
- [x] `OCTANE_SERVER=frankenphp` menjadi default runtime.
- [x] Runtime Octane punya signal support (`pcntl`/`SIGINT`).
- [x] OPcache aktif di Docker runtime.
- [x] Runtime Octane punya worker recycle cap.
- [x] Redis menjadi target prod untuk cache/queue/session.
- [x] DB pooler untuk klaim kapasitas wajib mode `transaction`.
- [x] Compose lokal menunggu Redis healthy untuk API/worker/scheduler.
- [x] Endpoint agregat publik punya cache header.
- [x] OpenAPI mendokumentasikan cache header hanya untuk endpoint agregat cache-safe.
- [x] Endpoint cache-safe sinkron antara runtime header, k6, runbook, dan TDD.
- [x] Boundary cache negatif dicek untuk public row list, auth, warga, staff, no-store private response, cookie-free edge response, dan app-wide writer confinement.
- [x] Public cache TTL divalidasi positif oleh capacity gate.
- [x] Public cache TTL ordering dikunci: `s-maxage >= max-age` dan `stale-while-revalidate <= s-maxage`.
- [x] Capacity gate memblokir klaim tanpa threshold cached p95, origin p95, dan error-rate max final.
- [x] Endpoint non-agregat/auth/staff/warga tidak diberi public cache header.
- [x] Exception response endpoint agregat cache-safe tidak cacheable.
- [x] Load test 10K mewajibkan host publik HTTPS non-reserved, edge cache status, trace header Cloudflare, dan cached response tanpa cookie.
- [x] Import stage memakai batch insert.
- [x] Import commit memakai chunking dan lulus batch >500 row.
- [x] Error report import tidak memuat raw NIK/No.KK/nama/alamat.
- [x] DB hot path punya index.
- [x] Capacity readiness gate tersedia.
- [ ] `dinsos:capacity:check` hijau dengan evidence final, termasuk no-cookie/cache-boundary.
- [ ] Load test k6 10K public cached RPS tersimpan di arsip privat.
- [ ] Origin smoke + DB EXPLAIN evidence tersimpan di arsip privat.

## Commands

```bash
cd backend && vendor/bin/pest
cd backend && php artisan dinsos:capacity:check
docker build -t dinsos-backend:test backend
BASE_URL=https://TBD_DINSOS_STAGING_HOST TARGET_RPS=10000 DINSOS_CAPACITY_CACHED_P95_MS=300 DINSOS_CAPACITY_ERROR_RATE_MAX=0.001 REQUIRE_EDGE_HIT=true CHECK_RATE_THRESHOLD='rate==1.0' k6 run scripts/k6/public-cached.js
```

## KEPUTUSAN DIBUTUHKAN

- Cloudflare zone/rule ID final untuk cache endpoint publik agregat.
- Redis provider production.
- PgBouncer/DB pooler provider final; mode wajib `transaction`.
- Target p95/error-rate final untuk k6.
- Lokasi arsip privat evidence.
