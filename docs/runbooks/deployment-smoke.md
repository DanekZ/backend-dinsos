# Deployment Smoke Runbook

Status: runtime smoke untuk local/staging/prod. Bukan URL-only probe.

## Tujuan

- Verifikasi `/up`, DB, queue config/table, scheduler task, dan storage sintetis.
- Menangkap container/runtime salah konfigurasi sebelum evidence deployment dianggap valid.
- Tidak mencetak base URL, secret, token, atau PII.

## Scope

`php artisan dinsos:deployment:smoke` mengeluarkan `scope=current_app_runtime`.

Artinya:

- Jalankan command inside API container atau host runtime Laravel yang sama.
- `--base-url` hanya dipakai untuk HTTP `/up`.
- DB, queue, scheduler, dan storage dicek dari proses Laravel yang menjalankan command.
- Jangan jalankan sebagai URL-only CI check dari runner biasa lalu dianggap bukti staging.

## Local

```bash
docker compose up -d
docker compose exec api php artisan dinsos:deployment:smoke --base-url=http://127.0.0.1:8000 --storage-disk=local
```

## Staging/Prod

`s3` wajib memakai adapter `league/flysystem-aws-s3-v3` dan env `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT`.

```bash
php artisan dinsos:deployment:smoke --base-url=https://TBD_DINSOS_HOST --storage-disk=s3
```

Simpan output hijau sebagai evidence privat, lalu isi `DINSOS_RUNTIME_SMOKE_EVIDENCE` dengan opaque ref pendek, bukan isi secret/PII.

## KEPUTUSAN DIBUTUHKAN

- Cara eksekusi command di runtime final: SSH, job platform, release task, atau exec container.
- Lokasi evidence privat.
