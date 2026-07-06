# Public API Smoke Runbook

Status: lightweight staging/production smoke. Bukan pengganti load test besar.

## Tujuan

- Memastikan endpoint publik utama reachable dari luar app.
- Menangkap 5xx, timeout, dan response lambat sebelum go-live.
- Menangkap response JSON publik tanpa envelope `data` atau body berisi key/nilai PII.
- Tidak memanggil endpoint yang butuh token/captcha atau mengirim PII.
- Inventory otomatis dikunci ke route `GET /api/public/*` JSON non-captcha.

## Endpoint

- `GET /api/public/dashboard`
- `GET /api/public/privacy-notice`
- `GET /api/public/desil`
- `GET /api/public/difabel`

Excluded sengaja: PDF aggregate dan endpoint captcha.

## Command

```bash
cd backend
php artisan dinsos:public-api:smoke --base-url=https://TBD_DINSOS_HOST --requests=3 --max-ms=1000
```

Jika `--base-url` kosong, command memakai `APP_URL`.
CI staging memakai default `DINSOS_STAGING_PUBLIC_API_SMOKE_MAX_MS=1500` untuk menghindari false negative dari latency GitHub runner ke origin staging.

## Bukti Minimal

- Output command dengan `"ready": true`.
- Tanggal dan environment uji dicatat di go-live checklist.
- Jangan simpan URL yang memuat token/query rahasia.
- Failure code yang valid: `STATUS`, `SLOW`, `BODY_CONTRACT`, `SENSITIVE_BODY`.

## KEPUTUSAN DIBUTUHKAN

- Host staging/production final.
- Ambang `--max-ms` final.
- Frekuensi smoke saat deploy.
