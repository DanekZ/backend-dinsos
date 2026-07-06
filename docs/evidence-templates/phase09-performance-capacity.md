# Phase09 Performance Capacity Evidence Template

> Simpan bukti final di arsip privat. Env hanya berisi opaque reference id pendek.

## Capacity Evidence

| Field | Value |
|---|---|
| Evidence ID |  |
| Tanggal |  |
| Environment | staging/prod |
| Target profile | public_cached_10k_rps |
| Target RPS | 10000 |
| Cached p95 threshold ms |  |
| Origin p95 threshold ms |  |
| Error rate max |  |
| Ringkasan hasil |  |
| PIC |  |

## Required Evidence IDs

| Field | Value |
|---|---|
| Public cache rule evidence ID |  |
| Load test evidence ID |  |
| Origin smoke evidence ID |  |
| DB EXPLAIN evidence ID |  |
| No PII evidence ID |  |
| Redis evidence ID |  |
| DB pooler evidence ID |  |
| DB pooler mode | transaction |
| No cookie/cache-boundary evidence ID |  |

## Verifiable Signals

| Field | Required signal |
|---|---|
| k6 checks | `checks` rate passes configured threshold |
| Edge cache | `Cf-Cache-Status` accepted for cached aggregate traffic |
| Cloudflare trace | `CF-Ray` present |
| Cookie boundary | No `Set-Cookie`; no `Vary: Cookie` on cached aggregate responses |
| Forbidden cache boundary | `/api/public/penerima`, auth, staff, warga return `no-store, private` |
| DB pooler | Mode `transaction` |
| DB plan | `EXPLAIN (ANALYZE, BUFFERS)` captured in private evidence |

## Safety

- Jangan tulis NIK, No.KK, alamat, token, secret, password, API key, cookie, captcha token, pepper, raw response, atau raw log.
- Jangan tempel URL evidence publik di env.
- Gunakan opaque reference id pendek, mis. `cap-load-2026-06-30`.
