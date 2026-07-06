# Phase 04 — Production Hardening

> **Memblok rilis: Ya.** Sumber: spec §5, §10, §11, §12, §13. Mengisi kontrol non-fungsional yang belum ada.

## 1. Observability
- **Error tracking** (mis. Sentry) backend + web.
- **Uptime monitoring** API + SPA.
- Preflight tersedia: `php artisan dinsos:monitoring:check`; wajib isi `DINSOS_MONITORING_EVIDENCE`.
- Runbook draft: [`../runbooks/monitoring.md`](../runbooks/monitoring.md). Provider/kanal alert/SLO final masih keputusan owner.
- Template evidence: [`../evidence-templates/phase04-hardening.md`](../evidence-templates/phase04-hardening.md).
- **Dashboard audit** operasional (audit log sudah ada; tampilkan tren akses/cek).
- Log terstruktur tanpa PII (jangan pernah log NIK/token/URL callback). **Backend sudah JSON + redactor PII.**

## 2. Backup & continuity (spec §10, §13)
- **Backup PostgreSQL terenkripsi otomatis** + uji restore berkala.
- Kebijakan retensi backup; runbook disaster recovery.
- Preflight tersedia: `php artisan dinsos:backup:restore-check`; wajib isi `DINSOS_BACKUP_RESTORE_EVIDENCE`.
- Runbook draft: [`../runbooks/backup-restore.md`](../runbooks/backup-restore.md). Provider/retensi/jadwal final masih keputusan owner.

## 3. Anti-abuse edge (spec §5, §10)
- **Cloudflare WAF + rate-limit** (anti-scrape daftar publik).
- Preflight tersedia: `php artisan dinsos:waf:check`; wajib isi `DINSOS_WAF_EVIDENCE`.
- Runbook draft: [`../runbooks/cloudflare-waf.md`](../runbooks/cloudflare-waf.md). Zone/rule/threshold final masih keputusan owner.
- **Turnstile captcha** pada **binding** & **daftar publik**. **Server-side gate sudah ada; provider/secret/site key final masih keputusan owner.**
- Verifikasi: tanpa ekspor publik massal; lockout per IP/`nik_hash` (app-level throttle sudah dites; fase 04 tetap menambah lapisan edge).

## 4. Laporan PDF (spec §8)
- Ekspor **laporan agregat** PDF (publik & staff). Agregat-only (publik tak boleh PII). **Endpoint sudah ada:** `/api/public/reports/aggregate.pdf`, `/api/staff/reports/aggregate.pdf`.

## 5. Testing menyeluruh (spec §12)
- **e2e Playwright** (web): login SSO via BFF, cek-status binding, import wizard, dashboard. Smoke awal tersedia dan masuk CI.
- **Security tests** lengkap: PublicResource tak pernah bocor PII (sudah), rate-limit app (sudah), lockout, penolakan audience/issuer (sudah sebagian di Plan 4) — pastikan jadi suite CI.
- Load/smoke ringan endpoint publik tersedia: `php artisan dinsos:public-api:smoke`.
- Runbook draft: [`../runbooks/public-api-smoke.md`](../runbooks/public-api-smoke.md).

## 6. Security review pra-rilis
- Jalankan review keamanan menyeluruh atas branch sebelum go-live (gunakan `/security-review`).
- Audit dependency (composer + npm).
- Preflight tersedia: `php artisan dinsos:security-review:check`; wajib isi `DINSOS_SECURITY_REVIEW_EVIDENCE`.
- Runbook draft: [`../runbooks/security-review.md`](../runbooks/security-review.md). PIC dan bukti final masih keputusan owner.
- Gate gabungan tersedia: `php artisan dinsos:prod-config-check --force` untuk melihat blocker prod/PDP/hardening/SSO dari env lokal; CI opt-in via GitHub var `DINSOS_RUN_RELEASE_GATES=true`. Inventory vars/secrets: [`../runbooks/ci-release-gates.md`](../runbooks/ci-release-gates.md).
- Audit dependency masuk CI: `composer audit --locked` + `npm audit --audit-level=high`. Audit lokal sudah bersih setelah `firebase/php-jwt` di-upgrade ke v7.1.0; production evidence tetap wajib diisi.
- Pastikan invarian: no PII di tier publik, no PII plaintext di audit, ability token terpisah, secrets tak di repo.

## 7. Boundary enforcement (opsional, untuk fase 08)
- Tambah **Deptrac** (atau setara) untuk menegakkan graf dependensi domain ([`../11-domain-modules.md`](../11-domain-modules.md)).

## 8. Bersihkan utang teknis (dari progress SDD)

## Definition of Done

- [ ] Error tracking + uptime aktif (backend + web). (Preflight + evidence gate + runbook tersedia; provider/evidence belum final.)
- [x] Backend log terstruktur JSON + redactor PII/token/callback URL.
- [ ] Backup DB terenkripsi otomatis + 1 uji restore sukses terdokumentasi. (Preflight + evidence gate + runbook tersedia; provider/evidence belum final.)
- [ ] Turnstile captcha di binding + daftar publik; WAF rate-limit aktif. (Middleware + preflight backend ada; env/provider/rule prod belum final.)
- [x] Ekspor laporan PDF agregat berfungsi (tanpa PII di publik).
- [ ] e2e Playwright hijau di CI; security test suite hijau di CI; public API smoke hijau di staging. (Harness e2e + release gate opt-in tersedia; status CI final menunggu run remote.)
- [ ] `/security-review` lulus tanpa temuan Critical/High. (Preflight + evidence gate + runbook tersedia; evidence belum final.)
- [ ] Utang teknis di atas tertutup.
