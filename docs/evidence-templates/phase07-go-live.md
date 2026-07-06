# Phase07 Go-Live Evidence Templates

> Template bukti cutover production. Simpan hasil final di arsip DinSos/private evidence store. Git hanya menyimpan format kosong ini.

## Aturan bukti

- Jangan tulis NIK, No.KK, alamat, token, secret, cookie, pepper, atau query callback.
- Evidence ref gunakan format stabil, mis. `golive-cutover-YYYY-MM-DD`.
- Screenshot wajib crop status/checklist saja.
- Data nyata hanya boleh dipakai setelah PDP, hardening, backup, monitoring, WAF, SSO, dan smoke staging lulus.
- Nilai `TBD_*` berarti belum boleh go-live.

## Cutover Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_CUTOVER_EVIDENCE` |
| Release ref/tag | `TBD_RELEASE_REF` |
| Cutover window | `YYYY-MM-DD HH:mm..HH:mm WITA` |
| PIC cutover | `TBD_CUTOVER_PIC` |
| PIC approval | `TBD_APPROVER` |
| DNS/Cloudflare change ref | `TBD_DNS_CHANGE_REF` |
| Migration result ref | `TBD_MIGRATION_EVIDENCE` |
| Queue/scheduler check ref | `TBD_WORKER_EVIDENCE` |

Checklist:

- [ ] Release ref/tag final disetujui.
- [ ] Maintenance window disetujui.
- [ ] DNS/Cloudflare target production aktif.
- [ ] `php artisan migrate --force` berhasil.
- [ ] Queue worker aktif.
- [ ] Scheduler aktif.
- [ ] Bukti tidak memuat PII/secret/token.

Env final: `DINSOS_CUTOVER_EVIDENCE`.

## Rollback Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_ROLLBACK_EVIDENCE` |
| Previous release ref/tag | `TBD_PREVIOUS_RELEASE_REF` |
| DB snapshot ref | `TBD_DB_SNAPSHOT_REF` |
| Image/artifact ref | `TBD_PREVIOUS_IMAGE_REF` |
| Rollback owner | `TBD_ROLLBACK_PIC` |
| Rollback tested at | `YYYY-MM-DD` |
| Migration revert note | `TBD_MIGRATION_REVERT_NOTE` |

Checklist:

- [ ] Image/artifact versi sebelumnya tersedia.
- [ ] Snapshot DB pra-cutover tersedia.
- [ ] Prosedur DNS/proxy rollback tertulis.
- [ ] Migrasi DB punya catatan forward-only/revert.
- [ ] Pepper tetap sama antar release.
- [ ] Bukti tidak memuat PII/secret/token.

Env final: `DINSOS_ROLLBACK_EVIDENCE`.

## Production Smoke Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_PROD_SMOKE_EVIDENCE` |
| Tested at | `YYYY-MM-DD HH:mm WITA` |
| Tester | `TBD_TESTER` |
| Public dashboard | `TBD_PUBLIC_DASHBOARD_RESULT` |
| Staff login SSO | `TBD_STAFF_LOGIN_RESULT` |
| Warga login SSO/PIN | `TBD_WARGA_LOGIN_RESULT` |
| Cek-status | `TBD_CEK_STATUS_RESULT` |
| Import smoke | `TBD_IMPORT_SMOKE_RESULT` |

Checklist:

- [ ] Dashboard publik tampil.
- [ ] Daftar publik tetap masked.
- [ ] Login staff via SSO berhasil.
- [ ] Login warga via SSO/PIN berhasil.
- [ ] Cek-status berhasil tanpa membocorkan PII.
- [ ] Satu impor kecil berhasil.
- [ ] Bukti tidak memuat PII/secret/token.

Env final: `DINSOS_PROD_SMOKE_EVIDENCE`.

## Data Onboarding Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_DATA_ONBOARDING_EVIDENCE` |
| Source data ref | `TBD_SOURCE_DATA_REF` |
| Source owner | `TBD_SOURCE_OWNER` |
| Import type | `bansos/desil/difabel` |
| Import completed at | `YYYY-MM-DD HH:mm WITA` |
| Source import id | `TBD_SOURCE_IMPORT_ID` |
| Validation summary ref | `TBD_VALIDATION_SUMMARY_REF` |
| Public aggregate check ref | `TBD_PUBLIC_AGGREGATE_EVIDENCE` |

Checklist:

- [ ] File sumber berasal dari kanal resmi.
- [ ] Format CSV sesuai adapter saat ini.
- [ ] Preview/validasi impor lulus.
- [ ] Commit impor berhasil.
- [ ] Angka publik tertelusur ke `source_import_id`.
- [ ] Fixture sintetis tidak ada di production.
- [ ] Bukti tidak memuat PII/secret/token.

Env final: `DINSOS_DATA_ONBOARDING_EVIDENCE`, `DINSOS_GOLIVE_EVIDENCE_TEMPLATE`.
