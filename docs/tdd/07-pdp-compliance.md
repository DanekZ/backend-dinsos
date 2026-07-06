# TDD — UU PDP Compliance

> Berlaku untuk Phase 06. Tujuan: kontrol PDP bisa diverifikasi, bukan cuma tertulis.

## Scope

- Privacy notice portal publik dan binding warga.
- Retention job/command untuk data lama.
- Audit akses berkala.
- Secret/pepper config gate.
- API hak subjek data.

## Test wajib

| Perubahan | Test |
|---|---|
| Notice publik | Feature/component test teks notice muncul |
| Binding warga | Feature/component test notice muncul sebelum submit + API wajib versi notice aktif |
| Retention job | Feature test dry-run, filter periode, tidak hapus tanpa approval |
| Audit akses | Feature test report tidak berisi PII plaintext |
| Secret config | Unit/config test fail-fast saat secret wajib kosong + prod config command |
| Hak subjek data | Feature test own-data scope, catatan terenkripsi, audit tanpa PII |
| PDP operational gate | Prod config check gagal bila DPO, dasar hukum, retensi, audit access, secret store, PDN evidence, atau SLA hak subjek masih kosong/placeholder |
| PDP evidence templates | `docs/evidence-templates/phase06-pdp-operational.md` memuat DPO, legal basis, retensi, audit akses, secret/pepper, PDN, dan SLA hak subjek |
| Evidence template field guard | Template evidence gagal test bila meminta field raw PII/secret |

## Gate privasi

- Public endpoint tetap tanpa NIK, No.KK, alamat, token.
- Retention report tidak boleh menulis PII plaintext.
- Retention command menolak `source_import_id` non-integer/0 sebelum hitung data.
- Audit review export hanya hash/id internal dan metadata.
- Audit review meredaksi 16 digit meski dipisah spasi, tanda hubung, atau titik.
- Data-right note menolak NIK/No.KK lengkap meski dipisah spasi/tanda hubung.
- Data-right response/OpenAPI tidak mengekspos `nik_hash`, `user_id`, atau `resolved_by`.
- Data-right staff queue filter `status`/`type`/`per_page` teruji dan input invalid 422.
- Prod config check menolak DPO, dasar hukum, nilai retensi, owner audit, secret store, bukti PDN, dan SLA hak subjek kosong/placeholder.
- Prod config check output hanya boleh menampilkan blocker env key stabil, bukan nilai `TBD_*` atau raw config.
- Prod config check menolak notice draft/TBD/teks kosong.
- Prod config check menolak import disk `s3` tanpa konfigurasi object storage lengkap.
- Prod config check menolak placeholder object storage bucket/endpoint.
- Test pakai data sintetis saja.
- Evidence template tidak boleh meminta NIK, No.KK, alamat, token, secret, atau pepper; dikunci `OperationalEvidenceTemplatesTest`.

## Batas implementasi

- Jangan buat UI admin retensi sebelum nilai retensi diputuskan.
- Jangan hard-code masa simpan di kode.
- Jangan bikin rotasi pepper otomatis.
- Buat command dry-run dulu; delete production setelah approval flow jelas.

## Command gate

```bash
cd backend && vendor/bin/pest tests/Feature/Documentation/PdpComplianceDocsTest.php tests/Feature/Privacy/RetentionDryRunCommandTest.php tests/Feature/Privacy/AccessReviewReportCommandTest.php tests/Feature/Privacy/ProductionConfigCheckCommandTest.php tests/Feature/Privacy/DataRightRequestApiTest.php tests/Unit/Support/Pii/NikHasherTest.php
```

Tambahkan test area spesifik saat implementasi UI/job/API baru dimulai.
