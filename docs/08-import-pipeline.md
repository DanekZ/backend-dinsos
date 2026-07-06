# 08 — Import Pipeline (CSV)

> Referensi. Sumber: spec §9, `backend/app/Services/Import/*`, `backend/app/Actions/Import/*`, `backend/app/Jobs/CommitImportJob.php`, `backend/app/Http/Controllers/Staff/ImportController.php`, progress SDD Plan 1 (Task 13–14) & Plan 2 (Task 10) & Plan 3 (Task 11).

Impor file adalah **jalur data utama** (bukan tarik API SIKS-NG live). Tiga jenis: `bansos` / `desil` / `difabel`.

## Alur (4 langkah, commit valid-saja)

```mermaid
flowchart LR
  U["Upload file<br/>POST /staff/imports"] --> S["Stage<br/>POST /{batch}/stage"]
  S --> P["Preview + diff<br/>GET /{batch}"]
  P --> C["Commit (queued)<br/>POST /{batch}/commit"]
  C --> T[("Tabel inti<br/>+ source_import_id")]
```

1. **Upload** → simpan file (path storage/R2), pilih `jenis`. Status `uploaded`. Audit dicatat.
2. **Stage** → parse ke `import_rows` (staging); **validasi per-baris**: NIK 16 digit, tanggal valid, desil 1–10, kelurahan cocok, field wajib. Tandai `is_valid` per baris. Status → `preview`.
3. **Preview + diff** → baris baru vs update (dedup by `nik_hash` / `no_kk_hash`); baris error ditandai; laporan error dapat diunduh.
4. **Commit** → **commit baris valid saja** (bukan all-or-nothing) + laporan error; upsert ke tabel inti, lekatkan `source_import_id`, tulis audit. File besar → **queue job** (`CommitImportJob`).

## Komponen

| Komponen | File | Peran |
|----------|------|-------|
| Adapter interface | `Services/Import/DataSourceAdapter.php` | Kontrak sumber data |
| Adapter CSV | `Services/Import/CsvImportAdapter.php` | Default (CSV via `league/csv`) |
| Validator | `Services/Import/ImportValidator.php` | Validasi per-baris, **instance-scoped** (no static cache) |
| Committer | `Services/Import/ImportCommitter.php` | Upsert + dedup deterministik |
| Stage action | `Actions/Import/StageImport.php` | Parse → staging |
| Commit job | `Jobs/CommitImportJob.php` | Eksekusi commit async |
| HTTP | `Http/Controllers/Staff/ImportController.php` | upload/stage/preview/list/commit |
| Wizard UI | `web/src/views/imports/ImportWizardView.vue` | upload → stage → preview → commit |

## Dedup & integritas (kritis, dari review Plan 1)

- **Household** dedup by `no_kk_hash` deterministik (no_kk encrypted tak queryable). `UNIQUE(no_kk_hash)`.
- **Individual** dedup by `nik_hash`. `UNIQUE(nik_hash)`.
- Guard status: stage diblok pada batch `Committed`/`Failed`; commit hanya pada `Preview` (cegah kehilangan data).

## SIKS-NG (masa depan, tidak memblok MVP)

Disiapkan sebagai `DataSourceAdapter` opsional: default `CsvImportAdapter`; `SiksNgApiAdapter` masa depan mengimplementasi kontrak sama.

## Batasan saat ini

- Adapter **CSV-only** via `league/csv`; upload hanya menerima `.csv`/`.txt`, `.xlsx` ditolak.
- **Column-mapping UI** (spec §9 langkah 2: map header file → field, simpan template per sumber) — **belum dibangun**.

> **KEPUTUSAN DIBUTUHKAN:** dukung `.xlsx` native (butuh lib pembaca xlsx) atau wajibkan ekspor CSV dari SIKS-NG? Pengaruh ke onboarding data nyata di [`phases/07-go-live-runbook.md`](phases/07-go-live-runbook.md).
