# Phase03 Deployment Evidence Templates

> Template bukti deployment/staging. Simpan hasil final di arsip DinSos/private evidence store. Git hanya menyimpan format kosong ini.

## Aturan bukti

- Jangan tulis NIK, No.KK, alamat, token, secret, cookie, pepper, atau query callback.
- Evidence ref gunakan format stabil, mis. `deployment-container-YYYY-MM-DD`.
- Screenshot wajib crop status/checklist saja.
- Nilai `TBD_*` berarti belum boleh staging/prod.
- Evidence final harus membuat `php artisan dinsos:deployment:check` hijau.

## Container Boot Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_CONTAINER_BOOT_EVIDENCE` |
| Container provider | `TBD_CONTAINER_PROVIDER` |
| Image registry | `TBD_IMAGE_REGISTRY` |
| Release image/tag | `TBD_RELEASE_IMAGE` |
| Staging base URL | `TBD_STAGING_BASE_URL` |
| Tested at | `YYYY-MM-DD HH:mm WITA` |
| Tester | `TBD_TESTER` |

Checklist:

- [ ] Image backend berhasil build.
- [ ] Container backend start tanpa crash loop.
- [ ] `GET /up` sehat dari luar container.
- [ ] `php artisan dinsos:deployment:smoke --base-url=<url>` hijau.
- [ ] `php artisan migrate --force` berhasil di staging.
- [ ] Log boot tidak memuat PII/secret/token.

Env final: `DINSOS_CONTAINER_PROVIDER`, `DINSOS_IMAGE_REGISTRY`, `DINSOS_STAGING_BASE_URL`, `DINSOS_CONTAINER_BOOT_EVIDENCE`.

## Runtime Smoke Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_RUNTIME_SMOKE_EVIDENCE` |
| Base URL | `TBD_STAGING_BASE_URL` |
| Storage disk | `local`/`s3` |
| Tested at | `YYYY-MM-DD HH:mm WITA` |
| Tester | `TBD_TESTER` |

Checklist:

- [ ] `/up` sehat.
- [ ] Database connection sehat.
- [ ] Queue table/backend siap.
- [ ] Scheduler list berisi task release.
- [ ] Storage synthetic write/read/delete berhasil.
- [ ] Output tidak memuat PII/secret/token.

Env final: `DINSOS_RUNTIME_SMOKE_EVIDENCE`.

## Cloudflare Pages Staging Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_CLOUDFLARE_PAGES_EVIDENCE` |
| Pages project | `TBD_PAGES_PROJECT_REF` |
| Deployment branch | `staging` |
| Web URL | `TBD_WEB_STAGING_URL` |
| API base URL ref | `TBD_API_BASE_URL_REF` |
| Tested at | `YYYY-MM-DD HH:mm WITA` |

Checklist:

- [ ] GitHub Actions web test/build hijau.
- [ ] `wrangler pages deploy` berhasil.
- [ ] Route SPA bisa refresh tanpa 404.
- [ ] Web staging memanggil API staging HTTPS.
- [ ] Bukti tidak memuat token, cookie, secret, atau URL query callback.

Env final: `DINSOS_DEPLOY_CLOUDFLARE_STAGING`, `DINSOS_STAGING_API_BASE_URL`, `CLOUDFLARE_ACCOUNT_ID`, `CLOUDFLARE_PAGES_PROJECT`, `CLOUDFLARE_PAGES_BRANCH`.

## Queue Worker Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_QUEUE_WORKER_EVIDENCE` |
| Queue backend | `redis`/`database` |
| Worker process | `TBD_WORKER_PROCESS` |
| Test job ref | `TBD_TEST_JOB_REF` |
| Tested at | `YYYY-MM-DD HH:mm WITA` |

Checklist:

- [ ] Worker aktif setelah deploy.
- [ ] Service `queue` status running pada deployment runtime.
- [ ] Worker restart otomatis bila proses mati.
- [ ] Satu job sintetis selesai.
- [ ] Failed jobs kosong setelah smoke.
- [ ] Bukti tidak memuat PII/secret/token.

Env final: `DINSOS_QUEUE_WORKER_EVIDENCE`.

## Scheduler Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_SCHEDULER_EVIDENCE` |
| Scheduler process | `TBD_SCHEDULER_PROCESS` |
| Schedule source | `TBD_SCHEDULE_SOURCE` |
| Last run at | `YYYY-MM-DD HH:mm WITA` |

Checklist:

- [ ] Scheduler aktif di staging.
- [ ] Service `scheduler` status running pada deployment runtime.
- [ ] `php artisan schedule:list` sesuai release.
- [ ] Satu tick scheduler tercatat.
- [ ] Log scheduler tidak memuat PII/secret/token.

Env final: `DINSOS_SCHEDULER_EVIDENCE`.

## R2 Storage Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_R2_STORAGE_EVIDENCE` |
| Object storage provider | `cloudflare-r2` |
| Bucket/ref | `TBD_R2_BUCKET_REF` |
| Region/residency ref | `TBD_OBJECT_STORAGE_REGION_ID` |
| Test object ref | `TBD_TEST_OBJECT_REF` |
| Tested at | `YYYY-MM-DD HH:mm WITA` |

Checklist:

- [ ] `DINSOS_IMPORT_DISK=s3`.
- [ ] Upload impor sintetis masuk object storage.
- [ ] Error report impor tersimpan di object storage.
- [ ] Report agregat tersimpan/terambil sesuai config.
- [ ] Bukti tidak memuat PII/secret/token.

Env final: `DINSOS_IMPORT_DISK`, `DINSOS_R2_STORAGE_EVIDENCE`.
