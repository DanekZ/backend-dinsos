# Phase 08 — Domain Restructure (layered → domain-partitioned)

> **Memblok rilis: Tidak** (refactor internal; perilaku tak berubah). Strategi disepakati: **dokumentasi dulu (selesai di [`../11-domain-modules.md`](../11-domain-modules.md)), refactor bertahap di sini**, TDD, **286 test tetap hijau tiap langkah**. Bisa dikerjakan paralel kapan saja, tapi hindari bentrok dengan fase yang menyentuh banyak file (fase 01).

## Tujuan

Pindahkan kode backend dari layout **layered** (`app/Http`, `app/Models`, `app/Services`) ke **domain-partitioned** (`app/Domains/<Domain>/`) sesuai graf di [`../11-domain-modules.md`](../11-domain-modules.md). **Hanya lokasi kode** yang berubah — route, skema DB, dan perilaku **tidak**.

## Prinsip keselamatan

1. **Test sebagai jaring.** Jalankan `vendor/bin/pest` (286/286) **sebelum & sesudah** tiap langkah. Wajib `migrate:fresh` (pelajaran Plan 4: schema-dump menutupi bug urutan migrasi).
2. **Per-domain, bukan big-bang.** Satu modul per langkah/commit. Urutan dari leaf → akar agar dependensi aman: **Support → Wilayah → Kependudukan → Bansos → Import → Identitas → Publik → CekStatus → Audit**.
3. **Tanpa perubahan perilaku** dalam langkah yang sama (rename/move murni). Refactor logika (jika ada) = langkah terpisah.
4. **PSR-4 namespace** mengikuti folder: `App\Domains\Bansos\...`. Update `composer.json` autoload bila perlu + `composer dump-autoload`.

## Langkah per modul (pola)

Untuk tiap domain (mulai dari leaf):

1. Buat `app/Domains/<Domain>/` dengan subfolder sesuai peran.
2. **Pindahkan** kelas (Models/Controllers/Services/Resources/Requests/Enums milik domain) + perbarui namespace.
3. Perbarui semua **referensi import** (use statements) di seluruh kode + test.
4. Perbarui **`routes/api.php`** (FQCN controller baru) — path route **tidak** berubah.
5. `composer dump-autoload` → `php artisan migrate:fresh --env=testing` → `vendor/bin/pest`.
6. Commit: `refactor(domain): pindah <Domain> ke app/Domains` (hijau, no behavior change).

## Keputusan boundary (selesaikan dulu — dari `11-domain-modules.md`)

- **`AggregationService` + `Staff\DashboardController`** dipakai 2 wajah → buat modul **`Pelaporan`** read-only (rekomendasi) atau taruh di Publik.
- **`recipient_check_logs`** → Identitas (rekomendasi).
- **Penegakan boundary** → mulai konvensi; tambah **Deptrac** (fase 04) untuk mencegah pelanggaran graf.

## Definition of Done

- [ ] Semua kelas berada di `app/Domains/<Domain>/` atau `Support`/`Wilayah` sesuai peta.
- [ ] `routes/api.php` memakai FQCN baru; **tidak ada path route berubah**.
- [ ] `vendor/bin/pest` **286/286** (atau lebih, bila ada test baru) hijau via `migrate:fresh`.
- [ ] Tidak ada perubahan skema DB / perilaku API (diff route = hanya FQCN).
- [ ] (Opsional) Deptrac menegakkan graf dependensi tanpa pelanggaran.

> **KEPUTUSAN DIBUTUHKAN:** apakah `Wilayah` jadi `app/Domains/Wilayah` atau tetap `app/Models/Wilayah` (referensi murni)? Dan apakah modul `Pelaporan` dibuat sekarang atau saat fitur laporan PDF (fase 04)? Rekomendasi: `Wilayah` sebagai referensi sederhana; `Pelaporan` dibuat saat memisah `AggregationService`.
