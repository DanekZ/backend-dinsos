# 01 — Project Overview

> Referensi. Sumber: README repo, `docs/superpowers/specs/2026-06-25-dinsos-bontang-transparansi-design.md` §1–§3.

## Apa ini

Aplikasi **transparansi penyaluran Bantuan Sosial** untuk **Dinas Sosial (DinSos) Kota Bontang**. Tujuan utama: membuka data bantuan sosial agar akuntabel ke warga, sambil melindungi data pribadi sesuai **UU No. 27/2022 (PDP)**.

Semua data berasal dari **DTKS / SIKS-NG** (data kesejahteraan sosial nasional), masuk lewat **impor CSV** (jalur utama) atau CRUD manual.

## Tiga domain transparansi

| Domain | Isi | Basis |
|--------|-----|-------|
| **Penyaluran Bansos** | Siapa menerima apa, di mana, berapa, program apa | `bansos_disbursements` |
| **Data Desil** | Peringkat desil kesejahteraan (Desil 1 = 10% termiskin … Desil 10) — dasar penyasaran | kolom `desil` pada `households` |
| **Data Difabel** | Registri penyandang disabilitas + bantuan yang diterima | `disabilities` |

## Untuk siapa (3 audiens, 3 tier akses)

| Audiens | Tier | Melihat |
|---------|------|---------|
| Publik / warga (anonim) | **Public** | Dashboard agregat + daftar penerima **disamarkan**. Tanpa PII. |
| Penerima manfaat (warga login) | **Penerima** | Data dirinya sendiri + riwayat penyaluran + status. |
| Staff DinSos | **Staff** | Data lengkap, dibatasi peran (Admin/Operator/Viewer). |

Detail peran: [`03-roles-and-access-tiers.md`](03-roles-and-access-tiers.md).

## Nilai inti produk

1. **Transparansi** — angka publik dapat dilacak balik ke sumber impor (`source_import_id` + `periode`).
2. **Privasi by construction** — tier publik **secara struktural** tidak punya field PII (bukan filter runtime yang bisa di-bypass). Lihat [`09-privacy-and-security.md`](09-privacy-and-security.md).
3. **Akuntabilitas** — setiap perubahan & setiap pengecekan tercatat di audit log tanpa PII plaintext.

## Scope & non-goals (YAGNI)

**In scope:** REST API (Laravel), Vue SPA (portal publik + admin staff), Flutter Android (warga), ketiga domain data, pipeline impor, integrasi SSO.

**Non-goals (eksplisit, jangan dibangun):**
- App **iOS** (Android saja siklus ini).
- Modul **pengaduan/complaint**.
- Tarik **API SIKS-NG/DTKS live** langsung (hanya disiapkan sebagai interface adapter opsional; impor manual = jalur nyata).
- DinSos menerbitkan password sendiri untuk user normal (identitas didelegasikan ke SSO; kecuali **satu** admin break-glass yang di-seed).

## Glosarium singkat

- **Bansos** — Bantuan Sosial. **DTKS** — Data Terpadu Kesejahteraan Sosial. **SIKS-NG** — Sistem Informasi Kesejahteraan Sosial Next Generation.
- **Desil** — peringkat 1–10 tingkat kesejahteraan rumah tangga.
- **Penerima manfaat** — individu/keluarga yang menerima bansos.
- **PII** — Personally Identifiable Information (NIK, No.KK, alamat, tgl lahir).
- **`nik_hash`** — HMAC-SHA256(nik, pepper) deterministik untuk lookup/dedup tanpa menyimpan NIK plaintext di indeks.
- **Tier** — level akses data (Public / Penerima / Staff).
- **BFF** — Backend-for-Frontend; backend Laravel memegang token SSO, SPA tidak.
