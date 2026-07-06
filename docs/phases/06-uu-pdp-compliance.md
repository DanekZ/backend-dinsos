# Phase 06 — Kepatuhan UU PDP (operasional)

> **Memblok rilis: Ya** (legal — data warga riil). Sumber: spec §5 & §10. Kontrol **teknis** sebagian sudah ada (enkripsi, masking, audit — lihat [`../09-privacy-and-security.md`](../09-privacy-and-security.md)); fase ini menutup kontrol **operasional/legal**.

## Dasar

**UU No. 27/2022 (PDP).** NIK & data disabilitas = *data pribadi bersifat spesifik*. Aplikasi memproses data warga DTKS → kewajiban pengendali data.

Artefak operasional fase ini: [`../12-pdp-operational-controls.md`](../12-pdp-operational-controls.md). Template evidence: [`../evidence-templates/phase06-pdp-operational.md`](../evidence-templates/phase06-pdp-operational.md). TDD gate: [`../tdd/07-pdp-compliance.md`](../tdd/07-pdp-compliance.md).

## Kontrol yang harus terpenuhi (spec §10)

| Kontrol | Status teknis | Pekerjaan operasional |
|---------|---------------|----------------------|
| **Data minimization** | ✅ tier publik tanpa PII by construction | Tinjau tiap field publik tetap minimal |
| **Enkripsi PII at-rest** | ✅ NIK/KK/alamat encrypted + pepper | Pastikan pepper di secret store prod, rotasi terdokumentasi |
| **Hak akses subjek** (penerima lihat data sendiri) | ⚠️ cek-status own-data + API permintaan hak subjek tersedia; prod check blokir SLA/owner kosong | Tetapkan SLA, owner, dan alur koreksi final |
| **Consent notice** | ⚠️ API draft tersedia; binding wajib kirim `privacy_notice_version` aktif; prod check blokir notice `draft-*`/`TBD_*`/teks kosong | Tampilkan **pemberitahuan privasi** di portal + saat binding |
| **Retention policy** | ⚠️ dry-run command tersedia; prod check blokir nilai retensi `TBD_*`/kosong | Definisikan masa simpan & arsip/penghapusan data periode lama |
| **Data residency Indonesia (PDN)** | ⚠️ prod check blokir bukti region compute/DB/object storage kosong | Hosting + DB + R2 di region Indonesia (fase 03) |
| **Audit trail** | ⚠️ report agregat tersedia + redaksi action berisi NIK/No.KK; prod check blokir interval/owner kosong | Prosedur tinjauan akses berkala |
| **Secret/pepper policy** | ⚠️ fail-fast pepper kosong + prod config check blokir secret store/owner rotasi kosong; secret store prod belum | Secret store, rotasi secret, dan rotasi pepper terdokumentasi |

## Pekerjaan konkret

1. **Pemberitahuan privasi.** API draft tersedia; finalkan teks di [`../12-pdp-operational-controls.md`](../12-pdp-operational-controls.md), lalu tampilkan di portal publik & binding warga.
2. **Kebijakan retensi.** Dry-run tersedia via `php artisan dinsos:retention:dry-run`; isi nilai `TBD_RETENSI_*` sebelum penghapusan/arsip produksi.
3. **Audit akses berkala.** Report agregat tersedia via `php artisan dinsos:audit-access:review`; tetapkan interval, owner, checklist, dan bukti review tanpa PII plaintext.
4. **Secret/pepper policy.** Jalankan `php artisan dinsos:prod-config-check --force`; pastikan `APP_DEBUG=false`, `DINSOS_PII_PEPPER`, `APP_KEY`, SSO secret, DB secret, FCM key via secret store; pastikan notice final bukan `draft-*`/`TBD_*`; rotasi pepper hanya lewat migrasi dual-hash.
5. **Residensi data (PDN).** Pastikan compute + Postgres + object storage di Indonesia (keputusan infra fase 03).
6. **Hak subjek data.** API tersedia: warga ajukan `POST /api/penerima/data-right-requests`, staff review via `/api/staff/data-right-requests`; SLA/owner final tetap keputusan DinSos.
7. **Peran pengendali/prosesor + DPO.** Dokumentasikan siapa pengendali (DinSos Bontang) & kontak.

## Definition of Done

- [ ] Pemberitahuan privasi tayang di portal + langkah binding.
- [ ] Kebijakan retensi tertulis + mekanisme teknis penghapusan/arsip.
- [ ] Audit akses berkala punya jadwal, owner, checklist, dan bukti review.
- [ ] Secret/pepper policy diterapkan; tidak ada secret production di repo/log.
- [ ] Compute + DB + R2 terbukti di region Indonesia (PDN).
- [ ] Alur hak subjek (koreksi/keberatan) terdefinisi + teruji.
- [ ] Dokumen peran pengendali data + kontak DPO tersedia.

> **KEPUTUSAN DIBUTUHKAN:** ini wilayah **kebijakan/legal** — owner/DinSos menentukan masa retensi, identitas DPO, dan alur koreksi. Jangan mengarang nilai (mis. "simpan 5 tahun"); tandai dan minta keputusan.
