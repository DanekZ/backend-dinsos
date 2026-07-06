# Phase04 Hardening Evidence Templates

> Template bukti production hardening. Simpan hasil final di arsip DinSos/private evidence store, bukan di git bila berisi screenshot internal. Isi env `*_EVIDENCE` dengan referensi arsip, bukan isi bukti.

## Aturan bukti

- Jangan tulis NIK, No.KK, alamat, token, secret, cookie, captcha token, atau query callback.
- Redaksi hostname internal bila tidak perlu untuk audit.
- Screenshot harus crop bagian rule/status saja.
- Evidence ref gunakan format stabil, mis. `hardening-monitoring-YYYY-MM-DD`.
- Nilai `TBD_*` berarti belum boleh production.

## Monitoring Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_MONITORING_EVIDENCE` |
| Provider | `TBD_MONITORING_PROVIDER` |
| PIC | `TBD_MONITORING_PIC` |
| Tested at | `YYYY-MM-DD` |
| Alert channel | `TBD_ALERT_CHANNEL` |
| Backend monitor | `GET /api/public/dashboard` |
| Web monitor | `TBD_WEB_MONITOR_URL` |
| Error tracking project | `TBD_ERROR_TRACKING_PROJECT` |
| SLO target | `TBD_SLO_TARGET` |
| Evidence storage | `TBD_EVIDENCE_STORAGE` |

Checklist:

- [ ] API uptime monitor aktif.
- [ ] SPA uptime monitor aktif.
- [ ] Error tracking backend aktif.
- [ ] Error tracking web aktif.
- [ ] Alert test terkirim ke kanal operasional.
- [ ] Bukti tidak memuat PII/secret/token.

Env final: `DINSOS_MONITORING_EVIDENCE`, `DINSOS_MONITORING_TESTED_AT`.

## Backup Restore Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_BACKUP_RESTORE_EVIDENCE` |
| Provider | `TBD_BACKUP_PROVIDER` |
| PIC | `TBD_BACKUP_RESTORE_PIC` |
| Tested at | `YYYY-MM-DD` |
| Schedule | `TBD_BACKUP_SCHEDULE` |
| Retention days | `TBD_BACKUP_RETENTION_DAYS` |
| Encryption proof | `TBD_BACKUP_ENCRYPTION_PROOF` |
| Staging DB target | `TBD_STAGING_RESTORE_TARGET` |
| Evidence storage | `TBD_EVIDENCE_STORAGE` |

Checklist:

- [ ] Backup otomatis berjalan.
- [ ] Backup terenkripsi.
- [ ] Restore ke staging kosong berhasil.
- [ ] `php artisan migrate --force` berhasil di staging restore.
- [ ] Public dashboard smoke berhasil.
- [ ] Bukti restore tidak memuat PII/secret/token.

Env final: `DINSOS_BACKUP_RESTORE_EVIDENCE`, `DINSOS_BACKUP_RESTORE_TESTED_AT`.

## Cloudflare WAF Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_WAF_EVIDENCE` |
| Provider | `cloudflare` |
| Zone/account | `TBD_CLOUDFLARE_ZONE` |
| PIC | `TBD_WAF_PIC` |
| Tested at | `YYYY-MM-DD` |
| Public API rule | `TBD_WAF_PUBLIC_API_RULE` |
| Cek-status rule | `TBD_WAF_CHECK_STATUS_RULE` |
| Public API threshold | `TBD_PUBLIC_API_THRESHOLD` |
| Cek-status threshold | `TBD_CHECK_STATUS_THRESHOLD` |
| Action mode | `TBD_WAF_ACTION_MODE` |

Checklist:

- [ ] `GET /api/public/*` punya edge rate-limit.
- [ ] `GET /api/penerima/cek-status` punya edge rate-limit.
- [ ] Test block/challenge tercatat.
- [ ] Log WAF tidak menyimpan token/query sensitif.
- [ ] Bukti tidak memuat PII/secret/token.

Env final: `DINSOS_WAF_EVIDENCE`, `DINSOS_WAF_TESTED_AT`.

## Security Review Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_SECURITY_REVIEW_EVIDENCE` |
| PIC/reviewer | `TBD_SECURITY_REVIEW_PIC` |
| Completed at | `YYYY-MM-DD` |
| Branch/tag reviewed | `TBD_RELEASE_REF` |
| Critical findings | `0` |
| High findings | `0` |
| Medium/Low policy | `TBD_ACCEPT_RISK_POLICY` |
| Composer audit at | `YYYY-MM-DD` |
| NPM audit at | `YYYY-MM-DD` |
| Evidence storage | `TBD_EVIDENCE_STORAGE` |

Checklist:

- [ ] `/security-review` selesai untuk release ref.
- [ ] Critical = 0.
- [ ] High = 0.
- [ ] `composer audit` selesai.
- [ ] `npm audit --omit=dev` selesai.
- [ ] Bukti tidak memuat PII/secret/token.

Env final: `DINSOS_SECURITY_REVIEW_EVIDENCE`, `DINSOS_SECURITY_REVIEW_COMPLETED_AT`.
