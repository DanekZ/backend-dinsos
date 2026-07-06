# 06 — TDD Domain Restructure

## Status

Phase 08 opsional dan tidak memblok rilis. Tujuan: pindah layout Laravel layered ke `app/Domains/<Domain>/` tanpa ubah behavior.

## Gate

```bash
cd backend
php artisan migrate:fresh --env=testing
vendor/bin/pest
```

## Siklus per domain

1. Jalankan full backend test hijau sebelum pindah.
2. Pindahkan satu domain saja.
3. Update namespace/import/route FQCN.
4. Jalankan targeted tests domain.
5. Jalankan full backend test.
6. Commit domain tersebut.

## Urutan aman

1. Support
2. Wilayah
3. Kependudukan
4. Bansos
5. Import
6. Identitas
7. Publik
8. CekStatus
9. Audit

## Checklist

- [ ] Tidak ada perubahan route path.
- [ ] Tidak ada perubahan schema DB.
- [ ] Tidak ada perubahan JSON response.
- [ ] Namespace PSR-4 valid.
- [ ] Test full tetap hijau.
- [ ] File <= 500 LOC; method <= 20 LOC.

> **KEPUTUSAN DIBUTUHKAN:** `Wilayah` tetap referensi sederhana atau masuk `app/Domains/Wilayah`; `Pelaporan` dibuat sekarang atau saat laporan PDF.
