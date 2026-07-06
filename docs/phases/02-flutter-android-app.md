# Phase 02 — Flutter Android App (Plan 6, warga)

> **Memblok rilis: Ya** (target Production = full incl. Flutter). Status: **greenfield** — belum ada folder `mobile/`, belum ada plan. Sumber: spec §2, §4, §6.2, §6.3, §8, §12, §13. Konsumsi API yang **sudah ada** ([`../06-api-reference.md`](../06-api-reference.md)).

## Tujuan

App **Android** untuk **warga** (penerima): browse publik, login SSO, cek status bansos, riwayat, push FCM. **Android saja** (iOS = non-goal, spec §2).

## Stack (spec §4 — terverifikasi GA per 2026-06-25)

| Hal | Pilihan | Versi |
|-----|---------|-------|
| Framework | Flutter | 3.44.3 (Dart 3.12.2) |
| Push | `firebase_messaging` (FlutterFire) | 16.4.1 (+ `firebase_core`, `flutterfire configure`) |
| Secure storage | `flutter_secure_storage` (Android Keystore) | — |
| Auth | OIDC **public client + PKCE S256** | redirect = **Android App Links (HTTPS terverifikasi)** |

> **Penting (spec §6.3):** SSO `RedirectUriWellFormedness` **menolak** custom scheme non-HTTPS → wajib **App Links HTTPS**, bukan `myapp://`.

## Cakupan fitur (spec §8)

1. **Dashboard publik** (mobile) — agregat + masked, dari `GET /api/public/dashboard` & `/public/penerima`. Cache offline (spec §11).
2. **Login SSO** (`publik` client, PKCE) → token di secure storage.
3. **Cek status** → `GET /api/penerima/cek-status` (own-data). Belum tertaut → alur binding.
4. **Riwayat** penyaluran diri sendiri.
5. **Push FCM** saat penyaluran/status berubah → daftarkan `fcm_token` ke `recipient_devices`.

## Kontrak yang dibutuhkan dari backend

| Sudah ada | Perlu dibangun |
|-----------|----------------|
| `/public/dashboard`, `/public/penerima` | Endpoint **daftar `fcm_token`** (`recipient_devices`) — tabel ada, route belum |
| `/penerima/cek-status` | **Riwayat penyaluran penerima** (own-data) — bila belum ada |
| SSO redirect/callback/logout | **Pengiriman push** (job FCM saat disbursement berubah) — domain Identitas/Bansos |

> **KEPUTUSAN DIBUTUHKAN:** endpoint registrasi device FCM + endpoint riwayat penerima belum ada di `routes/api.php`. Tentukan kontraknya (path, payload) sebelum mulai Flutter; tambahkan sebagai task backend di plan Flutter.

## Testing (spec §12)

`flutter_test` + `integration_test`: login PKCE (SSO di-mock), alur cek-status, render dashboard, handling push (mock). Data uji sintetis — **tidak pernah** DTKS nyata.

## Rilis (spec §13)

Google Play **internal track** lebih dulu. Butuh: keystore signing, App Links domain verification (`assetlinks.json` di domain DinSos), config Firebase project.

## Definition of Done

- [ ] `flutter test` + `integration_test` hijau.
- [ ] Login SSO (PKCE + App Links) berfungsi end-to-end ke SSO nyata (staging).
- [ ] Cek status + riwayat menampilkan data penerima nyata (staging).
- [ ] Push FCM diterima saat status penyaluran berubah.
- [ ] Build rilis ter-sign; ter-upload ke Play internal track.
- [ ] Endpoint backend baru (FCM device, riwayat) ter-test di suite backend.

> **KEPUTUSAN DIBUTUHKAN:** (1) `applicationId`/package name (mis. `id.go.bontang.dinsos.bansos`). (2) Apakah staff juga pakai Flutter (spec §6.4 menyebut "Staff Flutter client jika perlu") — default **tidak** (warga saja). (3) CI mobile (lihat [`03-deployment-infra.md`](03-deployment-infra.md)).
