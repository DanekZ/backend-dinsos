# 05 — Data Model

> Referensi. Sumber: spec §7, `backend/app/Models/*`, `backend/database/migrations/*`. Kolom pasti = lihat migrasi; ringkasan di bawah definitif terhadap model yang ada.

## Daftar model (15)

`AuditLog` · `BansosDisbursement` · `BansosProgram` · `Disability` · `Household` · `ImportBatch` · `ImportRow` · `Individual` · `Kecamatan` · `Kelurahan` · `PinCredential` · `RecipientCheckLog` · `RecipientDevice` · `RecipientLink` · `User`

## Per kelompok

### Referensi / geografi
- **`kecamatan`** (3) · **`kelurahan`** (15, FK → `kecamatan`). Di-seed (`BontangGeographySeeder`).

### Inti orang / rumah tangga (domain Kependudukan)
- **`households`** — `no_kk` (**encrypted** + `no_kk_hash` `UNIQUE`), `kelurahan_id`, `alamat` (**encrypted**), `desil` (1–10), `source_import_id`.
- **`individuals`** — `nik` (**encrypted**) + `nik_hash` (`UNIQUE`), `nama`, `tgl_lahir`, `jenis_kelamin`, `household_id`, `hubungan_keluarga`, `is_difabel`, `source_import_id`.
- **`disabilities`** — `individual_id`, `jenis` (enum `DisabilityType`), `tingkat` (enum `DisabilityLevel`), `keterangan`.

### Bansos (domain Bansos)
- **`bansos_programs`** — `nama`, `jenis` (enum `BansosJenis`: PKH/BPNT-Sembako/BLT/PBI-JK/dst), `sumber_dana` (enum `SumberDana`: APBN/APBD prov/APBD kota), `periode_mulai`, `aktif`.
- **`bansos_disbursements`** — `program_id`, `individual_id`|`household_id`, `periode`, `nominal`, `status` (enum `DisbursementStatus`: disalurkan/pending/gagal/dibatalkan), `tanggal_salur`, `metode`, `source_import_id`.

### Identitas / linking (domain Identitas)
- **`users`** (staff) — `sso_sub` (nullable utk break-glass), `nama`, `email` (nullable), `role` (enum `UserRole`, cache mapping SSO), `kelurahan_scope` (nullable), `is_break_glass`, `aktif`.
- **`recipient_links`** — `user_id`, `sso_sub`, `nik_hash` (`UNIQUE`), `linked_via` (enum `LinkedVia`: auto|manual), `verified_at`.
- **`recipient_devices`** — `sso_sub`, `fcm_token`, `verified_at` (targeting push — dipakai Plan 6).
- **`pin_credentials`** — PIN ter-hash, `failed_attempts`, lockout (fallback NIK+PIN).
- **`recipient_check_logs`** — `nik_hash`, `sso_sub`, `ip`, `success`, `created_at` (rate-limit / deteksi abuse cek-status & binding).

### Operasional
- **`imports`** (model `ImportBatch`) — `file` (path R2/storage), `jenis` (enum `ImportJenis`: bansos/desil/difabel), `uploader_id`, `status` (enum `ImportStatus`: uploaded→validating→preview→committed/failed), `total_rows`, `ok_rows`, `error_rows`, `error_report`.
- **`import_rows`** (staging) — `import_id`, `row_no`, `raw_json`, `errors`, `is_valid`.
- **`audit_logs`** — `actor_sub` (+ nik/nip bila ada), `action`, `entity`, `entity_id`, `before_json`, `after_json`, `ip`, `created_at`. **Append-only, tanpa PII plaintext.**

## Enkripsi PII & hash deterministik (kritis)

| Kolom plaintext | Penyimpanan | Lookup/dedup |
|-----------------|-------------|--------------|
| `individuals.nik` | encrypted cast | `nik_hash = HMAC-SHA256(nik, pepper)` `UNIQUE` |
| `households.no_kk` | encrypted cast | `no_kk_hash = HMAC-SHA256(no_kk, pepper)` `UNIQUE` |
| `households.alamat` | encrypted cast | — |

- **Pepper** (`DINSOS_PII_PEPPER`) di secret store, **tidak pernah di repo**. `NikHasher` **throw** `RuntimeException` bila pepper kosong (fail-fast).
- Hash deterministik membuat NIK/KK **tak pernah muncul di `WHERE`/indeks** plaintext, tapi tetap bisa di-lookup & dedup impor.
- Model hook (`Individual::booted`, `Household::booted`) mengisi hash on save, **null-safe**.
- Implementasi: `backend/app/Support/Pii/NikHasher.php`, `NameMasker.php`.

## Lineage data (transparansi)

Setiap baris inti FK ke `source_import_id` + punya `periode` → angka publik manapun **dapat direproduksi ke sumber impor**. Audit log = tulang punggung akuntabilitas.

## Relasi (ringkas)

```mermaid
erDiagram
  KECAMATAN ||--o{ KELURAHAN : punya
  KELURAHAN ||--o{ HOUSEHOLDS : lokasi
  HOUSEHOLDS ||--o{ INDIVIDUALS : anggota
  INDIVIDUALS ||--o{ DISABILITIES : difabel
  BANSOS_PROGRAMS ||--o{ BANSOS_DISBURSEMENTS : program
  INDIVIDUALS ||--o{ BANSOS_DISBURSEMENTS : penerima
  HOUSEHOLDS ||--o{ BANSOS_DISBURSEMENTS : penerima
  USERS ||--o{ RECIPIENT_LINKS : tautan
  IMPORT_BATCHES ||--o{ IMPORT_ROWS : staging
```

> **KEPUTUSAN DIBUTUHKAN:** kebijakan **retensi data** & arsip (mis. data periode lama) belum didefinisikan — wajib untuk UU PDP. Lihat [`phases/06-uu-pdp-compliance.md`](phases/06-uu-pdp-compliance.md).
