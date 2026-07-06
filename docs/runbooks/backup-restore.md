# Backup & Restore Runbook

Status: draft operasional. Jangan pakai data nyata sebelum keputusan provider dan bukti restore staging tersedia.

## Tujuan

- Backup PostgreSQL terenkripsi otomatis.
- Restore diuji berkala di staging.
- Bukti restore tidak memuat PII plaintext.

## Preflight

```bash
cd backend
php artisan dinsos:backup:restore-check
```

Command wajib `ready=true` sebelum data production nyata masuk.

## Environment

```dotenv
DINSOS_BACKUP_PROVIDER=TBD_BACKUP_PROVIDER
DINSOS_BACKUP_ENCRYPTED=false
DINSOS_BACKUP_SCHEDULE=
DINSOS_BACKUP_RETENTION_DAYS=
DINSOS_BACKUP_RESTORE_TESTED_AT=
DINSOS_BACKUP_RESTORE_EVIDENCE=TBD_BACKUP_RESTORE_EVIDENCE
DINSOS_BACKUP_RUNBOOK=docs/runbooks/backup-restore.md
```

## Evidence Minimum

Template: [`../evidence-templates/phase04-hardening.md`](../evidence-templates/phase04-hardening.md#backup-restore-evidence).

- Provider backup final.
- Enkripsi backup aktif.
- Jadwal backup otomatis.
- Retensi backup final.
- Tanggal uji restore staging terakhir.
- Referensi bukti restore masuk `DINSOS_BACKUP_RESTORE_EVIDENCE`.
- Hasil smoke test setelah restore: migrasi terbaca, dashboard publik jalan, data publik tetap masked.

## Restore Staging

1. Ambil backup terenkripsi dari provider final.
2. Restore ke database staging kosong.
3. Set secret staging, termasuk `DINSOS_PII_PEPPER` yang sesuai data backup.
4. Jalankan `php artisan migrate --force`.
5. Jalankan `php artisan dinsos:prod-config-check --force`.
6. Jalankan smoke test API publik dan staff.
7. Simpan bukti restore tanpa NIK, No.KK, alamat, token, atau secret.

## KEPUTUSAN DIBUTUHKAN

- `DINSOS_BACKUP_PROVIDER`.
- Retensi backup.
- Jadwal backup.
- PIC restore drill.
- Lokasi penyimpanan bukti restore.
