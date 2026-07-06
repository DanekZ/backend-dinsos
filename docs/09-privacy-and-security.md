# 09 — Privacy & Security

> Referensi. Sumber: spec §5 & §10, `backend/app/Support/Pii/*`, `backend/app/Http/Resources/*`, progress SDD (invarian privasi diverifikasi opus di Plan 1 Task 10–12, Plan 2). Menggantikan konsep "anti-fraud" template lama — di domain bansos isunya **privasi + anti-abuse**, bukan fraud iklan.

## Dasar hukum

**UU No. 27/2022 (Pelindungan Data Pribadi).** NIK & data disabilitas = *data pribadi bersifat spesifik* → perlindungan ekstra. Kepatuhan operasional (notice, retensi, audit akses, secret/pepper, residensi) di [`12-pdp-operational-controls.md`](12-pdp-operational-controls.md) dan [`phases/06-uu-pdp-compliance.md`](phases/06-uu-pdp-compliance.md).

## Lima mekanisme privasi (ditegakkan di kode)

1. **PII at-rest encrypted.** `nik`, `no_kk`, `alamat` disimpan **encrypted**. Kolom hash deterministik terpisah (`nik_hash`, `no_kk_hash` = HMAC-SHA256 + pepper) untuk lookup/dedup → plaintext tak pernah di `WHERE`/indeks. Pepper di secret store. Detail: [`05-data-model.md`](05-data-model.md).
2. **Masking by construction.** API Resource per tier. `PublicResource` **secara struktural menghilangkan** field PII (jaminan compile-time, bukan filter runtime yang bisa di-bypass). `nama_mask` dihitung (`Budi Santoso` → `B*** S***`). Baris publik **tanpa identifier reversible**.
3. **Desil** — publik lihat distribusi (jumlah per desil per kelurahan); penerima lihat desil sendiri; staff lihat semua. **Tidak pernah** "rumah X = desil Y" secara publik.
4. **Difabel** — publik lihat jumlah per jenis/tingkat per kelurahan; detail individu hanya ke diri sendiri (penerima) atau staff.
5. **Lineage** — tiap baris FK ke `source_import_id` + `periode`; audit log mencatat tiap perubahan & tiap cek.

> **Invarian privasi (test keamanan, sudah ada):** endpoint publik **tidak pernah** membocorkan PII — diverifikasi via assertion HTML/JSON (encode semua hasil, pastikan NIK/nama dikenal **absen**). Pola NIK 16-digit tak boleh muncul di output publik.

## Keamanan (spec §10)

| Area | Kontrol |
|------|---------|
| **Auth** | SSO OIDC (Auth Code + PKCE) staff & warga; BFF cookie/token utk web; secure-storage utk Flutter; API resource server validasi ES256 via JWKS. Lihat [`04-authentication.md`](04-authentication.md). |
| **Authorization** | Laravel middleware per peran; pemisahan ability token `staff`↔`penerima` (dua arah, nyata); Resource per tier menegakkan masking. |
| **PII** | NIK/KK/alamat encrypted; pepper di secret store; TLS di mana-mana. |
| **Anti-abuse** | Throttle per-route; lockout setelah N gagal (bind/PIN); generic error (no enumeration); **Cloudflare WAF + Turnstile captcha** (preflight ada, infra prod belum aktif). Tanpa ekspor publik massal. |
| **Audit** | Append-only; **tanpa PII plaintext** (audit menyimpan `no_kk_hash`/`nik_hash`, bukan nilai); backup terenkripsi otomatis. |
| **Secrets** | `app_key`, pepper, DB creds, FCM key, OTP key, SSO `client_secret` → env/secret store; rotasi `client_secret`. |

## Anti-abuse yang SUDAH ada vs BELUM

| Kontrol | Status |
|---------|--------|
| Throttle route (login/bind/pin/public/backchannel) | ✅ ada (`routes/api.php`) |
| Generic error anti-enumerasi NIK | ✅ ada (Plan 4) |
| Lockout PIN + per-NIK throttle | ✅ ada (Plan 4) |
| Audit tanpa PII plaintext | ✅ ada (Plan 1–2, diverifikasi) |
| Pemisahan ability token staff/penerima | ✅ ada (Plan 4 Task 7) |
| **Cloudflare WAF / rate-limit edge** | ⚠️ preflight ada; infra/rule prod belum aktif |
| **Turnstile captcha** (binding + daftar publik) | ❌ belum (hardening) |
| **Security review menyeluruh pra-rilis** | ❌ belum |

## Catatan keamanan terbuka (dari review)

- Token Sanctum di **query string** pada redirect callback SSO (trade-off handoff; mitigasi strip URL di SPA — Plan 5 Task 1/5).
- `jti` single-use replay protection untuk backchannel = ditunda (sudah ada guard exp/iat).

> **KEPUTUSAN DIBUTUHKAN:** gateway OTP binding (WhatsApp Business Cloud API vs Fonnte) belum dipilih (spec §14 item 5). Lihat [`phases/05-sso-coordination.md`](phases/05-sso-coordination.md).
