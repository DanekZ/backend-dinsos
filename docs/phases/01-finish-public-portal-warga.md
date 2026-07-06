# Phase 01 - Finish Public Portal + Warga

> **Memblok rilis: Ya.** Status: implementasi lokal selesai, belum commit/merge.

## Konteks

Plan 5 menambah portal publik dan area warga untuk penerima bansos. Target production tetap tiga pilar:

- Transparansi penyaluran bansos.
- Transparansi data desil.
- Transparansi data difabel.

## Status task

| Task | Isi | Status |
|---|---|---|
| 1 | Backend SSO callback ke SPA redirect | Selesai, commit `b7e9da7` |
| 2 | PublicLayout + PublicDashboardView | Selesai, commit `e84cf64` |
| 3 | PublicPenerimaView masked browse | Selesai, commit `f5bc8ec` |
| 4 | Auth store warga + router multi-audience | Selesai lokal, uncommitted |
| 5 | Warga login + SSO callback page | Selesai lokal, uncommitted |
| 6 | Warga cek-status view | Selesai lokal, uncommitted |
| 7 | Warga binding + set-PIN views | Selesai lokal, uncommitted |
| 8 | Nav wiring + cross-checks | Selesai lokal, uncommitted |

## Bukti lokal

- `cd web && npm run type-check` hijau.
- `cd web && npm run test:unit -- --run` hijau: 31 file, 160 test.
- Warga route guard teruji: guest, staff, penerima.
- SSO callback token distrip dari URL.
- Public tier tetap masked: tanpa NIK, No.KK, alamat, token.

## Definition of Done

- [x] Task 4-8 selesai secara lokal.
- [x] `web` suite hijau.
- [x] `vue-tsc` 0 error.
- [x] Guard guest/staff/penerima terverifikasi.
- [x] Token SSO distrip dari URL.
- [ ] Perubahan di-commit.
- [ ] Branch `feat/public-portal` merge ke `main`.

## Keputusan Dibutuhkan

Ekspor laporan PDF agregat ditunda ke Phase 04 kecuali owner minta masuk Phase 01. Ini bukan pemblok wajah warga.
