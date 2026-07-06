# Infra & Hardening TDD

> Berlaku untuk Docker, CI/CD, deployment, monitoring, backup, captcha, PDF, security review.

## Prinsip

Infra tetap perlu test/smoke yang bisa diulang. Jangan mengandalkan checklist manual saja untuk hal yang bisa diverifikasi command.

## Test/smoke wajib

| Area | Verifikasi |
|---|---|
| Docker backend | container boot, `/api/public/dashboard` reachable |
| Queue worker | job test dispatch + worker command smoke |
| Scheduler | `schedule:list` berisi task produksi |
| Deployment readiness | `php artisan dinsos:deployment:check` gagal bila provider/staging/runtime-smoke/worker/scheduler/R2 evidence atau capacity gate belum valid |
| Deployment runtime smoke | `php artisan dinsos:deployment:smoke` mencetak `scope=current_app_runtime` dan hanya valid bila jalan inside API container/runtime |
| CI backend | `composer install`, migrate test DB, Pest hijau |
| CI web | `npm ci`, type-check, unit test, build |
| Backup | backup encrypted dibuat, restore diuji di staging |
| Backup preflight | `php artisan dinsos:backup:restore-check` gagal bila provider/enkripsi/jadwal/retensi/evidence restore belum valid |
| Monitoring | health endpoint/API uptime alert tersambung |
| Monitoring preflight | `php artisan dinsos:monitoring:check` gagal bila provider/error tracking/uptime/alert/evidence belum valid |
| Structured log | log JSON, context aman, NIK/token/callback URL ter-redact |
| Rate-limit | public API dan cek-status mengembalikan 429 setelah kuota |
| Captcha | protected endpoint reject missing/invalid token |
| WAF preflight | `php artisan dinsos:waf:check` gagal bila Cloudflare/rule/evidence belum valid |
| Public API smoke | `php artisan dinsos:public-api:smoke` inventory sync dengan route publik JSON non-captcha dan gagal bila 5xx/timeout/lambat, body tanpa envelope `data`, atau body memuat key/nilai PII |
| PDF aggregate | public PDF tanpa PII sentinel |
| Security review | Critical/High = release blocker |
| Security review preflight | `php artisan dinsos:security-review:check` gagal bila review/audit dependency/evidence belum valid |
| Evidence templates | `docs/evidence-templates/phase04-hardening.md` memuat monitoring, backup restore, WAF, security review, dan larangan PII/secret |
| Evidence template field guard | Semua template evidence tidak meminta field raw NIK/No.KK/alamat/token/secret/pepper |
| Evidence reference guard | Semua `*_EVIDENCE` gate menolak URL, log/prosa paste, token/secret/password/API key inline, dan angka 16 digit |
| CI evidence inventory | Semua backend `*_EVIDENCE` env wajib tercatat di workflow release gate dan runbook CI |
| SSO production | `php artisan dinsos:sso:check` gagal bila client/redirect/CORS/audience/App Links/evidence login belum valid |
| Release readiness | `php artisan dinsos:prod-config-check --force` gagal bila gate prod/PDP/hardening/SSO belum valid, walau env lokal |
| Release gate output | `ReleaseGateOutputContractTest` mengunci blocker env key untuk deployment/prod/go-live dan melarang `TBD_*` keluar di output |
| Go-live readiness | `php artisan dinsos:go-live:check` gagal bila evidence cutover/rollback/smoke/onboarding belum valid |
| Web e2e | `npm run test:e2e` memverifikasi dashboard, SSO warga, binding, import wizard |

## File/config checklist

- [ ] `.env.example` lengkap tanpa secret.
- [ ] Secret hanya lewat env/secret store.
- [ ] `APP_DEBUG=false` untuk prod.
- [ ] CORS origin spesifik, bukan wildcard prod.
- [ ] `DINSOS_CONTAINER_*`, `DINSOS_RUNTIME_SMOKE_EVIDENCE`, `DINSOS_QUEUE_WORKER_EVIDENCE`, `DINSOS_SCHEDULER_EVIDENCE`, dan `DINSOS_R2_STORAGE_EVIDENCE` valid.
- [ ] Cloudflare/WAF rules terdokumentasi.
- [ ] Backup restore pernah dijalankan di staging.
- [ ] `DINSOS_BACKUP_*` valid dan tidak memakai `TBD_*`.
- [ ] `DINSOS_MONITORING_*` valid dan tidak memakai `TBD_*`.
- [ ] `DINSOS_WAF_*` valid dan tidak memakai `TBD_*`.
- [ ] `DINSOS_SECURITY_REVIEW_*` dan audit dependency evidence valid.
- [ ] `DINSOS_CUTOVER_EVIDENCE`, `DINSOS_ROLLBACK_EVIDENCE`, `DINSOS_PROD_SMOKE_EVIDENCE`, dan `DINSOS_DATA_ONBOARDING_EVIDENCE` valid.
- [ ] `*_EVIDENCE` hanya berisi opaque reference id pendek, bukan URL/log paste/secret/token/PII plaintext; gate backend menolak pola inline berisiko.
- [ ] Template evidence baru tidak meminta field raw PII/secret.
- [ ] Backend `*_EVIDENCE` baru tercatat di CI release gate dan runbook inventory sebelum merge.
- [ ] `SSO_*` production evidence valid untuk client, redirect, CORS, audience, App Links, dan login staging.
- [ ] File config <=500 LOC bila dibuat sendiri.

## Commands target

```bash
cd backend && vendor/bin/pest
cd web && npm run type-check && npm run test:unit -- --run && npm run build
cd web && npx playwright install chromium # first local run only
cd web && npm run test:e2e
cd backend && php artisan dinsos:deployment:check
cd backend && php artisan dinsos:deployment:smoke --base-url=http://127.0.0.1:8000 --storage-disk=local
cd backend && php artisan dinsos:prod-config-check --force
cd backend && php artisan dinsos:go-live:check
```

Tambahkan smoke sesuai tooling final:

```bash
docker compose up -d
curl -fsS http://127.0.0.1:8000/api/public/dashboard
cd backend && php artisan dinsos:public-api:smoke --base-url=http://127.0.0.1:8000 --requests=3
```

## PDF aggregate gates

- Endpoint: `/api/public/reports/aggregate.pdf`, `/api/staff/reports/aggregate.pdf`.
- Test public PDF/response tidak berisi NIK, No.KK, alamat, tanggal lahir.
- Staff PDF boleh data operasional sesuai role, tapi tetap jangan masukkan secret/token.
- Laporan agregat publik tidak boleh punya ekspor massal penerima plaintext.

## Captcha gates

- Binding dan daftar publik reject captcha invalid.
- Test bypass hanya aktif di environment testing.
- Daftar publik mengirim captcha lewat header `X-Captcha-Token`, bukan query string.
- Jangan simpan token captcha.

## Rate-limit gates

- `GET /api/public/*` wajib punya throttle anti-scrape per IP.
- `GET /api/penerima/cek-status` wajib punya throttle per user/IP.
- Edge WAF tetap diverifikasi terpisah saat Cloudflare production aktif.
- `php artisan dinsos:waf:check` wajib hijau sebelum production.
- Bukti WAF tidak boleh memuat secret/token/PII plaintext.

## Structured logging gates

- Backend channel file/stderr memakai format JSON.
- Log context/message wajib melewati redactor PII.
- Test harus menolak NIK/No.KK/token/URL callback mentah di output log.

## Security review gates

- `/security-review` wajib selesai sebelum production.
- Critical/High findings harus 0.
- `composer audit` dan `npm audit --omit=dev` wajib punya tanggal evidence.
- Evidence tidak boleh berisi secret/token/PII plaintext.

## KEPUTUSAN DIBUTUHKAN

- Hosting/container provider Indonesia/PDN.
- Managed Postgres vs self-host.
- Registry image.
- Provider monitoring/error tracking.
- Provider captcha final.
- Cloudflare zone, WAF rules, dan threshold final.
