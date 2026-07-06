# 11 — Domain Modules (target domain-partitioned)

> Referensi + target arsitektur. Disepakati: backend bergerak dari layout **layered** (default Laravel) ke **domain-partitioned** (`app/Domains/<Domain>/`). **Strategi: dokumentasi dulu, refactor bertahap** (lihat [`phases/08-domain-restructure.md`](phases/08-domain-restructure.md)). Tetap **satu modular monolith**, bukan microservices.

## Bounded context (7 domain + 2 shared)

| Modul | Tanggung jawab | Tabel/model utama |
|-------|----------------|-------------------|
| **Kependudukan** | Registri orang & rumah tangga, desil, flag difabel | `households`, `individuals`, `disabilities` |
| **Bansos** | Program & penyaluran bantuan | `bansos_programs`, `bansos_disbursements` |
| **Import** | Pipeline impor CSV (staging→commit) | `imports` (model `ImportBatch`), `import_rows` |
| **Identitas** | Auth, user staff, SSO, PIN, tautan/perangkat penerima | `users`, `recipient_links`, `recipient_devices`, `pin_credentials`, `recipient_check_logs` |
| **Publik** | Wajah baca publik: agregat + daftar masked | — (membaca Kependudukan + Bansos) |
| **CekStatus** | Self-service penerima (data sendiri) | — (membaca Bansos + Identitas) |
| **Audit** | Log append-only lintas-domain | `audit_logs` |
| **Support** *(kernel)* | Teknis bersama: PII (hash/mask), audit logger | — |
| **Wilayah** *(referensi)* | Geografi referensi | `kecamatan`, `kelurahan` |

## Target struktur folder

```
backend/app/
  Domains/
    Kependudukan/  { Controllers/ Models/ Requests/ Resources/ Services/ Policies/ }
    Bansos/        { Controllers/ Models/ Requests/ Resources/ Services/ Policies/ }
    Import/        { Controllers/ Models/ Services/ Actions/ Jobs/ }
    Identitas/     { Controllers/ Models/ Services/Sso/ Middleware/ }
    Publik/        { Controllers/ Resources/ Services/ }
    CekStatus/     { Controllers/ }
    Audit/         { Controllers/ Models/ }
  Support/         { Pii/ Audit/ }          # kernel teknis dipakai banyak domain
  Models/Wilayah/  { Kecamatan, Kelurahan } # referensi (atau Domains/Wilayah)
  Enums/           # enum dibagi ke domain pemiliknya saat refactor
  Http/Middleware/ # middleware global (auth, role, ability) tetap di sini
```

## Graf dependensi (acyclic — wajib dijaga)

```mermaid
flowchart TD
  Support["Support (Pii, Audit kernel)"]
  Wilayah["Wilayah (ref)"]
  Kependudukan --> Wilayah
  Kependudukan --> Support
  Bansos --> Kependudukan
  Import --> Kependudukan
  Import --> Bansos
  Identitas --> Kependudukan
  Identitas --> Support
  Publik --> Kependudukan
  Publik --> Bansos
  CekStatus --> Bansos
  CekStatus --> Identitas
  Audit --> Support
```

Aturan: panah hanya ke bawah (domain bergantung pada Kependudukan/Wilayah/Support, **tidak sebaliknya**). Tidak boleh ada siklus. `Audit` & `Support` adalah leaf yang dipakai semua.

## Peta file SAAT INI → modul target

| Modul | File saat ini |
|-------|---------------|
| **Kependudukan** | `Models/{Household,Individual,Disability}.php`; `Http/Controllers/Staff/{HouseholdController,IndividualController}.php`; `Http/Resources/Staff/*Household*,*Individual*`; `Enums/{DisabilityType,DisabilityLevel}.php` |
| **Bansos** | `Models/{BansosProgram,BansosDisbursement}.php`; `Http/Controllers/Staff/{BansosProgramController,BansosDisbursementController}.php`; `Enums/{BansosJenis,SumberDana,DisbursementStatus}.php` |
| **Import** | `Models/{ImportBatch,ImportRow}.php`; `Http/Controllers/Staff/ImportController.php`; `Services/Import/*`; `Actions/Import/StageImport.php`; `Jobs/CommitImportJob.php`; `Enums/{ImportJenis,ImportStatus}.php` |
| **Identitas** | `Models/{User,PinCredential,RecipientLink,RecipientDevice,RecipientCheckLog}.php`; `Http/Controllers/Auth/*`; `Http/Controllers/Staff/UserController.php`; `Services/Sso/*`; `Enums/{UserRole,LinkedVia}.php`; middleware ability/role |
| **Publik** | `Http/Controllers/Public/PublicController.php`; `Http/Resources/Public/*`; `Services/AggregationService.php` (lihat catatan) |
| **CekStatus** | `Http/Controllers/CekStatusController.php` |
| **Audit** | `Models/AuditLog.php`; `Http/Controllers/Staff/AuditController.php`; `Support/Audit/AuditLogger.php` |
| **Support** | `Support/Pii/{NikHasher,NameMasker}.php` |
| **Wilayah** | `Models/{Kecamatan,Kelurahan}.php`; `Http/Controllers/Staff/WilayahController.php` |

## Keputusan boundary yang harus diselesaikan

> **KEPUTUSAN DIBUTUHKAN — `AggregationService` + `Staff\DashboardController`.** `AggregationService` dipakai **dua** wajah: dashboard publik (Publik) **dan** dashboard staff (`Staff\DashboardController`). Pilih: (a) modul **Pelaporan** lintas-domain tersendiri, (b) taruh di Publik dan staff memanggilnya, atau (c) duplikasi query per wajah. Rekomendasi: (a) modul `Pelaporan` read-only yang bergantung pada Kependudukan+Bansos.

> **KEPUTUSAN DIBUTUHKAN — `recipient_check_logs`.** Log percobaan cek-status/binding: milik **Identitas** (auth/abuse) atau **CekStatus**? Rekomendasi: Identitas (sejajar PIN/lockout).

> **KEPUTUSAN DIBUTUHKAN — penegakan boundary.** Pakai konvensi folder saja, atau tambah alat (mis. Deptrac) untuk mencegah dependensi lintas-domain yang melanggar graf? Rekomendasi: mulai konvensi, tambah Deptrac di [`phases/04-production-hardening.md`](phases/04-production-hardening.md).

## Prinsip

- Tiap modul: **satu tujuan jelas**, antarmuka publik terdefinisi (Controller/Service), dapat diuji mandiri.
- Enkapsulasi: konsumen tak perlu baca internal modul lain; ubah internal tanpa merusak konsumen.
- Migrasi **tidak** mengubah perilaku/route/skema — hanya lokasi kode. Test tetap **286/286 hijau** tiap langkah.
