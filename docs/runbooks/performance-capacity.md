# Performance & Capacity Runbook

Status: draft operasional. Jangan klaim 10K RPS sebelum gate hijau dan evidence final ada.

## Target

- 10K RPS berlaku untuk public cached traffic di Cloudflare.
- Origin dynamic traffic tetap diuji smoke, tapi tidak diklaim 10K RPS.
- Auth, staff, warga, import fokus pada correctness/security/latency wajar.

## Langkah

1. Deploy backend Octane + FrankenPHP.
2. Pastikan runtime punya `pcntl`/`SIGINT` untuk Octane.
3. Boot smoke image backend lokal/CI harus hit `/up`.
4. Set Redis untuk cache, queue, session.
5. Set public cache TTL positif (`DINSOS_PUBLIC_CACHE_*_SECONDS`), dengan `s-maxage >= max-age` dan `stale-while-revalidate <= s-maxage`.
6. Set threshold final `DINSOS_CAPACITY_CACHED_P95_MS`, `DINSOS_CAPACITY_ORIGIN_P95_MS`, dan `DINSOS_CAPACITY_ERROR_RATE_MAX`.
7. Set DB pooler/PgBouncer mode `transaction`.
8. Aktifkan Cloudflare cache rule hanya untuk endpoint agregat publik.
9. Jalankan smoke origin endpoint publik agregat.
10. Jalankan EXPLAIN untuk query agregat dan filter publik/staff utama.
11. Pastikan response cached aggregate tidak mengirim `Set-Cookie` atau `Vary: Cookie`.
12. Pastikan auth/staff/warga/public-penerima mengirim `Cache-Control: no-store, private`.
13. Pastikan error report import hanya berisi `row_id`, `row_no`, dan `errors`, tanpa raw NIK/No.KK/nama/alamat.
14. Jalankan k6 terhadap public cached endpoints. Untuk klaim 10K, `BASE_URL` wajib host HTTPS non-local/non-private/non-reserved IPv4/IPv6 non-placeholder di belakang Cloudflare:

```bash
BASE_URL=https://TBD_DINSOS_STAGING_HOST \
TARGET_RPS=10000 \
DINSOS_CAPACITY_CACHED_P95_MS=300 \
DINSOS_CAPACITY_ERROR_RATE_MAX=0.001 \
DURATION=5m \
REQUIRE_EDGE_HIT=true \
CHECK_RATE_THRESHOLD='rate==1.0' \
k6 run scripts/k6/public-cached.js
```

15. Simpan semua bukti di arsip privat sebagai opaque evidence ID.
16. Set env evidence tanpa URL/log/PII/secret.
17. Jalankan `php artisan dinsos:capacity:check`.

## Cloudflare cache rule

Gunakan exact path allowlist saja:

```text
(http.request.uri.path eq "/api/public/dashboard") or
(http.request.uri.path eq "/api/public/desil") or
(http.request.uri.path eq "/api/public/difabel") or
(http.request.uri.path eq "/api/public/privacy-notice") or
(http.request.uri.path eq "/api/public/reports/aggregate.pdf")
```

Jangan pakai wildcard `/api/public/*`; endpoint `/api/public/penerima` berisi data baris masked + pagination dan wajib tetap origin-gated.

## Endpoint cache-safe

- `/api/public/dashboard`
- `/api/public/desil`
- `/api/public/difabel`
- `/api/public/privacy-notice`
- `/api/public/reports/aggregate.pdf`

## Dilarang cache public

- `/api/public/penerima`
- `/api/auth/*`
- `/api/penerima/*`
- `/api/staff/*`

Semua route di daftar ini wajib `Cache-Control: no-store, private`.

## Evidence minimal

| Evidence | Isi arsip privat |
|---|---|
| Public cache rule | Rule ID/screenshot Cloudflare tanpa secret |
| Load test | `scripts/k6/public-cached.js` summary 10K public cached RPS |
| Origin smoke | p95/error-rate origin endpoint agregat |
| DB EXPLAIN | EXPLAIN ANALYZE BUFFERS query hot path |
| No PII | Bukti response/log/cache tidak memuat NIK/No.KK/alamat/token/cookie |
| No cookie/cache-boundary | Bukti cached aggregate tanpa `Set-Cookie`/`Vary: Cookie`; forbidden endpoints `no-store, private` |
| Redis | Provider/topologi/cache hit smoke |
| DB pooler | Provider, mode `transaction`, pool sizing smoke |

Jangan tulis NIK, No.KK, alamat, token, secret, password, API key, cookie, atau raw log di env/repo.
Load evidence wajib menunjukkan `checks` lulus, `Cf-Cache-Status` accepted, dan `CF-Ray` ada; edge MISS/cache-header miss tidak boleh hanya dicatat manual.

## KEPUTUSAN DIBUTUHKAN

- Cloudflare rule final.
- Redis provider final.
- DB pooler provider final.
- Threshold p95/error-rate final.
