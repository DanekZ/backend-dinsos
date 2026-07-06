# Phase 00 — Roadmap menuju Production

> Peta fase forward-looking. Tiap fase punya **Definition of Done (DoD)** dapat diverifikasi. Status awal: lihat [`../10-current-status.md`](../10-current-status.md).

## Definisi "Production-ready" (target disepakati: full incl. Flutter)

Proyek **siap Production** ketika SEMUA terpenuhi:

1. ✅ Backend API + Vue SPA (staff + publik + warga) **deployed** di region Indonesia (PDN) di belakang Cloudflare, dengan queue worker + scheduler jalan.
2. ✅ **Flutter Android** rilis (minimal Play Store internal track).
3. ✅ CI/CD (test→build→deploy) hijau; environments dev/staging/prod.
4. ✅ Monitoring, error tracking, backup terenkripsi otomatis aktif.
5. ✅ Kontrol UU PDP operasional terpasang (consent, retensi, residensi, hak akses, captcha anti-scrape).
6. ✅ Koordinasi `Project_SSO` selesai (client terdaftar, audience, CORS, redirect).
7. ✅ Security review pra-rilis lulus; data nyata (DTKS) ter-onboard via pipeline impor.

## Urutan fase (dependensi)

```mermaid
flowchart TD
  P1["01 Finish Public Portal + Warga"] --> P5["05 SSO Coordination"]
  P1 --> P3["03 Deployment + Infra"]
  P5 --> P3
  P3 --> P2["02 Flutter Android"]
  P3 --> P4["04 Production Hardening"]
  P6["06 UU PDP Compliance"] --> P4
  P4 --> P7["07 Go-Live Runbook"]
  P9["09 Performance & Capacity Gate"] --> P7
  P2 --> P7
  P8["08 Domain Restructure (paralel, opsional waktu)"]
```

## Daftar fase

| Fase | Judul | Memblok rilis? | Estimasi relatif |
|------|-------|----------------|------------------|
| [01](01-finish-public-portal-warga.md) | Finish Public Portal + Warga (Plan 5) | Ya | Kecil (hampir selesai) |
| [05](05-sso-coordination.md) | Koordinasi `Project_SSO` | Ya (auth nyata) | Kecil (konfigurasi) |
| [03](03-deployment-infra.md) | Deployment + Infra (Docker, Cloudflare, CI/CD) | Ya | Sedang–besar |
| [06](06-uu-pdp-compliance.md) | Kepatuhan UU PDP operasional | Ya (legal) | Sedang |
| [04](04-production-hardening.md) | Hardening (monitoring, backup, captcha, e2e, sec review) | Ya | Sedang |
| [02](02-flutter-android-app.md) | Flutter Android (warga) | Ya (target full) | Besar (greenfield) |
| [07](07-go-live-runbook.md) | Go-live runbook + onboarding data | Ya | Kecil–sedang |
| [08](08-domain-restructure.md) | Restrukturisasi domain-partitioned | **Tidak** (internal) | Sedang |
| [09](09-performance-capacity.md) | Performance & Capacity Gate 10K public cached RPS | Ya (untuk klaim 10K RPS) | Sedang |

## Urutan eksekusi yang disarankan

1. **Fase 01** — finalisasi & commit area warga, gabung Plan 5 ke `main`.
2. **Fase 05** — daftarkan client di SSO (paralel dgn 01; pekerjaan konfigurasi, owner kendalikan kedua repo).
3. **Fase 03** — Docker + Cloudflare + CI/CD + staging. (membuka semua rilis berikutnya)
4. **Fase 06** + **Fase 04** + **Fase 09** — kepatuhan, hardening, kapasitas (sebagian paralel).
5. **Fase 02** — Flutter (butuh API stabil + SSO `publik` client + FCM).
6. **Fase 07** — runbook, onboarding data nyata, go-live.
7. **Fase 08** — restrukturisasi domain bisa kapan saja (internal, test-green); jadwalkan agar tak bentrok dengan fase yang menyentuh banyak file.

## Cara memakai fase ini (untuk AI agent)

- Tiap fase di-scope agar bisa jadi **satu plan implementasi** (lewat `superpowers:writing-plans`) → eksekusi TDD per-task.
- **Jangan** mulai kode sebelum DoD fase dipahami dan blok **KEPUTUSAN DIBUTUHKAN** terselesaikan (tanya owner).
- Baca [`../tdd/README.md`](../tdd/README.md); service/modul/view/job baru wajib punya test dulu.
- Jaga invarian: test hijau, tanpa kebocoran PII, Bahasa Indonesia di UI.

## Future / out-of-scope (eks "20-future-features", YAGNI — spec §2)

Jangan bangun kecuali diminta eksplisit: app **iOS**, modul **pengaduan**, **tarik API SIKS-NG live** (hanya interface adapter), DinSos menerbitkan password sendiri. Kandidat masa depan: column-mapping UI impor, dukungan `.xlsx`, auto-link NIK via `citizen_identity`, laporan analitik lanjutan.
