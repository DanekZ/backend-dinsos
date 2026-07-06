# Security Review Runbook

Status: draft operasional. Wajib final sebelum data nyata dan go-live.

## Tujuan

- `/security-review` branch rilis selesai.
- Temuan Critical/High = 0 sebelum production.
- `composer audit` dan `npm audit` punya bukti eksekusi terbaru.
- Bukti review tidak memuat secret, token, NIK, No.KK, atau alamat plaintext.

## Environment

```dotenv
DINSOS_SECURITY_REVIEW_COMPLETED_AT=
DINSOS_SECURITY_REVIEW_CRITICAL_FINDINGS=
DINSOS_SECURITY_REVIEW_HIGH_FINDINGS=
DINSOS_COMPOSER_AUDIT_COMPLETED_AT=
DINSOS_NPM_AUDIT_COMPLETED_AT=
DINSOS_SECURITY_REVIEW_EVIDENCE=TBD_SECURITY_REVIEW_EVIDENCE
DINSOS_SECURITY_REVIEW_RUNBOOK=docs/runbooks/security-review.md
```

## Preflight

```bash
cd backend
php artisan dinsos:security-review:check
php artisan dinsos:prod-config-check --force
```

Production wajib gagal bila review belum selesai, audit dependency belum
tercatat, referensi bukti kosong, runbook hilang, atau masih ada temuan Critical/High.

## Audit Dependency

Template: [`../evidence-templates/phase04-hardening.md`](../evidence-templates/phase04-hardening.md#security-review-evidence).

```bash
cd backend && composer audit
cd ../web && npm audit --omit=dev
```

Catat tanggal eksekusi ke env hanya setelah hasil diterima owner.

Referensi bukti review masuk `DINSOS_SECURITY_REVIEW_EVIDENCE`.

## KEPUTUSAN DIBUTUHKAN

- PIC security review.
- Format penyimpanan bukti review.
- Kebijakan accept risk untuk temuan Medium/Low.
