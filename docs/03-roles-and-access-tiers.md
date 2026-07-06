# 03 — Roles & Access Tiers

> Referensi. Sumber: spec §3 & §5, `backend/app/Enums/UserRole.php`, `backend/routes/api.php`, `backend/app/Http/Middleware` (EnsureRole + ability).

## Dua sumbu otorisasi

1. **Tier akses data** (apa yang boleh dilihat): Public / Penerima / Staff.
2. **Peran staff** (apa yang boleh diubah dalam tier Staff): Admin / Operator / Viewer.

## Tier akses data

| Tier | Auth | Melihat |
|------|------|---------|
| **Public** | tidak ada | Dashboard agregat (jumlah, total dana, per kelurahan, distribusi desil, jenis difabel) + daftar **masked** (`B*** S***`, kelurahan, program) — **tanpa NIK / alamat / tgl lahir / id reversible**. |
| **Penerima** | login SSO **atau** NIK+PIN + tertaut ke record | Data lengkap dirinya sendiri + riwayat penyaluran + status. **Own-data only** (tidak ada IDOR). |
| **Staff** | login SSO + peran | Data penuh sesuai peran. |

Pemisahan tier ditegakkan **di lapisan token + Resource**:
- Token penerima ber-ability `penerima`; token staff ber-ability `staff`. Backend menolak token penerima di `/api/staff/*` dan sebaliknya (`EnsureTokenAbility` + `role`).
- Masking ditegakkan **by construction** lewat API Resource khusus tier (`PublicResource` secara struktural tidak punya field PII). Lihat [`09-privacy-and-security.md`](09-privacy-and-security.md).

## Peran staff

Sumber otoritatif peran = klaim SSO `roles`/`permissions`, dipetakan ke baris user lokal. Saat ini (identity-only SSO yang deployed) **DinSos memegang authz lokal** lewat kolom `users.role`.

| Peran (`UserRole`) | Nilai enum | Akses |
|--------------------|-----------|-------|
| **Admin** | `admin` | Semua + manajemen user/peran + manajemen program + audit viewer. |
| **Operator** | `operator` | Impor + CRUD data. **Tanpa** manajemen user. |
| **Viewer / Pimpinan** | `viewer` | Baca dashboard + laporan penuh. **Tanpa** edit. Label UI: "Pemantau". |
| **Penerima** | `penerima` | Bukan staff. Tier Penerima (warga). `isStaff() === false`. |

> Catatan implementasi (dari progress SDD): `UserRole` cases **lowercase** (`UserRole::admin/operator/viewer/penerima`). Validasi via string `->value`.

## Matriks otorisasi (nyata, dari `routes/api.php`)

| Endpoint group | admin | operator | viewer | penerima | publik |
|----------------|:----:|:--------:|:------:|:--------:|:------:|
| `GET /public/*` | ✓ | ✓ | ✓ | ✓ | ✓ |
| `GET /staff/dashboard`, `/staff/kecamatan`, `/staff/kelurahan` | ✓ | ✓ | ✓ | ✗ | ✗ |
| `GET` households/individuals/programs/disbursements/imports | ✓ | ✓ | ✓ | ✗ | ✗ |
| `POST/PUT/DELETE` households/individuals/programs/disbursements | ✓ | ✓ | ✗ | ✗ | ✗ |
| `POST` imports + `/stage` + `/commit` | ✓ | ✓ | ✗ | ✗ | ✗ |
| `users` CRUD (`/staff/users`) | ✓ | ✗ | ✗ | ✗ | ✗ |
| `GET /staff/audit` | ✓ | ✗ | ✗ | ✗ | ✗ |
| `GET /penerima/cek-status` | ✗ | ✗ | ✗ | ✓ | ✗ |
| `POST /auth/recipient/bind`, `/auth/pin/set` | ✗ | ✗ | ✗ | ✓ | ✗ |

Aturan: **baca data staff** = peran apa pun yang terautentikasi staff; **tulis data** = `admin,operator`; **manajemen user + audit** = `admin` saja.

## Break-glass admin

Satu admin lokal yang di-seed (auth Sanctum, idealnya MFA) hanya untuk setup awal & darurat. Token break-glass mint ability `['staff']` (bukan `['*']`) — diperketat di review final Plan 4.

Detail mekanisme login: [`04-authentication.md`](04-authentication.md).
