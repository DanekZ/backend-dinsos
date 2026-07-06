# Phase06 PDP Operational Evidence Templates

> Template keputusan legal/operasional UU PDP. Jangan mengarang nilai. Selama field `TBD_*` masih ada, data nyata belum boleh masuk.

## Aturan bukti

- Simpan bukti final di arsip DinSos/private evidence store.
- Jangan tulis NIK, No.KK, alamat, token, secret, pepper, cookie, atau data disabilitas individu.
- Gunakan data sintetis untuk screenshot dan uji.
- Evidence ref saja yang boleh masuk `.env`, mis. `pdp-retention-YYYY-MM-DD`.

## DPO Contact Record

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_DPO_EVIDENCE` |
| Pengendali data | `DinSos Kota Bontang` |
| DPO/pejabat PDP | `TBD_DINSOS_DPO_NAME` |
| Jabatan/unit | `TBD_DINSOS_DPO_UNIT` |
| Kanal email/telp/surat | `TBD_DINSOS_DPO_CONTACT` |
| Disetujui oleh | `TBD_APPROVER` |
| Disetujui at | `YYYY-MM-DD` |

Checklist:

- [ ] Kontak tampil di privacy notice.
- [ ] Kanal bisa menerima request warga.
- [ ] Bukti tidak memuat data pribadi warga.

## Legal Basis Record

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_LEGAL_BASIS_EVIDENCE` |
| Dasar pemrosesan portal publik | `TBD_LEGAL_BASIS_PUBLIC` |
| Dasar pemrosesan cek status | `TBD_LEGAL_BASIS_CHECK_STATUS` |
| Dasar pemrosesan binding warga | `TBD_LEGAL_BASIS_BINDING` |
| Dasar pemrosesan data difabel | `TBD_LEGAL_BASIS_DISABILITY` |
| Versi privacy notice | `TBD_PRIVACY_NOTICE_VERSION` |
| Disetujui oleh | `TBD_APPROVER` |
| Disetujui at | `YYYY-MM-DD` |

Checklist:

- [ ] Notice portal final bukan draft.
- [ ] Notice binding final bukan draft.
- [ ] Dasar pemrosesan disetujui DinSos/legal.

## Retention Decision Sheet

| Kategori data | Nilai keputusan | Evidence |
|---|---|---|
| Master penerima/rumah tangga | `TBD_RETENSI_MASTER_PENERIMA` | `TBD_RETENTION_EVIDENCE` |
| Riwayat penyaluran | `TBD_RETENSI_PENYALURAN` | `TBD_RETENTION_EVIDENCE` |
| File impor/staging/source | `TBD_RETENSI_IMPORT` | `TBD_RETENTION_EVIDENCE` |
| Audit log akses/perubahan | `TBD_RETENSI_AUDIT` | `TBD_RETENTION_EVIDENCE` |
| Backup terenkripsi | `TBD_RETENSI_BACKUP` | `TBD_RETENTION_EVIDENCE` |

Checklist:

- [ ] `php artisan dinsos:retention:dry-run --periode=YYYY-MM --source-import-id=ID` berhasil.
- [ ] Mekanisme approval penghapusan produksi tertulis.
- [ ] Bukti dry-run tidak memuat PII plaintext.

## Access Audit Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_ACCESS_AUDIT_EVIDENCE` |
| Interval review | `TBD_AUDIT_ACCESS_INTERVAL` |
| Owner review | `TBD_AUDIT_ACCESS_OWNER` |
| Period covered | `YYYY-MM-DD..YYYY-MM-DD` |
| Report command | `php artisan dinsos:audit-access:review --since=YYYY-MM-DD` |
| Findings | `TBD_ACCESS_AUDIT_FINDINGS` |
| Follow-up owner | `TBD_FOLLOW_UP_OWNER` |

Checklist:

- [ ] Staff aktif sesuai jabatan.
- [ ] Role admin/operator/viewer sesuai kebutuhan.
- [ ] Akun keluar/mutasi nonaktif.
- [ ] Token/device mencurigakan dicabut.
- [ ] Bukti review tidak memuat PII plaintext.

## Secret/Pepper Policy Record

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_SECRET_POLICY_EVIDENCE` |
| Secret store prod | `TBD_SECRET_STORE` |
| Secret owner | `TBD_SECRET_OWNER` |
| Rotation policy | `TBD_SECRET_ROTATION_POLICY` |
| Pepper owner | `TBD_PII_PEPPER_OWNER` |
| Pepper rotation policy | `TBD_PEPPER_ROTATION_POLICY` |
| Break-glass policy | `TBD_BREAK_GLASS_POLICY` |

Checklist:

- [ ] `APP_KEY` dari secret store.
- [ ] `DINSOS_PII_PEPPER` dari secret store.
- [ ] SSO/DB/object storage secrets dari secret store.
- [ ] Tidak ada secret di git/log/screenshot/tiket.
- [ ] Pepper rotation hanya lewat migrasi dual-hash terencana.

## PDN Residency Evidence

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_PDN_EVIDENCE` |
| Compute region | `TBD_COMPUTE_REGION_ID` |
| DB region | `TBD_DB_REGION_ID` |
| Object storage region | `TBD_OBJECT_STORAGE_REGION_ID` |
| Provider contract/ref | `TBD_PROVIDER_CONTRACT_REF` |
| Verified by | `TBD_PDN_VERIFIER` |
| Verified at | `YYYY-MM-DD` |

Checklist:

- [ ] Compute berada di Indonesia/PDN.
- [ ] Database berada di Indonesia/PDN.
- [ ] Object storage berada di Indonesia/PDN.
- [ ] Backup location sesuai kebijakan DinSos/legal.

## Data Right SLA Record

| Field | Nilai |
|---|---|
| Evidence ref | `TBD_DATA_RIGHT_SLA_EVIDENCE` |
| Owner unit | `TBD_DATA_RIGHT_OWNER` |
| SLA akses | `TBD_DATA_RIGHT_ACCESS_SLA` |
| SLA koreksi | `TBD_DATA_RIGHT_CORRECTION_SLA` |
| SLA keberatan | `TBD_DATA_RIGHT_OBJECTION_SLA` |
| Escalation channel | `TBD_DATA_RIGHT_ESCALATION` |

Checklist:

- [ ] API request hak subjek tersedia.
- [ ] Staff queue tersedia.
- [ ] Alur offline/eskalasi tertulis.
- [ ] Bukti uji memakai data sintetis.
