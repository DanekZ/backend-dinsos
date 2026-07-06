# Phase 07 — Go-Live Runbook

> **Memblok rilis: Ya** (langkah terakhir). Fase ini merangkai hasil fase 01–06 menjadi peluncuran. Sumber: spec §13, README.

## Prasyarat (semua harus ✅)

- [ ] Fase 01 (warga) merged ke `main`.
- [ ] Fase 05 (client SSO prod terdaftar) selesai.
- [ ] Fase 03 (Docker, Cloudflare, CI/CD, staging) hidup.
- [ ] Fase 06 (consent, retensi, PDN) terpenuhi.
- [ ] Fase 04 (monitoring, backup, captcha, e2e, sec review) selesai.
- [ ] Fase 02 (Flutter) di Play internal track (target full).

## PDP preflight

Wajib sebelum data nyata masuk production:

1. Pastikan `docs/12-pdp-operational-controls.md` sudah final dan tidak lagi berisi nilai `TBD_*`.
2. Verifikasi notice aktif: `GET /api/public/privacy-notice`; versi yang sama wajib dipakai saat binding warga.
3. Jalankan `php artisan dinsos:prod-config-check --force`.
4. Jalankan `php artisan dinsos:retention:dry-run --periode=YYYY-MM` untuk periode uji yang disetujui.
5. Jalankan `php artisan dinsos:audit-access:review --since=YYYY-MM-DD`; simpan bukti review tanpa PII plaintext.

## Release gates

1. Isi GitHub environment sesuai [`../runbooks/ci-release-gates.md`](../runbooks/ci-release-gates.md).
2. Set `DINSOS_RUN_RELEASE_GATES=true` setelah semua evidence final.
3. Set `DINSOS_STAGING_BASE_URL` setelah staging publik siap.
4. CI wajib hijau untuk audit dependency, Pest, web test/build, e2e, Docker build, `dinsos:prod-config-check --force`, dan `dinsos:go-live:check`.
5. Jalankan lokal/staging:
   - `php artisan dinsos:prod-config-check --force`
   - `php artisan dinsos:deployment:check`
   - `php artisan dinsos:backup:restore-check`
   - `php artisan dinsos:monitoring:check`
   - `php artisan dinsos:waf:check`
   - `php artisan dinsos:security-review:check`
   - `php artisan dinsos:sso:check`
   - `php artisan dinsos:public-api:smoke --base-url=$DINSOS_STAGING_BASE_URL`
   - `php artisan dinsos:go-live:check`
6. Bukti final cutover/rollback/smoke/onboarding mengikuti [`../evidence-templates/phase07-go-live.md`](../evidence-templates/phase07-go-live.md).

## Onboarding data nyata

1. Siapkan ekspor **DTKS/SIKS-NG** (format CSV — lihat batasan adapter di [`../08-import-pipeline.md`](../08-import-pipeline.md)).
2. Seed referensi: `kecamatan` (3) + `kelurahan` (15) via `BontangGeographySeeder` (sudah ada).
3. Buat **break-glass admin** + user staff awal.
4. Impor bertahap (`bansos`/`desil`/`difabel`) lewat wizard: upload → stage → **preview/validasi** → commit. Periksa laporan error.
5. Verifikasi angka publik = dapat dilacak ke `source_import_id`.
6. **Data uji ≠ data nyata** — pastikan environment prod tidak terisi fixture sintetis.

## Cutover

1. Set DNS final + Cloudflare proxy ke API prod.
2. Set env prod: `APP_ENV=production`, `APP_DEBUG=false`, `DINSOS_PII_PEPPER`, SSO creds, `FRONTEND_URL`, `SSO_SPA_CALLBACK_URL`, R2 creds.
3. `php artisan migrate --force` (bukan schema-dump).
4. Jalankan queue worker + scheduler.
5. Smoke test prod: dashboard publik, daftar masked (no PII), login staff (SSO), login warga (SSO + NIK/PIN), cek-status, satu impor kecil.

## Rollback

- Simpan image versi sebelumnya + snapshot DB pra-cutover.
- Jika gagal: balikkan DNS/proxy ke maintenance, restore image lama; migrasi DB **forward-only** → siapkan plan revert migrasi bila perlu.
- Pepper **tidak boleh** berubah antar deploy (data PII jadi tak terbaca). Perlakukan sebagai konstanta rahasia permanen.

## Pasca-rilis

- Pantau error tracking + uptime 48 jam pertama.
- Tinjau audit log akses awal.
- Kanal dukungan untuk warga (binding gagal, dll).

## Definition of Done

- [ ] Semua prasyarat ✅.
- [ ] PDP preflight lulus; dokumen operasional tidak lagi berisi `TBD_*`.
- [ ] Smoke test prod lulus (publik + staff + warga + impor).
- [ ] Data nyata ter-onboard; angka publik tertelusur ke sumber.
- [ ] Monitoring hijau 48 jam; rencana rollback teruji minimal di staging.

> **KEPUTUSAN DIBUTUHKAN:** jadwal go-live + siapa PIC cutover/rollback = keputusan owner/DinSos.
