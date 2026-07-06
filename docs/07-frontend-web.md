# 07 — Frontend Web (Vue SPA)

> Referensi. Sumber: `web/src/router/index.ts`, `web/src/views/*`, `web/src/layouts/*`, `web/src/components/ui/*`, `web/src/composables/*`, `web/src/stores/*`, `web/src/lib/*`, progress SDD Plan 3 & 5.

## Satu app, tiga wajah (role-gated)

| Wajah | Layout | Audiens | Status |
|-------|--------|---------|--------|
| **Portal publik** | `PublicLayout` | guest | Plan 5 ✅ (Task 2–3) |
| **Area warga** | `WargaLayout` | `penerima` | Plan 5 (Task 4–8, **uncommitted** di branch ini) |
| **Admin staff** | `AppLayout` | staff (admin/operator/viewer) | Plan 3 ✅ |
| Login staff | `AuthLayout` | — | Plan 3 ✅ |

## Peta route (dari `router/index.ts`)

| Path | Name | Layout | Guard |
|------|------|--------|-------|
| `/` | `public.dashboard` | PublicLayout | publik |
| `/data-penerima` | `public.penerima` | PublicLayout | publik |
| `/masuk` | `warga.login` | — | guest → login warga |
| `/auth/sso/callback` | `warga.sso-callback` | — | menyerap token SSO |
| `/warga/cek-status` | `warga.cek-status` | WargaLayout | `penerima` |
| `/warga/tautkan` | `warga.bind` | WargaLayout | `penerima` |
| `/warga/pin` | `warga.set-pin` | WargaLayout | `penerima` |
| `/login` | `login` | AuthLayout | guest |
| `/dashboard/home` | `dashboard` | AppLayout | staff |
| `/households`, `/individuals`, `/programs`, `/disbursements`, `/users` (+ `/baru`, `/:id/edit`) | `*.list/create/edit` | AppLayout | staff (write: admin/operator; users: admin) |
| `/imports`, `/audit` | imports / audit | AppLayout | staff (audit: admin) |

> **Routing multi-audiens (Plan 5):** guest yang menabrak route warga diarahkan ke **`/masuk`** (login warga), **bukan** `/login` (staff). Token penerima ditolak backend dari `/staff/*` dan sebaliknya.

## View per area

- **Publik:** `views/public/PublicDashboardView.vue`, `PublicPenerimaView.vue`.
- **Warga:** `views/warga/WargaLoginView.vue`, `SsoCallbackView.vue`, `CekStatusView.vue`, `BindView.vue`, `SetPinView.vue`.
- **Staff:** `views/DashboardView.vue`, `AuditView.vue`, `LoginView.vue`, `ForbiddenView.vue`, dan CRUD per domain di `views/{households,individuals,programs,disbursements,imports,users}/` (pasangan `*ListView.vue` + `*FormView.vue`).

## UI kit & fondasi (reusable)

| Hal | Lokasi | Catatan |
|-----|--------|---------|
| Komponen UI | `components/ui/` | `DataTable`, `Pagination`, `FormField`, `AppButton`, `StatusBadge`, `RoleGate`, `ToastHost` |
| Composable | `composables/` | `useCrud` (list/create/update/delete + 422), `useToast` |
| HTTP client | `lib/api.ts` | axios + interceptors; token di `localStorage` + header saja |
| Formatter | `lib/format.ts` | `rupiah`, `tanggal`, `roleLabel(role)` (fungsi!), `statusLabel` (Record), `jenisBansosLabel`, `sumberDanaLabel`, `disabilityJenisLabel` |
| Store auth | `stores/auth.ts` | `login/logout/fetchMe/hasRole`; `fetchMe()` dipanggil saat init bila ada token |

> Catatan penting (dari review Plan 3): `DataTable` punya slot generik **`#cell-{key}`** untuk merender komponen (mis. `StatusBadge`, chip peran) di sel — `format` callback hanya menghasilkan string. `ToastHost` **wajib** ter-mount di `App.vue` agar toast terlihat.

## Aturan UI (Plan 5 Global Constraints)

- **Semua string Bahasa Indonesia.** Data UI = **data API nyata**, tidak pernah lorem/fake (fixture test boleh sintetis).
- Tier publik hanya data masked; cantumkan catatan: *"Nama disamarkan demi perlindungan data pribadi (UU PDP)."*
- Token SSO di callback **wajib** di-`history.replaceState` (strip dari URL), jangan di-log.
- Palet pemerintah teal, Inter, kartu `rounded-lg`. Portal publik lebih ramah/citizen-facing.

## Test & build

```bash
cd web
npm run type-check          # vue-tsc --build
npm run test:unit           # vitest
npx playwright install chromium # first local run only
npm run test:e2e            # Playwright
npm run build               # type-check + vite build
```

Suite web saat ini: **160** unit test + **4** e2e smoke hijau lokal (lihat [`10-current-status.md`](10-current-status.md)).

> Playwright sekarang smoke awal dengan API mock untuk dashboard, SSO warga, binding, dan import wizard. Live e2e staging tetap menunggu URL/env production.
