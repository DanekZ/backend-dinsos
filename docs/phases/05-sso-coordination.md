# Phase 05 - Koordinasi `Project_SSO`

> **Memblok rilis: Ya** untuk auth nyata staff/warga. Status: pending keputusan owner/SSO.

## Konteks

SSO deployed (`api-sso.timeh.my.id`) saat ini identity-only: `openid profile email`. DinSos tetap pegang authz lokal. Auto-link NIK, audience khusus, client production, CORS, Flutter redirect, dan OTP perlu koordinasi di `Project_SSO`.

Preflight tersedia: `php artisan dinsos:sso:check`. Runbook draft: [`../runbooks/sso-production.md`](../runbooks/sso-production.md).

## Item koordinasi

| # | Item | Aksi di `Project_SSO` | Dampak bila tidak |
|---|---|---|---|
| 1 | `citizen_identity` scope | Expose NIK warga terverifikasi | Auto-link NIK tidak aktif; binding manual tetap jalan |
| 2 | Redirect Flutter | Daftarkan Android App Links HTTPS | Login Flutter gagal |
| 3 | API audience | Daftarkan `dinsos-bansos-api` atau putuskan shared audience | Isolasi audience kurang bersih |
| 4 | Client + CORS | Buat client staff/warga; tambah origin DinSos | Login production gagal |
| 5 | Gateway OTP | Pilih WhatsApp Business Cloud API atau Fonnte | Binding tanpa OTP lebih lemah |

## Definition of Done

- [ ] Client staff dan warga terdaftar di SSO.
- [ ] Redirect/backchannel/post-logout URI production terdaftar.
- [ ] Origin web DinSos masuk `SSO_CORS_ALLOWED_ORIGINS`.
- [ ] Audience API diputuskan dan dikonfigurasi.
- [ ] App Links Flutter terverifikasi.
- [ ] Login staff/warga nyata berhasil di staging.
- [ ] Keputusan `citizen_identity` dan gateway OTP terdokumentasi.
- [x] Gate lokal menolak production bila bukti SSO belum lengkap.

## Keputusan Dibutuhkan

- Aktifkan `citizen_identity` scope atau tetap binding manual.
- Pilih gateway OTP.
- Pilih audience dedicated atau shared.
- Final URL web/API production untuk redirect dan CORS.
