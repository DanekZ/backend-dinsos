# 02 — System Architecture

> Referensi. Sumber: spec §4, README repo, `backend/`, `web/`. Target struktur internal backend = **domain-partitioned** (lihat [`11-domain-modules.md`](11-domain-modules.md)).

## Bentuk: monorepo, modular monolith

Repo ini **satu monorepo** berisi beberapa surface aplikasi yang berbagi satu backend. **Bukan microservices** — tidak ada pemisahan layanan jaringan di spec manapun. Backend adalah **satu service** (modular monolith) yang nantinya di-partisi secara internal per domain.

## Tiga surface yang dibangun di repo ini

| # | Surface | Folder | Teknologi | Peran |
|---|---------|--------|-----------|-------|
| 1 | **REST API backend** | `backend/` | Laravel 13, PHP 8.4+ | Sumber kebenaran tunggal; melayani web + mobile via JSON. OAuth2 **Resource Server** + **BFF** OIDC client. |
| 2 | **Web SPA** | `web/` | Vue 3.5, Vite 8, Pinia 3, Router 5, Tailwind 4 | Satu app dua wajah: portal publik + area warga + admin staff (role-gated). |
| 3 | **Mobile** | `mobile/` *(belum ada)* | Flutter 3.44 (Android) | Warga: browse publik, login SSO, cek status, push FCM. Plan 6. |

Backend = **1 service**, **3 proses** dari kode yang sama (spec §13): HTTP API · queue worker (`queue:listen`) · scheduler.

## Dependensi eksternal (tidak dibangun di sini)

| Sistem | Fungsi | Catatan |
|--------|--------|---------|
| **`Project_SSO`** | Identity Provider OIDC (OAuth 2.1) | Repo terpisah (`/Users/leavend/Project_SSO`). Deployed: `api-sso.timeh.my.id`. |
| **PostgreSQL** | Datastore utama | NIK/KK/alamat encrypted at-rest. Bukan MySQL. |
| **Cloudflare** | CDN, WAF (anti-scrape/rate-limit), R2 (object storage) | Upload Excel + laporan. |
| **Firebase FCM** | Push notification ke Flutter | Plan 6. |

## Diagram surface + dependensi

```mermaid
flowchart TD
  subgraph repo["Repo ini (monorepo)"]
    WEB["web/ — Vue SPA<br/>publik · warga · staff"]
    API["backend/ — Laravel API<br/>(API + queue + scheduler)"]
    MOB["mobile/ — Flutter Android<br/>(Plan 6, belum)"]
  end
  SSO["Project_SSO (OIDC IdP)<br/>repo terpisah"]
  PG[("PostgreSQL")]
  CF["Cloudflare<br/>CDN · WAF · R2"]
  FCM["Firebase FCM"]

  WEB -->|JSON REST| API
  MOB -->|JSON REST| API
  API --> PG
  API -->|validasi token ES256 / OIDC| SSO
  WEB -->|browser login redirect| SSO
  MOB -->|PKCE public client| SSO
  API -->|upload/report| CF
  API -->|push| FCM
```

## Struktur internal backend — target domain-partitioned

Saat ini backend memakai layout **layered** default Laravel (`app/Http`, `app/Models`, `app/Services`, …). **Target yang disepakati**: partisi per **bounded context** di `app/Domains/<Domain>/`. Migrasi dilakukan **bertahap, dokumentasi dulu** (lihat [`phases/08-domain-restructure.md`](phases/08-domain-restructure.md)); detail boundary + peta file di [`11-domain-modules.md`](11-domain-modules.md).

Modul domain (7) + kernel bersama:

```
Kependudukan · Bansos · Import · Identitas · Publik · CekStatus · Audit
+ Support (Pii, Audit kernel)   + Wilayah (referensi geografis)
```

## Pola autentikasi (ringkas)

- **Web** → pola **BFF**: SPA tidak memegang token SSO; Laravel (confidential client) menukar Auth Code + PKCE, lalu memberi SPA token Sanctum.
- **Flutter** → **public client + PKCE**, token di `flutter_secure_storage`.
- **API** → **Resource Server**: validasi access token ES256 via JWKS.
- Fallback warga tanpa SSO: **NIK + PIN**.

Detail: [`04-authentication.md`](04-authentication.md).

## Aliran data utama

1. **Impor** (staff) → CSV → stage → preview → commit → tabel inti (`source_import_id` melekat). Lihat [`08-import-pipeline.md`](08-import-pipeline.md).
2. **Publik** membaca agregat + daftar masked (tanpa PII) lewat API Resource khusus tier.
3. **Penerima** login → cek status data dirinya (own-data only).
4. Setiap tulis/cek → **audit log** (tanpa PII plaintext).

## Stack & versi (terverifikasi GA per 2026-06-25, spec §4)

| Layer | Tech | Versi | Sumber kebenaran |
|-------|------|-------|------------------|
| Backend lang | PHP | 8.4 runtime | Composer lock + Docker runtime |
| Backend framework | Laravel | `^13.8` | `backend/composer.json` |
| Auth token | Laravel Sanctum | `^4.3` | `backend/composer.json` |
| JWT | firebase/php-jwt | `^6.10` | `backend/composer.json` |
| CSV | league/csv | `^9.0` | `backend/composer.json` |
| Test backend | Pest | `^4.7` | `backend/composer.json` |
| Web framework | Vue | `^3.5.38` | `web/package.json` |
| Web build | Vite | `^8.0.16` | `web/package.json` |
| Web state | Pinia | `^3.0.4` | `web/package.json` |
| Web routing | Vue Router | `^5.1.0` | `web/package.json` |
| Web CSS | Tailwind | `^4.3.1` | `web/package.json` |
| Web lang | TypeScript | `~6.0.0` | `web/package.json` |
| Test web | Vitest | `^4.1.9` | `web/package.json` |
| Node engine | Node | `^22.18 \|\| >=24.12` | `web/package.json` |
| Database | PostgreSQL | 18.x (spec) | spec §4 |
| Mobile | Flutter / Dart | 3.44 / 3.12 | spec §4 (belum di-scaffold) |
| Push | firebase_messaging | 16.4.1 | spec §4 |
