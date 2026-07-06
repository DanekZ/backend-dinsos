# TDD Guide — DinSos Bontang

> Panduan wajib untuk agent/developer sebelum membuat service, modul, view, job, atau integrasi baru.

## Urutan baca

1. [`00-standards.md`](00-standards.md) — aturan global TDD + batas LOC.
2. [`01-backend.md`](01-backend.md) — Laravel API, service, job, import, auth.
3. [`02-web-frontend.md`](02-web-frontend.md) — Vue SPA staff/publik/warga.
4. [`03-notification.md`](03-notification.md) — FCM/device/push masa depan.
5. [`04-flutter.md`](04-flutter.md) — Android warga.
6. [`05-infra-hardening.md`](05-infra-hardening.md) — deployment, monitoring, backup, security.
7. [`06-domain-restructure.md`](06-domain-restructure.md) — refactor domain-partitioned.
8. [`07-pdp-compliance.md`](07-pdp-compliance.md) — notice, retensi, audit akses, secret/pepper.
9. [`08-api-stabilization.md`](08-api-stabilization.md) — OpenAPI, route sync, response schema, PII public gate.
10. [`09-performance-capacity.md`](09-performance-capacity.md) — Octane, Redis, DB pooler, cache, load evidence.

## Prinsip

- Test dulu untuk perilaku baru. Kalau tidak bisa ditest, scope belum jelas.
- Satu modul/service = minimal satu test yang membuktikan kontrak utamanya.
- Privacy/security/auth tidak boleh hanya diuji manual.
- File kode target maksimal **500 LOC**.
- Function/method target maksimal **20 LOC**.

## Pengecualian

Pengecualian LOC hanya boleh untuk file existing yang sudah lebih besar sebelum disentuh. Jangan tambah ukuran signifikan; pecah saat menyentuh bagian terkait.
