# Dokumentasi DinSos Bontang — Transparansi Bansos

> **Untuk AI agent & developer.** Set dokumen ini adalah peta tunggal untuk memahami repo ini dan membawanya sampai **siap Production**. Setiap dokumen bersifat **definitif** (didasarkan pada kode + spec yang ada, bukan asumsi). Hal yang belum diputuskan ditandai eksplisit dengan blok **`> KEPUTUSAN DIBUTUHKAN`** — jangan pernah mengarang fakta untuk mengisinya.

- **Proyek:** Aplikasi transparansi penyaluran Bantuan Sosial (Bansos), data Desil, dan data Difabel untuk **Dinas Sosial Kota Bontang**.
- **Arsitektur:** Monorepo, **modular monolith**. Bukan microservices.
- **Privasi:** Tunduk pada **UU No. 27/2022 (Pelindungan Data Pribadi)**. NIK/No.KK/alamat dienkripsi at-rest; tier publik tidak pernah mengekspos PII.
- **Bahasa dokumen:** Bahasa Indonesia. String UI aplikasi juga Bahasa Indonesia.
- **Tanggal set dokumen ini dibuat:** 2026-06-27.

---

## Cara membaca (urutan untuk AI agent)

1. **Mulai dari [`10-current-status.md`](10-current-status.md)** — "YOU ARE HERE": apa yang sudah jadi, apa yang belum, jumlah test.
2. **Dokumen referensi `01`–`11`** — memahami sistem **yang sudah ada**.
3. **`phases/00-roadmap.md`** lalu fase `01`–`09` — **pekerjaan yang harus dikerjakan** sampai Production, berurutan dan dapat dieksekusi.

## Hubungan dengan `docs/superpowers/`

`docs/superpowers/{specs,plans}` adalah **sumber kebenaran detail** (spec desain + rencana implementasi per-task TDD yang sudah dieksekusi, Plan 1–5). Set `docs/*` ini adalah **lapisan kurasi & navigasi** di atasnya — ringkas, lintas-plan, berorientasi Production. Bila ada konflik angka, `docs/superpowers/` + kode menang; laporkan agar dokumen di sini diperbarui.

- Spec induk: [`superpowers/specs/2026-06-25-dinsos-bontang-transparansi-design.md`](superpowers/specs/2026-06-25-dinsos-bontang-transparansi-design.md)
- Ledger progress SDD: `.superpowers/sdd/progress.md`

---

## Peta dokumen

```
docs/
  README.md                          ← Anda di sini (indeks + konvensi)
  01-project-overview.md             Apa & untuk siapa; domain Bansos/Desil/Difabel
  02-system-architecture.md          Monorepo, 3 surface, modular monolith domain-partitioned
  03-roles-and-access-tiers.md       Tier publik/penerima/staff + admin/operator/viewer
  04-authentication.md               SSO OIDC + Sanctum + NIK/PIN + binding
  05-data-model.md                   Tabel, enkripsi PII, nik_hash
  06-api-reference.md                Endpoint nyata dari routes/api.php
  07-frontend-web.md                 Vue SPA: layout, view, UI kit, store
  08-import-pipeline.md              CSV: upload→stage→preview→commit
  09-privacy-and-security.md         UU PDP, PII at-rest, masking, audit, anti-abuse
  10-current-status.md               Status definitif: selesai vs belum
  11-domain-modules.md               Bounded context + target app/Domains/ + peta file
  12-pdp-operational-controls.md     Notice, retensi, audit akses, secret/pepper
  tdd/                                Standar TDD per area (backend, web, notification, Flutter, infra)
  phases/
    00-roadmap.md                    Peta fase + definisi "Production" + exit criteria
    01-finish-public-portal-warga.md Selesaikan Plan 5 (area warga)
    02-flutter-android-app.md        Plan 6: app Android warga (FCM, SSO, cek-status)
    03-deployment-infra.md           Docker, Cloudflare, CI/CD, env/secret
    04-production-hardening.md        Monitoring, backup, captcha, laporan PDF, sec review
    05-sso-coordination.md           Item koordinasi dgn Project_SSO (spec §14)
    06-uu-pdp-compliance.md          Consent, retensi, residensi data (PDN), hak akses
    07-go-live-runbook.md            Checklist rilis, onboarding data nyata, cutover, rollback
    08-domain-restructure.md         Migrasi bertahap layered → domain-partitioned (TDD)
    09-performance-capacity.md       Octane, Redis, DB pooler, cache, load evidence 10K public RPS
```

---

## Mengapa daftar dokumen lama dibuang/diganti

Daftar 20 file yang pernah diajukan (`06-wallet-system`, `07-advertiser-flow`, `09-campaign-system`, `12-ai-verification`, `15-payment-system`, dst.) berasal dari **template aplikasi berbeda** (platform iklan/microtask). Tidak ada padanannya di repo ini (aplikasi transparansi bansos pemerintah). Pemetaannya:

| Status | Item lama | Jadi |
|--------|-----------|------|
| ✅ Dipertahankan (ditulis ulang) | project-overview, system-architecture, user-role-permission, authentication, database-design, api-design, ui-pages, admin-panel, development-roadmap, future-features | `01`–`07`, `phases/00` |
| ♻️ Diubah konteks | anti-fraud-system → privasi & anti-abuse | `09-privacy-and-security.md` |
| ♻️ Ditunda (belum dibangun) | notification-system → FCM | `phases/02-flutter-android-app.md` |
| ❌ Dibuang (tidak relevan) | wallet, advertiser-flow, worker-flow, campaign, task-system, submission-system, ai-verification, payment-system | — |

**Ditambahkan** (tidak ada di daftar lama, relevan untuk repo ini): `08-import-pipeline`, `09-privacy-and-security`, `10-current-status`, `11-domain-modules`, dan seluruh `phases/`.

---

## Konvensi dokumen

- **Definitif, bukan halu.** Klaim faktual mengacu ke file nyata (mis. `backend/routes/api.php:55`) atau ke spec/plan.
- **Blok keputusan terbuka** ditulis sebagai:
  > **KEPUTUSAN DIBUTUHKAN:** <hal yang belum diputuskan, dan opsinya>
- **Setiap fase** punya bagian **Definition of Done (DoD)** yang dapat diverifikasi (perintah test/build nyata).
- **Setiap implementasi baru** mengikuti [`tdd/README.md`](tdd/README.md) sebelum menulis kode.
- Tautan antar-dokumen memakai path relatif agar dapat diklik.
