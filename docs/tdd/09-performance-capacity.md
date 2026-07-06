# Performance & Capacity TDD

> Berlaku untuk Phase 09: cache publik, runtime Octane/FrankenPHP, Redis, DB pooler, index, import throughput, load evidence.

## Test wajib

| Area | Verifikasi |
|---|---|
| Capacity gate | `dinsos:capacity:check` gagal bila Redis/pooler/cache/load evidence belum final |
| Threshold gate | Capacity gate gagal bila cached p95, origin p95, atau error-rate max belum final |
| Evidence safety | Evidence ref menolak URL, token/secret/password/API key, NIK/No.KK plaintext |
| Release gate | `prod-config-check --force` memasukkan blocker kapasitas |
| Runtime | Docker memakai Octane FrankenPHP + OPcache + `pcntl`/`SIGINT` + worker recycle `--max-requests`, bukan `artisan serve` |
| CI image smoke | Docker image hasil build harus bisa boot dan melayani `/up` |
| Redis | Prod gate wajib `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `SESSION_DRIVER=redis` |
| DB pooler | Capacity gate wajib mode `transaction`, bukan `session` |
| Public cache | Dashboard/desil/difabel/privacy/PDF agregat cached + header |
| OpenAPI cache | Swagger hanya mendokumentasikan `Cache-Control` pada endpoint agregat cache-safe |
| Cache TTL | Public cache `max-age`, `s-maxage`, `stale-while-revalidate` wajib positif; `s-maxage >= max-age`; `stale-while-revalidate <= s-maxage` |
| Cache boundary | `/public/penerima`, auth, staff, warga diberi `no-store, private` dan tidak diberi public cache header; cached aggregate response tidak kirim cookie; writer `Cache-Control` hanya di app file agregat |
| Error boundary | Exception response pada endpoint aggregate cache-safe wajib `no-store, private` |
| Invalidation | Import commit dan mutasi data inti menghapus cache agregat |
| DB indexes | Index hot path ada di katalog Postgres |
| Import | Stage batch insert; commit batch >500 row; commit chunking; tidak ada `rows()->get()` untuk commit; error report tanpa raw source PII |
| Load | k6 script hanya menyentuh endpoint public aggregate cache-safe |
| Load guard | k6 10K run wajib `BASE_URL` HTTPS non-local/non-private/non-reserved IPv4/IPv6 non-placeholder, `DINSOS_CAPACITY_CACHED_P95_MS`, `DINSOS_CAPACITY_ERROR_RATE_MAX`, `REQUIRE_EDGE_HIT=true`, `CF-Ray`, cookie-free, dan `checks` threshold |
| Cloudflare rule | Cache rule wajib exact allowlist endpoint agregat, bukan wildcard `/api/public/*` |
| Load evidence | k6 10K public cached RPS evidence wajib sebelum klaim 10K |

## Endpoint cache-safe

- `/api/public/dashboard`
- `/api/public/desil`
- `/api/public/difabel`
- `/api/public/privacy-notice`
- `/api/public/reports/aggregate.pdf`

## Commands target

```bash
cd backend && vendor/bin/pest
cd backend && php artisan dinsos:capacity:check
cd backend && php artisan dinsos:prod-config-check --force
docker build -t dinsos-backend:test backend
BASE_URL=https://TBD_DINSOS_STAGING_HOST TARGET_RPS=10000 DINSOS_CAPACITY_CACHED_P95_MS=300 DINSOS_CAPACITY_ERROR_RATE_MAX=0.001 REQUIRE_EDGE_HIT=true CHECK_RATE_THRESHOLD='rate==1.0' k6 run scripts/k6/public-cached.js
```

## KEPUTUSAN DIBUTUHKAN

- Threshold p95, error rate, durasi test, dan mix endpoint k6 final.
- Provider Redis dan DB pooler final; mode DB pooler wajib `transaction`.
- Evidence ID final dari arsip privat.
