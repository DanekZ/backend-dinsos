# CI Release Gates Runbook

Status: draft operasional. Gate ini opt-in sampai staging/prod value final.

## Tujuan

- Menjalankan `php artisan dinsos:prod-config-check --force` dari CI.
- Menjalankan `php artisan dinsos:deployment:check` dari CI.
- Menjalankan `php artisan dinsos:go-live:check` dari CI.
- Menjalankan `php artisan dinsos:capacity:check` dari CI.
- Menjalankan smoke API publik staging bila flag eksplisit aktif; untuk push `main`, smoke publik berjalan di workflow deploy setelah container restart.
- Deploy web staging ke Cloudflare Pages bila opt-in aktif.
- Deploy Laravel API staging ke VPS bila workflow manual dijalankan atau `DINSOS_DEPLOY_API_STAGING=true`.
- Tidak menganggap `dinsos:deployment:smoke` sebagai URL-only CI check; command itu harus berjalan di runtime API.
- Menahan rilis ketika bukti PDP, hardening, SSO, atau secret belum final.
- Tidak menyimpan nilai secret di repo.

## Cara Mengaktifkan

1. Isi GitHub Actions variables dan secrets di environment rilis.
2. Pastikan semua nilai operasional bukan kosong dan bukan `TBD_*`.
3. Set `DINSOS_RUN_RELEASE_GATES=true`.
4. Set `DINSOS_STAGING_BASE_URL` hanya setelah staging bisa diakses publik.
5. Set `DINSOS_RUN_STAGING_PUBLIC_API_SMOKE=true` hanya untuk run staging smoke.
6. Set `DINSOS_STAGING_PUBLIC_API_SMOKE_MAX_MS` bila ambang default CI `1500` ms tidak cocok dengan evidence latency staging.
7. Jalankan CI; deployment readiness, production readiness, go-live evidence gate, dan staging smoke harus hijau.

## Secrets

| Secret | Pemilik nilai |
|---|---|
| `APP_KEY` | Admin aplikasi |
| `DB_PASSWORD` | Admin database |
| `DINSOS_PII_PEPPER` | Secret owner PDP |
| `AWS_ACCESS_KEY_ID` | Admin object storage |
| `AWS_SECRET_ACCESS_KEY` | Admin object storage |
| `DINSOS_CAPTCHA_SECRET` | Admin captcha |
| `SSO_CLIENT_SECRET` | Admin SSO |
| `CLOUDFLARE_API_TOKEN` | Cloudflare staging owner |
| `STAGING_SSH_PRIVATE_KEY` | Infra/staging owner |
| `STAGING_SSH_KNOWN_HOSTS` | Infra/staging owner |

## Variables

| Variable | Sumber keputusan |
|---|---|
| `DINSOS_RUN_RELEASE_GATES` | Release owner |
| `DINSOS_RUN_STAGING_PUBLIC_API_SMOKE` | Infra/staging owner |
| `DINSOS_STAGING_PUBLIC_API_SMOKE_MAX_MS` | Infra/staging owner |
| `DINSOS_STAGING_BASE_URL` | Infra/staging owner |
| `DINSOS_STAGING_API_BASE_URL` | Infra/staging owner |
| `DINSOS_DEPLOY_CLOUDFLARE_STAGING` | Infra/staging owner |
| `DINSOS_DEPLOY_API_STAGING` | Infra/staging owner |
| `CLOUDFLARE_ACCOUNT_ID` | Cloudflare staging owner |
| `CLOUDFLARE_PAGES_PROJECT` | Cloudflare staging owner |
| `CLOUDFLARE_PAGES_BRANCH` | Cloudflare staging owner |
| `STAGING_SSH_HOST` | Infra/staging owner |
| `STAGING_SSH_PORT` | Infra/staging owner |
| `STAGING_SSH_USER` | Infra/staging owner |
| `DINSOS_STAGING_REPO_PATH` | Infra/staging owner |
| `DINSOS_STAGING_STORAGE_DISK` | Infra/staging owner |
| `APP_URL` | Infra owner |
| `FRONTEND_URL` | Infra owner |
| `DINSOS_CONTAINER_PROVIDER` | Infra owner |
| `DINSOS_IMAGE_REGISTRY` | Infra owner |
| `DINSOS_POSTGRES_PROVIDER` | Infra/database owner |
| `DINSOS_CONTAINER_BOOT_EVIDENCE` | Infra owner |
| `DINSOS_RUNTIME_SMOKE_EVIDENCE` | Infra owner |
| `DINSOS_QUEUE_WORKER_EVIDENCE` | Infra owner |
| `DINSOS_SCHEDULER_EVIDENCE` | Infra owner |
| `DINSOS_R2_STORAGE_EVIDENCE` | Infra/object storage owner |
| `DINSOS_DEPLOYMENT_RUNBOOK` | Infra owner |
| `DINSOS_IMPORT_DISK` | Infra owner |
| `OCTANE_SERVER` | Infra owner |
| `CACHE_STORE` | Infra owner |
| `QUEUE_CONNECTION` | Infra owner |
| `SESSION_DRIVER` | Infra owner |
| `DINSOS_CAPACITY_TARGET_PROFILE` | Infra/performance owner |
| `DINSOS_CAPACITY_TARGET_RPS` | Infra/performance owner |
| `DINSOS_CAPACITY_CACHED_P95_MS` | Infra/performance owner |
| `DINSOS_CAPACITY_ORIGIN_P95_MS` | Infra/performance owner |
| `DINSOS_CAPACITY_ERROR_RATE_MAX` | Infra/performance owner |
| `DINSOS_PUBLIC_CACHE_TTL_SECONDS` | Infra/performance owner |
| `DINSOS_PUBLIC_CACHE_EDGE_TTL_SECONDS` | Infra/performance owner |
| `DINSOS_PUBLIC_CACHE_STALE_TTL_SECONDS` | Infra/performance owner |
| `DINSOS_CAPACITY_PUBLIC_CACHE_RULE` | Infra/security owner |
| `DINSOS_CAPACITY_LOAD_TEST_EVIDENCE` | Infra/performance owner |
| `DINSOS_CAPACITY_ORIGIN_SMOKE_EVIDENCE` | Infra/performance owner |
| `DINSOS_CAPACITY_DB_EXPLAIN_EVIDENCE` | Infra/database owner |
| `DINSOS_CAPACITY_NO_PII_EVIDENCE` | Security/PDP owner |
| `DINSOS_CAPACITY_NO_COOKIE_EVIDENCE` | Infra/security owner |
| `DINSOS_CAPACITY_RUNBOOK` | Infra/performance owner |
| `DINSOS_REDIS_EVIDENCE` | Infra owner |
| `DINSOS_DB_POOLER_PROVIDER` | Infra/database owner |
| `DINSOS_DB_POOLER_MODE` | Infra/database owner; wajib `transaction` |
| `DINSOS_DB_POOLER_EVIDENCE` | Infra/database owner |
| `AWS_DEFAULT_REGION` | Object storage owner |
| `AWS_BUCKET` | Object storage owner |
| `AWS_ENDPOINT` | Object storage owner |
| `DINSOS_BACKUP_PROVIDER` | Backup owner |
| `DINSOS_BACKUP_ENCRYPTED` | Backup owner |
| `DINSOS_BACKUP_SCHEDULE` | Backup owner |
| `DINSOS_BACKUP_RETENTION_DAYS` | Backup owner/PDP owner |
| `DINSOS_BACKUP_RESTORE_TESTED_AT` | Backup owner |
| `DINSOS_BACKUP_RESTORE_EVIDENCE` | Backup owner |
| `DINSOS_MONITORING_PROVIDER` | Monitoring owner |
| `DINSOS_ERROR_TRACKING_ENABLED` | Monitoring owner |
| `DINSOS_UPTIME_MONITOR_URL` | Monitoring owner |
| `DINSOS_ALERT_CHANNEL` | Monitoring owner |
| `DINSOS_MONITORING_TESTED_AT` | Monitoring owner |
| `DINSOS_MONITORING_EVIDENCE` | Monitoring owner |
| `DINSOS_CAPTCHA_ENABLED` | Security owner |
| `DINSOS_CAPTCHA_PROVIDER` | Security owner |
| `DINSOS_CAPTCHA_SITE_KEY` | Security owner |
| `DINSOS_WAF_ENABLED` | Security owner |
| `DINSOS_WAF_PROVIDER` | Security owner |
| `DINSOS_WAF_PUBLIC_API_RULE` | Security owner |
| `DINSOS_WAF_CHECK_STATUS_RULE` | Security owner |
| `DINSOS_WAF_TESTED_AT` | Security owner |
| `DINSOS_WAF_EVIDENCE` | Security owner |
| `DINSOS_SECURITY_REVIEW_COMPLETED_AT` | Security owner |
| `DINSOS_SECURITY_REVIEW_CRITICAL_FINDINGS` | Security owner |
| `DINSOS_SECURITY_REVIEW_HIGH_FINDINGS` | Security owner |
| `DINSOS_COMPOSER_AUDIT_COMPLETED_AT` | Security owner |
| `DINSOS_NPM_AUDIT_COMPLETED_AT` | Security owner |
| `DINSOS_SECURITY_REVIEW_EVIDENCE` | Security owner |
| `DINSOS_CUTOVER_EVIDENCE` | Release owner |
| `DINSOS_ROLLBACK_EVIDENCE` | Release owner |
| `DINSOS_PROD_SMOKE_EVIDENCE` | Release owner |
| `DINSOS_DATA_ONBOARDING_EVIDENCE` | Release owner/data owner |
| `DINSOS_GOLIVE_EVIDENCE_TEMPLATE` | Release owner |
| `DINSOS_PDP_DPO_CONTACT` | PDP/legal owner |
| `DINSOS_PDP_LEGAL_BASIS` | PDP/legal owner |
| `DINSOS_RETENSI_MASTER_PENERIMA` | PDP/legal owner |
| `DINSOS_RETENSI_PENYALURAN` | PDP/legal owner |
| `DINSOS_RETENSI_IMPORT` | PDP/legal owner |
| `DINSOS_RETENSI_AUDIT` | PDP/legal owner |
| `DINSOS_RETENSI_BACKUP` | PDP/legal owner |
| `DINSOS_AUDIT_ACCESS_INTERVAL` | PDP/legal owner |
| `DINSOS_AUDIT_ACCESS_OWNER` | PDP/legal owner |
| `DINSOS_SECRET_STORE_PROVIDER` | Secret owner |
| `DINSOS_SECRET_ROTATION_OWNER` | Secret owner |
| `DINSOS_PDN_COMPUTE_REGION` | Infra/PDP owner |
| `DINSOS_PDN_DATABASE_REGION` | Infra/PDP owner |
| `DINSOS_PDN_OBJECT_STORAGE_REGION` | Infra/PDP owner |
| `DINSOS_PDN_EVIDENCE` | Infra/PDP owner |
| `DINSOS_DATA_RIGHT_SLA_DAYS` | PDP/legal owner |
| `DINSOS_DATA_RIGHT_OWNER` | PDP/legal owner |
| `SSO_ISSUER` | SSO owner |
| `SSO_CLIENT_ID` | SSO owner |
| `SSO_REDIRECT_URI` | SSO owner |
| `SSO_POST_LOGOUT_REDIRECT_URI` | SSO owner |
| `SSO_SPA_CALLBACK_URL` | SSO owner |
| `SSO_BACKCHANNEL_LOGOUT_URI` | SSO owner |
| `SSO_PROD_STAFF_CLIENT_REGISTERED` | SSO owner |
| `SSO_PROD_WARGA_CLIENT_REGISTERED` | SSO owner |
| `SSO_API_AUDIENCE` | SSO owner |
| `SSO_CORS_ALLOWED_ORIGINS` | SSO owner |
| `SSO_FLUTTER_APP_LINK_VERIFIED` | SSO owner/mobile owner |
| `SSO_CITIZEN_IDENTITY_DECISION` | SSO/PDP owner |
| `SSO_OTP_GATEWAY_DECISION` | SSO/security owner |
| `SSO_STAFF_LOGIN_TESTED_AT` | SSO owner |
| `SSO_WARGA_LOGIN_TESTED_AT` | SSO owner |

## Bukti Minimal

- CI run link yang hijau setelah `DINSOS_RUN_RELEASE_GATES=true`.
- Output `dinsos:deployment:check` tanpa blocker.
- Output `dinsos:capacity:check` tanpa blocker.
- Output `dinsos:deployment:smoke --base-url=<staging-url>` tanpa blocker setelah deploy staging, dijalankan inside API container/runtime, lalu direferensikan via `DINSOS_RUNTIME_SMOKE_EVIDENCE`.
- Output `dinsos:prod-config-check` tanpa blocker.
- Output `dinsos:go-live:check` tanpa blocker.
- Output staging smoke tanpa 5xx/timeout; di push `main`, ambil dari workflow `Deploy API Staging`.
- Cloudflare Pages deploy run hijau bila `DINSOS_DEPLOY_CLOUDFLARE_STAGING=true`.
- API staging deploy run hijau dan `dinsos:deployment:smoke` berjalan inside container.
- Evidence deployment mengikuti `docs/evidence-templates/phase03-deployment.md`.
- Evidence refs menuju arsip privat via opaque reference id pendek, bukan URL atau isi bukti.
- Gate backend menolak evidence ref yang berisi URL, log/prosa paste, query/header token, password/secret/API key, atau angka 16 digit plaintext.

## KEPUTUSAN DIBUTUHKAN

- GitHub environment final untuk staging/prod.
- Cloudflare Pages project + API token staging.
- SSH key deploy khusus untuk VPS staging, bukan password user.
- Owner tiap variable/secret.
- Lokasi arsip privat untuk evidence.
