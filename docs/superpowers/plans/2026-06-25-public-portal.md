# Public Portal + Warga Area Implementation Plan (Plan 5)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add the citizen-facing "second face" to the DinSos Bontang Vue app (Plan 3): a public transparency portal (no auth — aggregate dashboard + masked penerima browse) and a warga (penerima) area (login via NIK+PIN primary / SSO `publik` secondary, cek bansos status, account binding, set PIN). Plus one small backend tweak (SSO callback → SPA redirect). Under TDD.

**Architecture:** Reuses the existing Vue 3.5 + TS + Pinia + Vue Router + Tailwind app and the existing backend APIs (Plan 1 public, Plan 4 warga auth/cek-status). Multi-audience routing: public (guest) · warga (role `penerima`) · staff (existing, untouched). The public portal uses `PublicLayout`; the warga area uses `WargaLayout`; the staff admin keeps `AppLayout`. SSO browser flow: SPA → `/api/auth/sso/redirect` → SSO → backend callback → 302 redirect to the SPA callback page with a token (consumed + stripped from the URL immediately).

**Tech Stack:** Vue 3.5, Vite 8, TypeScript, Pinia 3, Vue Router 5, Tailwind CSS, axios, Vitest + @vue/test-utils; Laravel 13 + Pest (Task 1 only).

## Global Constraints

- **Builds on Plans 1-4 (on `main`):** reuse `src/lib/api.ts`, `src/stores/auth.ts`, `src/router/index.ts`, `src/lib/format.ts`, the `src/components/ui/*` kit + `useCrud`, `AppLayout`/`AuthLayout`, and the backend public + warga + penerima APIs. Do NOT rebuild or break the staff app.
- **Path convention:** frontend paths under `web/` (run `npm` there); the one backend task under `backend/` (run `composer`/`artisan`/`pest` there).
- **Bahasa Indonesia** for ALL user-facing strings; **real API data — never lorem/fake data** in the UI (test fixtures synthetic). Rupiah via `format.rupiah`; dates via `format.tanggal`; enum labels via the format maps.
- **Public tier shows only masked data** (no NIK/PII) — note "Nama disamarkan demi perlindungan data pribadi (UU PDP)".
- **Multi-audience routing:** public routes need NO auth (guests view freely); warga routes require role `penerima`; staff routes require staff roles (unchanged). A guest hitting a warga route → **warga login `/masuk`** (NOT staff `/login`). Penerima tokens are rejected by the backend from `/api/staff/*` and vice-versa.
- **SSO token handoff:** the callback redirect carries the token in the URL for the internal SPA handoff; the SPA callback page MUST consume it and immediately strip it from the URL (`history.replaceState`). Never log the token.
- Visual direction consistent with the staff app (teal gov palette, Inter, rounded-lg cards), but the public portal is welcoming/citizen-facing.
- Frontend tests mock the api client (axios); backend test (Task 1) mocks the SSO via `Http::fake`. Conventional commits; commit per task.

---

### Task 1: Backend: SSO callback SPA-redirect mode

When the SSO provider redirects the user's browser back to `GET /api/auth/sso/callback`, the response is currently always JSON `{token, user}`. A real browser cannot consume JSON — it needs to land back inside the Vue SPA. This task adds a **SPA-redirect mode**: when the request is a browser navigation (does **not** `expectsJson()`), after the token is minted the controller 302-redirects to `config('sso.spa_callback_url')` with the plaintext token appended as `?token=...`. When the request `expectsJson()` (all Task-4 tests, and the SPA's own XHR paths), the existing JSON `{token, user}` body is preserved byte-for-byte.

> **SECURITY note (document in the plan).** Placing the Sanctum plaintext token in the redirect URL is an accepted trade-off for this internal first-party SPA handoff (the SSO can only redirect to our configured `redirect_uri`, and the SPA is served from the same trusted origin). It is **not** ideal — the token can appear in browser history / referrer. Mitigation lives in Task 5: `SsoCallbackView.vue` MUST read the token, call `setTokenFromCallback`, then **immediately** strip it from the URL via `history.replaceState` before any navigation. Do not log the redirect URL anywhere on the backend.

**Files:**
- Modify: `backend/app/Http/Controllers/Auth/SsoController.php` (return type of `callback` becomes `JsonResponse|RedirectResponse`; branch on `expectsJson()` after minting the token)
- Modify: `backend/config/sso.php` (add `spa_callback_url`)
- Modify: `backend/.env.example` (add `SSO_SPA_CALLBACK_URL`)
- Test: `backend/tests/Feature/Auth/SsoCallbackSpaRedirectTest.php` (new Pest feature test; reuses the `SsoTestKeys` + `fakeSsoEndpoints` / `startSsoFlow` patterns from `SsoCallbackTest.php`)

**Interfaces:**
- Consumes (unchanged): `GET /api/auth/sso/redirect?mode=json` (to obtain a real server-stored `state`), faked SSO `token` + `jwks` endpoints via `Http::fake`, `config('sso.spa_callback_url')`.
- Produces:
  - Browser callback (no `expectsJson()`): `302 Location: <spa_callback_url>?token=<plainTextToken>` (existing `state` consumed, user provisioned, audit recorded — same side effects as JSON path).
  - JSON callback (`expectsJson()`): `200 {token, user:{id, sso_sub, name, email, role}}` — unchanged Task-4 contract.
  - `config('sso.spa_callback_url')` (env `SSO_SPA_CALLBACK_URL`, default `http://localhost:5173/auth/sso/callback`).

---

- [ ] **Step 1 — Write the failing test.** Create `backend/tests/Feature/Auth/SsoCallbackSpaRedirectTest.php`. It reuses the exact `beforeEach`, `SsoTestKeys`, `fakeSsoEndpoints()` and `startSsoFlow()` helpers already used by `SsoCallbackTest.php` (those `function` helpers are global within the Pest suite, so we redeclare the config setup here but call the existing helpers). Pin `sso.spa_callback_url` in config so the assertion is deterministic.

````php
<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\SsoTestKeys;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.client_secret', 'super-secret');
    config()->set('sso.redirect_uri', 'https://dinsos.test/api/auth/sso/callback');
    config()->set('sso.endpoints.token', 'https://api-sso.timeh.my.id/token');
    config()->set('sso.endpoints.jwks', 'https://api-sso.timeh.my.id/.well-known/jwks.json');
    config()->set('sso.endpoints.authorize', 'https://api-sso.timeh.my.id/authorize');
    config()->set('sso.default_new_user_role', 'penerima');

    // Deterministic SPA landing URL for the redirect assertion.
    config()->set('sso.spa_callback_url', 'http://localhost:5173/auth/sso/callback');

    $this->keys = new SsoTestKeys();

    Cache::flush();
});

it('redirects a browser-style callback to the SPA with the token in the query string', function () {
    // 1. Start a real flow to obtain a server-stored state + nonce.
    [$state, $stored] = startSsoFlow($this);

    // 2. Sign a matching id_token and fake the SSO token + JWKS endpoints.
    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-browser-001',
        'email' => 'browser@example.test',
        'name' => 'Browser Warga',
        'nonce' => $stored['nonce'],
        'iat' => time(),
        'exp' => time() + 300,
    ]);
    fakeSsoEndpoints($idToken, $this->keys);

    // 3. A browser navigation: GET WITHOUT the JSON Accept header => NOT expectsJson().
    $response = $this->get('/api/auth/sso/callback?state='.$state.'&code=browser-code');

    // 4. 302 to the SPA callback URL carrying a non-empty token query param.
    $response->assertStatus(302);

    $location = $response->headers->get('Location');
    expect($location)->toStartWith('http://localhost:5173/auth/sso/callback?');

    $query = [];
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    expect($query)->toHaveKey('token')
        ->and($query['token'])->toBeString()->not->toBeEmpty();

    // 5. Same side effects as the JSON path: the user was provisioned...
    $user = User::where('sso_sub', 'sso-browser-001')->first();
    expect($user)->not->toBeNull()
        ->and($user->role->value)->toBe('penerima');

    // 6. ...and the token in the URL is a real, working Sanctum token.
    $this->withHeader('Authorization', 'Bearer '.$query['token'])
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('user.email', 'browser@example.test');

    // 7. State is single-use even on the redirect path.
    expect(Cache::get("sso:flow:{$state}"))->toBeNull();
});

it('still returns JSON {token,user} when the callback expects JSON (Task-4 contract preserved)', function () {
    [$state, $stored] = startSsoFlow($this);

    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-json-001',
        'email' => 'json@example.test',
        'name' => 'Json Warga',
        'nonce' => $stored['nonce'],
        'iat' => time(),
        'exp' => time() + 300,
    ]);
    fakeSsoEndpoints($idToken, $this->keys);

    // getJson() sends Accept: application/json => expectsJson() is true.
    $this->getJson('/api/auth/sso/callback?state='.$state.'&code=json-code')
        ->assertOk()
        ->assertJsonStructure([
            'token',
            'user' => ['id', 'sso_sub', 'name', 'email', 'role'],
        ])
        ->assertJsonPath('user.sso_sub', 'sso-json-001')
        ->assertJsonPath('user.role', 'penerima');
});
````

- [ ] **Step 2 — Run the new test and watch the browser case fail.** The JSON case already passes (unchanged behavior); the redirect case fails because `callback` always returns JSON 200, never a 302.

```bash
cd /Users/leavend/Project_DinSos_Bontang/backend && php artisan test tests/Feature/Auth/SsoCallbackSpaRedirectTest.php
```

Expected: the "redirects a browser-style callback" test FAILS — `Expected response status code [302] but received 200.` (or the `assertStatus(302)` assertion failing). The "still returns JSON" test PASSES. Overall: `Tests: 1 failed, 1 passed`.

- [ ] **Step 3 — Add the config key.** Add `spa_callback_url` to `backend/config/sso.php`, immediately after the `post_logout_redirect_uri` entry.

```php
    // Where the SSO returns the user after RP-initiated logout.
    'post_logout_redirect_uri' => env('SSO_POST_LOGOUT_REDIRECT_URI', 'http://localhost:5173/'),

    // Where a BROWSER-style SSO callback lands the user back inside the SPA.
    // The minted token is appended as ?token=...; the SPA must immediately
    // consume it and strip it from the URL (see Plan 5, Task 5).
    'spa_callback_url' => env('SSO_SPA_CALLBACK_URL', 'http://localhost:5173/auth/sso/callback'),
```

- [ ] **Step 4 — Add the env var to `.env.example`.** Insert `SSO_SPA_CALLBACK_URL` right after the `SSO_POST_LOGOUT_REDIRECT_URI` line.

```env
SSO_POST_LOGOUT_REDIRECT_URI=http://localhost:5173/
SSO_SPA_CALLBACK_URL=http://localhost:5173/auth/sso/callback
```

- [ ] **Step 5 — Implement the SPA-redirect branch.** In `backend/app/Http/Controllers/Auth/SsoController.php`, change the `callback` return type to `JsonResponse|RedirectResponse` and branch on `expectsJson()` after the token is minted and the audit is recorded. The JSON body is unchanged — it is just moved into the `expectsJson()` branch.

Change the method signature:

```php
    public function callback(Request $request): JsonResponse|RedirectResponse
```

Then replace the final return block (the `// 8. Return token + non-PII user summary.` section) with:

```php
        // 8a. Browser navigation (the SSO redirected the user's actual browser here):
        //     hand the SPA the token via a 302 to the configured SPA callback URL.
        //     SECURITY: token rides in the query string for this first-party handoff;
        //     the SPA MUST consume it and strip it from the URL immediately (Task 5).
        //     Never log this URL.
        if (! $request->expectsJson()) {
            $spaCallbackUrl = (string) config('sso.spa_callback_url');
            $separator = str_contains($spaCallbackUrl, '?') ? '&' : '?';
            $location = $spaCallbackUrl.$separator.http_build_query(
                ['token' => $token],
                '',
                '&',
                PHP_QUERY_RFC3986,
            );

            return redirect()->away($location);
        }

        // 8b. JSON client (the SPA's own XHR / all Task-4 tests): unchanged contract.
        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'sso_sub' => $user->sso_sub,
                'name' => $user->nama,
                'email' => $user->email,
                'role' => $user->role->value,
            ],
        ], 200);
```

`RedirectResponse` is already imported (`use Illuminate\Http\RedirectResponse;`), so no new imports are needed.

- [ ] **Step 6 — Run the new test and watch both cases pass.**

```bash
cd /Users/leavend/Project_DinSos_Bontang/backend && php artisan test tests/Feature/Auth/SsoCallbackSpaRedirectTest.php
```

Expected: `Tests: 2 passed`. The redirect assertion confirms `Location` starts with `http://localhost:5173/auth/sso/callback?` and carries a working `token`; the JSON case confirms the Task-4 `{token,user}` contract.

- [ ] **Step 7 — Run the full Auth feature suite to prove Task-4 behavior is preserved.** This must include the original `SsoCallbackTest.php`, plus the ability-separation, redirect, logout and backchannel tests, all still green.

```bash
cd /Users/leavend/Project_DinSos_Bontang/backend && php artisan test tests/Feature/Auth tests/Unit/Sso
```

Expected: all Auth feature tests and SSO unit tests PASS, `0 failed`. In particular `SsoCallbackTest.php` (which uses `getJson`, i.e. `expectsJson()`) is unaffected.

- [ ] **Step 8 — Run the entire backend suite (green gate).** No `migrate:fresh` needed; the suite uses `RefreshDatabase` against `dinsos_test`.

```bash
cd /Users/leavend/Project_DinSos_Bontang/backend && php artisan test
```

Expected: full suite PASSES, `Tests: N passed` with `0 failed`.

- [ ] **Step 9 — Commit.**

```bash
cd /Users/leavend/Project_DinSos_Bontang && git add backend/app/Http/Controllers/Auth/SsoController.php backend/config/sso.php backend/.env.example backend/tests/Feature/Auth/SsoCallbackSpaRedirectTest.php && git commit -m "feat(backend): redirect browser SSO callback to SPA with token

When the SSO callback is a browser navigation (not expectsJson), mint the
token then 302 to config('sso.spa_callback_url')?token=... so the user lands
back in the Vue SPA. JSON callers keep the existing {token,user} contract.
Adds SSO_SPA_CALLBACK_URL (config + .env.example).

Co-Authored-By: Claude Opus 4.8 <noreply@anthropic.com>"
```

---

### Task 2: Public layout + public dashboard view

**Files:**
- Create: `web/src/layouts/PublicLayout.vue`
- Create: `web/src/views/public/PublicDashboardView.vue`
- Test: `web/src/views/public/__tests__/PublicDashboardView.spec.ts`
- Test: `web/src/layouts/__tests__/PublicLayout.spec.ts`
- Modify: `web/src/router/index.ts` (add public `/` route + `PublicLayout`; staff routes untouched)

**Interfaces:**
- Consumes: `api` from `@/lib/api` (axios; no auth header required for `/public/*`, but a Bearer token is harmlessly attached if a session exists). `rupiah`, `disabilityJenisLabel` from `@/lib/format`. `RouterView`/`RouterLink` from `vue-router`. Backend `GET /api/public/dashboard` returning `{ summary: { total_penerima, total_dana, jumlah_difabel, ... }, total_dana: int, distribusi_desil: {"1"..."10": n}, difabel_per_jenis: { jenis: count }, penerima_per_kelurahan: { namaKel: count } }`.
- Produces: `PublicLayout.vue` (citizen-facing shell: header with title "Transparansi Bansos — DinSos Bontang", nav `Beranda` `/`, `Data Penerima` `/data-penerima`, button `Masuk / Cek Status` `/masuk`, footer + `<RouterView/>` slot). `PublicDashboardView.vue` (default export SFC mounting on `/`). Route name `public-dashboard`.

---

- [ ] **Step 1 — Write failing test for PublicDashboardView.** Create `web/src/views/public/__tests__/PublicDashboardView.spec.ts`. The view does not exist yet, so the import resolves to nothing and the suite fails.

```ts
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import PublicDashboardView from '../PublicDashboardView.vue'
import { api } from '@/lib/api'

vi.mock('@/lib/api', () => ({
  api: { get: vi.fn() },
}))

const mockedGet = vi.mocked(api.get)

const fixture = {
  summary: {
    total_penerima: 4321,
    total_dana: 2750000,
    jumlah_difabel: 96,
  },
  total_dana: 2750000,
  distribusi_desil: {
    '1': 120, '2': 90, '3': 60, '4': 40, '5': 0,
    '6': 0, '7': 0, '8': 0, '9': 0, '10': 12,
  },
  difabel_per_jenis: { fisik: 50, netra: 18, rungu_wicara: 28 },
  penerima_per_kelurahan: {
    'Kelurahan Bontang Lestari': 1800,
    'Kelurahan Berbas Pantai': 2521,
  },
}

describe('PublicDashboardView', () => {
  beforeEach(() => {
    mockedGet.mockReset()
  })

  it('menampilkan status memuat sebelum data tiba', () => {
    mockedGet.mockReturnValue(new Promise(() => {}))
    const wrapper = mount(PublicDashboardView)
    expect(wrapper.find('[data-test="public-dashboard-loading"]').exists()).toBe(true)
  })

  it('memanggil endpoint publik saat dipasang', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    mount(PublicDashboardView)
    await flushPromises()
    expect(mockedGet).toHaveBeenCalledWith('/public/dashboard')
  })

  it('menampilkan hero sambutan publik', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    const hero = wrapper.get('[data-test="public-hero"]').text()
    expect(hero).toContain('Transparansi Bantuan Sosial')
    expect(hero).toContain('Bontang')
  })

  it('menampilkan total dana dalam format Rupiah', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    expect(wrapper.get('[data-test="stat-total-dana"]').text()).toContain('Rp 2.750.000')
  })

  it('menampilkan angka total penerima dan jumlah difabel', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    expect(wrapper.get('[data-test="stat-total-penerima"]').text()).toContain('4.321')
    expect(wrapper.get('[data-test="stat-total-difabel"]').text()).toContain('96')
  })

  it('merender satu bar per desil 1..10', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    expect(wrapper.findAll('[data-test="bar-desil"]')).toHaveLength(10)
  })

  it('merender bar difabel per jenis dengan label Bahasa', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    const bars = wrapper.findAll('[data-test="bar-difabel"]')
    expect(bars).toHaveLength(3)
    const text = wrapper.get('[data-test="panel-difabel"]').text()
    expect(text).toContain('Fisik')
    expect(text).toContain('Netra (Penglihatan)')
    expect(text).toContain('Rungu-Wicara')
  })

  it('merender bar penerima per kelurahan', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    const bars = wrapper.findAll('[data-test="bar-kelurahan"]')
    expect(bars).toHaveLength(2)
    expect(wrapper.get('[data-test="panel-kelurahan"]').text()).toContain('Kelurahan Berbas Pantai')
  })

  it('menampilkan keadaan kosong saat tidak ada data difabel/kelurahan', async () => {
    mockedGet.mockResolvedValue({
      data: {
        summary: { total_penerima: 0, total_dana: 0, jumlah_difabel: 0 },
        total_dana: 0,
        distribusi_desil: {},
        difabel_per_jenis: {},
        penerima_per_kelurahan: {},
      },
    })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    expect(wrapper.find('[data-test="empty-difabel"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="empty-kelurahan"]').exists()).toBe(true)
    // Desil tetap 1..10 walau kosong.
    expect(wrapper.findAll('[data-test="bar-desil"]')).toHaveLength(10)
  })

  it('menampilkan keadaan galat dengan tombol coba lagi', async () => {
    mockedGet.mockRejectedValue(new Error('network'))
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    expect(wrapper.find('[data-test="public-dashboard-error"]').exists()).toBe(true)
  })
})
```

- [ ] **Step 2 — Run the test and SEE IT FAIL.**

```
cd web && npx vitest run src/views/public/__tests__/PublicDashboardView.spec.ts
```

Expected: failure — `Failed to resolve import "../PublicDashboardView.vue"` (file does not exist), suite errors out / 0 passing.

- [ ] **Step 3 — Implement `PublicDashboardView.vue`.** Create `web/src/views/public/PublicDashboardView.vue`. Reuses the Plan 3 inline-SVG/CSS bar approach (no chart lib), citizen-facing hero, teal gov palette, Bahasa strings, `rupiah()` for dana, `disabilityJenisLabel()` for jenis. Note the public summary key is `jumlah_difabel` (not `total_difabel`).

```vue
<script setup lang="ts">
import { onMounted, ref, computed } from 'vue'
import { api } from '@/lib/api'
import { rupiah, disabilityJenisLabel } from '@/lib/format'

interface PublicDashboardData {
  summary: Record<string, number>
  total_dana: number
  distribusi_desil: Record<string, number>
  difabel_per_jenis: Record<string, number>
  penerima_per_kelurahan: Record<string, number>
}

const loading = ref(true)
const error = ref<string | null>(null)
const data = ref<PublicDashboardData | null>(null)

const numberFmt = new Intl.NumberFormat('id-ID')
function angka(n: number | null | undefined): string {
  return numberFmt.format(typeof n === 'number' && Number.isFinite(n) ? n : 0)
}

const totalPenerima = computed(() => data.value?.summary?.total_penerima ?? 0)
const totalDifabel = computed(() => data.value?.summary?.jumlah_difabel ?? 0)
const totalDana = computed(() => data.value?.total_dana ?? data.value?.summary?.total_dana ?? 0)

// Desil selalu 1..10 berurutan agar grafik konsisten.
const desilBars = computed(() => {
  const src = data.value?.distribusi_desil ?? {}
  const rows = Array.from({ length: 10 }, (_, i) => {
    const key = String(i + 1)
    return { label: key, value: src[key] ?? 0 }
  })
  const max = Math.max(1, ...rows.map((r) => r.value))
  return rows.map((r) => ({ ...r, pct: Math.round((r.value / max) * 100) }))
})

const difabelBars = computed(() => {
  const src = data.value?.difabel_per_jenis ?? {}
  const rows = Object.entries(src).map(([jenis, value]) => ({
    label: disabilityJenisLabel(jenis),
    value,
  }))
  const max = Math.max(1, ...rows.map((r) => r.value))
  return rows.map((r) => ({ ...r, pct: Math.round((r.value / max) * 100) }))
})

const kelurahanBars = computed(() => {
  const src = data.value?.penerima_per_kelurahan ?? {}
  const rows = Object.entries(src)
    .map(([nama, value]) => ({ label: nama, value }))
    .sort((a, b) => b.value - a.value)
  const max = Math.max(1, ...rows.map((r) => r.value))
  return rows.map((r) => ({ ...r, pct: Math.round((r.value / max) * 100) }))
})

async function load() {
  loading.value = true
  error.value = null
  try {
    const res = await api.get('/public/dashboard')
    data.value = res.data as PublicDashboardData
  } catch {
    error.value = 'Gagal memuat data transparansi. Silakan coba lagi.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="space-y-8">
    <!-- Hero sambutan publik -->
    <div
      data-test="public-hero"
      class="overflow-hidden rounded-2xl bg-gradient-to-br from-teal-700 to-teal-900 px-6 py-10 text-white shadow-sm sm:px-10 sm:py-14"
    >
      <p class="text-sm font-medium uppercase tracking-wide text-teal-100">
        Dinas Sosial Kota Bontang
      </p>
      <h1 class="mt-2 max-w-2xl text-2xl font-bold leading-tight sm:text-4xl">
        Transparansi Bantuan Sosial untuk Warga Bontang
      </h1>
      <p class="mt-3 max-w-2xl text-sm text-teal-50 sm:text-base">
        Pantau penyaluran bantuan sosial secara terbuka. Data ditampilkan dalam bentuk ringkasan dan
        identitas penerima disamarkan untuk melindungi privasi.
      </p>
      <div class="mt-6 flex flex-wrap gap-3">
        <RouterLink
          to="/data-penerima"
          class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-teal-800 shadow-sm transition hover:bg-teal-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
        >
          Lihat Data Penerima
        </RouterLink>
        <RouterLink
          to="/masuk"
          class="rounded-lg border border-white/40 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
        >
          Cek Status Bansos Saya
        </RouterLink>
      </div>
    </div>

    <!-- Loading -->
    <div
      v-if="loading"
      data-test="public-dashboard-loading"
      class="flex items-center gap-3 rounded-lg border border-slate-200 bg-white p-8 text-slate-500 shadow-sm"
    >
      <span
        class="h-5 w-5 animate-spin rounded-full border-2 border-slate-300 border-t-teal-700"
        aria-hidden="true"
      ></span>
      <span>Memuat data transparansi…</span>
    </div>

    <!-- Error -->
    <div
      v-else-if="error"
      data-test="public-dashboard-error"
      class="rounded-lg border border-red-200 bg-red-50 p-6 text-red-700"
    >
      <p>{{ error }}</p>
      <button
        type="button"
        class="mt-3 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-red-400"
        @click="load"
      >
        Coba lagi
      </button>
    </div>

    <!-- Konten -->
    <div v-else-if="data" data-test="public-dashboard-content" class="space-y-6">
      <!-- Kartu ringkasan -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div
          data-test="stat-total-penerima"
          class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
        >
          <p class="text-sm font-medium text-slate-500">Total Penerima</p>
          <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-800">
            {{ angka(totalPenerima) }}
          </p>
        </div>

        <div
          data-test="stat-total-dana"
          class="rounded-lg border border-teal-200 bg-teal-50 p-5 shadow-sm"
        >
          <p class="text-sm font-medium text-teal-700">Total Dana Tersalurkan</p>
          <p class="mt-2 text-2xl font-semibold tabular-nums text-teal-800">
            {{ rupiah(totalDana) }}
          </p>
        </div>

        <div
          data-test="stat-total-difabel"
          class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
        >
          <p class="text-sm font-medium text-slate-500">Jumlah Difabel</p>
          <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-800">
            {{ angka(totalDifabel) }}
          </p>
        </div>
      </div>

      <!-- Panel grafik -->
      <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Distribusi Desil -->
        <div
          data-test="panel-desil"
          class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
        >
          <h2 class="text-base font-semibold text-slate-800">Distribusi Desil</h2>
          <p class="mt-1 text-xs text-slate-500">
            Jumlah penerima per peringkat kesejahteraan (desil 1–10).
          </p>
          <ul class="mt-4 space-y-2">
            <li
              v-for="bar in desilBars"
              :key="bar.label"
              data-test="bar-desil"
              class="flex items-center gap-3"
            >
              <span class="w-8 text-right text-sm font-medium tabular-nums text-slate-600">
                {{ bar.label }}
              </span>
              <span class="h-3 flex-1 overflow-hidden rounded-full bg-slate-100">
                <span
                  class="block h-full rounded-full bg-teal-600"
                  :style="{ width: bar.pct + '%' }"
                ></span>
              </span>
              <span class="w-12 text-right text-sm tabular-nums text-slate-700">
                {{ angka(bar.value) }}
              </span>
            </li>
          </ul>
        </div>

        <!-- Difabel per Jenis -->
        <div
          data-test="panel-difabel"
          class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
        >
          <h2 class="text-base font-semibold text-slate-800">Difabel per Jenis</h2>
          <p class="mt-1 text-xs text-slate-500">Sebaran penyandang disabilitas menurut jenis.</p>

          <p
            v-if="difabelBars.length === 0"
            data-test="empty-difabel"
            class="mt-6 rounded-lg border border-dashed border-slate-200 bg-slate-50 p-6 text-center text-sm text-slate-500"
          >
            Belum ada data difabel.
          </p>

          <ul v-else class="mt-4 space-y-3">
            <li v-for="bar in difabelBars" :key="bar.label" data-test="bar-difabel">
              <div class="flex items-center justify-between text-sm">
                <span class="font-medium text-slate-700">{{ bar.label }}</span>
                <span class="tabular-nums text-slate-600">{{ angka(bar.value) }}</span>
              </div>
              <span class="mt-1 block h-3 overflow-hidden rounded-full bg-slate-100">
                <span
                  class="block h-full rounded-full bg-amber-500"
                  :style="{ width: bar.pct + '%' }"
                ></span>
              </span>
            </li>
          </ul>
        </div>

        <!-- Penerima per Kelurahan -->
        <div
          data-test="panel-kelurahan"
          class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm lg:col-span-2"
        >
          <h2 class="text-base font-semibold text-slate-800">Penerima per Kelurahan</h2>
          <p class="mt-1 text-xs text-slate-500">Jumlah penerima bantuan menurut kelurahan.</p>

          <p
            v-if="kelurahanBars.length === 0"
            data-test="empty-kelurahan"
            class="mt-6 rounded-lg border border-dashed border-slate-200 bg-slate-50 p-6 text-center text-sm text-slate-500"
          >
            Belum ada data penerima per kelurahan.
          </p>

          <ul v-else class="mt-4 space-y-3">
            <li v-for="bar in kelurahanBars" :key="bar.label" data-test="bar-kelurahan">
              <div class="flex items-center justify-between text-sm">
                <span class="font-medium text-slate-700">{{ bar.label }}</span>
                <span class="tabular-nums text-slate-600">{{ angka(bar.value) }}</span>
              </div>
              <span class="mt-1 block h-3 overflow-hidden rounded-full bg-slate-100">
                <span
                  class="block h-full rounded-full bg-teal-700"
                  :style="{ width: bar.pct + '%' }"
                ></span>
              </span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </section>
</template>
```

- [ ] **Step 4 — Run the view test and SEE IT PASS.**

```
cd web && npx vitest run src/views/public/__tests__/PublicDashboardView.spec.ts
```

Expected: all tests pass (11 passed). If `RouterLink` warns as an unknown element under bare `mount`, it is harmless (Vue resolves it to a stub) — assertions target `data-test` content, not the link component.

- [ ] **Step 5 — Write failing test for `PublicLayout.vue`.** Create `web/src/layouts/__tests__/PublicLayout.spec.ts`. Stub `RouterView`/`RouterLink` via global stubs so we assert the header/nav/footer markup without a real router.

```ts
import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import PublicLayout from '../PublicLayout.vue'

const RouterLinkStub = {
  name: 'RouterLink',
  props: ['to'],
  template: '<a :href="to"><slot /></a>',
}

function mountLayout() {
  return mount(PublicLayout, {
    global: {
      stubs: {
        RouterView: { template: '<div data-test="router-outlet" />' },
        RouterLink: RouterLinkStub,
      },
    },
  })
}

describe('PublicLayout', () => {
  it('menampilkan judul portal publik', () => {
    const wrapper = mountLayout()
    expect(wrapper.get('[data-test="public-title"]').text()).toContain(
      'Transparansi Bansos — DinSos Bontang',
    )
  })

  it('menyediakan tautan navigasi publik', () => {
    const wrapper = mountLayout()
    const hrefs = wrapper.findAll('[data-test="public-nav"] a').map((a) => a.attributes('href'))
    expect(hrefs).toContain('/')
    expect(hrefs).toContain('/data-penerima')
  })

  it('menyediakan tombol masuk / cek status ke /masuk', () => {
    const wrapper = mountLayout()
    const masuk = wrapper.get('[data-test="public-masuk"]')
    expect(masuk.attributes('href')).toBe('/masuk')
    expect(masuk.text()).toContain('Masuk')
  })

  it('merender outlet RouterView untuk halaman publik', () => {
    const wrapper = mountLayout()
    expect(wrapper.find('[data-test="router-outlet"]').exists()).toBe(true)
  })

  it('menampilkan footer Dinas Sosial Kota Bontang', () => {
    const wrapper = mountLayout()
    expect(wrapper.get('[data-test="public-footer"]').text()).toContain('Dinas Sosial Kota Bontang')
  })
})
```

- [ ] **Step 6 — Run the layout test and SEE IT FAIL.**

```
cd web && npx vitest run src/layouts/__tests__/PublicLayout.spec.ts
```

Expected: failure — `Failed to resolve import "../PublicLayout.vue"` (file does not exist).

- [ ] **Step 7 — Implement `PublicLayout.vue`.** Create `web/src/layouts/PublicLayout.vue`: citizen-facing header (title + nav + Masuk button), `<RouterView/>` outlet, footer. Teal gov palette, responsive, Bahasa.

```vue
<script setup lang="ts">
import { RouterView, RouterLink } from 'vue-router'

const tahun = new Date().getFullYear()
</script>

<template>
  <div class="flex min-h-screen flex-col bg-slate-50">
    <!-- Header publik -->
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
        <RouterLink to="/" class="flex items-center gap-3">
          <span
            class="flex h-9 w-9 items-center justify-center rounded-lg bg-teal-700 text-sm font-bold text-white"
            aria-hidden="true"
          >
            DS
          </span>
          <span data-test="public-title" class="text-sm font-semibold text-slate-800 sm:text-base">
            Transparansi Bansos — DinSos Bontang
          </span>
        </RouterLink>

        <nav data-test="public-nav" class="flex items-center gap-1 sm:gap-2">
          <RouterLink
            to="/"
            class="rounded-md px-3 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-teal-700"
          >
            Beranda
          </RouterLink>
          <RouterLink
            to="/data-penerima"
            class="rounded-md px-3 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-teal-700"
          >
            Data Penerima
          </RouterLink>
          <RouterLink
            to="/masuk"
            data-test="public-masuk"
            class="rounded-lg bg-teal-700 px-3 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-400"
          >
            Masuk / Cek Status
          </RouterLink>
        </nav>
      </div>
    </header>

    <!-- Konten -->
    <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6">
      <RouterView />
    </main>

    <!-- Footer publik -->
    <footer
      data-test="public-footer"
      class="border-t border-slate-200 bg-white py-6 text-center text-xs text-slate-500"
    >
      <p>© {{ tahun }} Dinas Sosial Kota Bontang. Data identitas penerima disamarkan.</p>
    </footer>
  </div>
</template>
```

- [ ] **Step 8 — Run the layout test and SEE IT PASS.**

```
cd web && npx vitest run src/layouts/__tests__/PublicLayout.spec.ts
```

Expected: all tests pass (5 passed).

- [ ] **Step 9 — Wire the public `/` route without breaking staff routes.** Modify `web/src/router/index.ts`: add a public route record using `PublicLayout` as its layout component with the index child `public-dashboard`. Add imports near the existing layout/view imports, and insert the public record into the `routes` array BEFORE the staff/catch-all records. Do NOT change existing staff route paths, the `/login` route, or the global `beforeEach` guard (Task 4 finalizes warga guards). The public route carries `meta: {}` (no `requiresAuth`), so the existing guard lets guests through.

```ts
// --- add to the imports block at the top of src/router/index.ts ---
import PublicLayout from '@/layouts/PublicLayout.vue'
import PublicDashboardView from '@/views/public/PublicDashboardView.vue'
```

```ts
// --- insert as the FIRST element of the `routes` array (before staff/AppLayout routes) ---
  {
    path: '/',
    component: PublicLayout,
    children: [
      {
        path: '',
        name: 'public-dashboard',
        component: PublicDashboardView,
        meta: {},
      },
    ],
  },
```

Note: if the current router already maps `/` to a staff redirect/dashboard, change that staff entry's path to its dedicated staff path (e.g. the staff dashboard keeps living under the `AppLayout` record's existing child path) so `/` now resolves to the public portal. Keep all `requiresAuth`/`roles` meta on staff records untouched.

- [ ] **Step 10 — Typecheck + full frontend test run to confirm nothing regressed.**

```
cd web && npx vue-tsc --noEmit && npx vitest run
```

Expected: `vue-tsc` exits 0 (no type errors); Vitest reports all suites passing, including the new `PublicDashboardView` (11) and `PublicLayout` (5) specs, with the pre-existing staff suites still green.

- [ ] **Step 11 — Commit.**

```
cd web && git add src/layouts/PublicLayout.vue src/layouts/__tests__/PublicLayout.spec.ts src/views/public/PublicDashboardView.vue src/views/public/__tests__/PublicDashboardView.spec.ts src/router/index.ts && git commit -m "feat(web): public layout + public transparency dashboard view"
```

Expected: one commit created on `feat/sso-integration` containing the layout, view, both specs, and the router wiring.

---

### Task 3: Public penerima masked browse view

**Files:**
- Create: `web/src/views/public/PublicPenerimaView.vue`
- Create: `web/src/views/public/__tests__/PublicPenerimaView.spec.ts` (Test)
- Modify: (none — routing is finalized in Task 4)

**Interfaces:**
- Consumes: `GET /api/public/penerima` (no auth, throttled) → `{ data: Array<{ nama_mask: string, kelurahan: string, program: string, jenis: string, periode: string, status: string }>, meta: { current_page, last_page, from, to, total, per_page } }`; query params `?program_id`, `?kelurahan_id`, `?periode`, `?jenis`, `?page`. Reuses `@/lib/api` (`api`), `@/components/ui/DataTable.vue`, `@/components/ui/Pagination.vue`, `@/components/ui/StatusBadge.vue`, `@/components/ui/FormField.vue`, `@/layouts/PublicLayout.vue` (from Task 2), and `jenisBansosLabel` / `statusLabel` from `@/lib/format`.
- Produces: `PublicPenerimaView.vue` default export — a public, citizen-facing masked browse page mounted at `/data-penerima` (route wired in Task 4). No PII: only `nama_mask` is rendered; the response carries no NIK/alamat and the component never renders any.

- [ ] **Step 1 — Write the failing test.** Create `web/src/views/public/__tests__/PublicPenerimaView.spec.ts` with the full test below. It mocks `@/lib/api`, asserts masked rows render, asserts no plaintext NIK/alamat key is present, asserts a filter change re-fetches with the param, and asserts pagination is wired. (Stub `PublicLayout` so the test does not depend on Task 2 internals.)

```ts
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import PublicPenerimaView from '../PublicPenerimaView.vue'

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: { get: vi.fn() },
}))

import { api } from '@/lib/api'

const mockedGet = vi.mocked(api.get)

function makePage(overrides: Record<string, unknown> = {}) {
  return {
    data: {
      data: [
        {
          nama_mask: 'Bu*** S***',
          kelurahan: 'Bontang Baru',
          program: 'PKH 2026',
          jenis: 'pkh',
          periode: '2026-06',
          status: 'disalurkan',
        },
        {
          nama_mask: 'Pa*** R***',
          kelurahan: 'Api-Api',
          program: 'BPNT Tahap 2',
          jenis: 'bpnt',
          periode: '2026-06',
          status: 'pending',
        },
      ],
      meta: { current_page: 1, last_page: 3, from: 1, to: 2, total: 6, per_page: 2 },
      ...overrides,
    },
  }
}

const layoutStub = {
  name: 'PublicLayout',
  template: '<div><slot /></div>',
}

function mountView() {
  return mount(PublicPenerimaView, {
    global: {
      stubs: { PublicLayout: layoutStub },
    },
  })
}

describe('PublicPenerimaView', () => {
  beforeEach(() => {
    mockedGet.mockReset()
    mockedGet.mockResolvedValue(makePage())
  })

  it('fetches and renders masked rows from the public endpoint', async () => {
    const wrapper = mountView()
    await flushPromises()

    expect(mockedGet).toHaveBeenCalledWith('/public/penerima', { params: { page: 1 } })

    const text = wrapper.text()
    expect(text).toContain('Bu*** S***')
    expect(text).toContain('Pa*** R***')
    // jenis is mapped via jenisBansosLabel
    expect(text).toContain('Program Keluarga Harapan (PKH)')
    // status via StatusBadge label map
    expect(text).toContain('Disalurkan')

    const rows = wrapper.findAll('.data-row')
    expect(rows.length).toBe(2)
  })

  it('renders no plaintext PII (NIK / alamat) keys', async () => {
    const wrapper = mountView()
    await flushPromises()

    const html = wrapper.html()
    expect(html).not.toMatch(/\bnik\b/i)
    expect(html).not.toMatch(/\balamat\b/i)
    // 16-digit NIK pattern must never appear
    expect(html).not.toMatch(/\d{16}/)
  })

  it('shows the UU PDP masking note', async () => {
    const wrapper = mountView()
    await flushPromises()
    expect(wrapper.text()).toContain('Nama disamarkan demi perlindungan data pribadi (UU PDP)')
  })

  it('re-fetches with the jenis filter param when it changes', async () => {
    const wrapper = mountView()
    await flushPromises()
    mockedGet.mockClear()

    await wrapper.get('[data-test="filter-jenis"]').setValue('pkh')
    await flushPromises()

    expect(mockedGet).toHaveBeenCalledWith('/public/penerima', {
      params: { page: 1, jenis: 'pkh' },
    })
  })

  it('re-fetches with the periode filter param when it changes', async () => {
    const wrapper = mountView()
    await flushPromises()
    mockedGet.mockClear()

    await wrapper.get('[data-test="filter-periode"]').setValue('2026-06')
    await flushPromises()

    expect(mockedGet).toHaveBeenCalledWith('/public/penerima', {
      params: { page: 1, periode: '2026-06' },
    })
  })

  it('wires pagination to fetch the next page', async () => {
    const wrapper = mountView()
    await flushPromises()
    mockedGet.mockClear()

    await wrapper.get('[data-test="next"]').trigger('click')
    await flushPromises()

    expect(mockedGet).toHaveBeenCalledWith('/public/penerima', { params: { page: 2 } })
  })

  it('shows an empty state when the endpoint returns no rows', async () => {
    mockedGet.mockResolvedValue(makePage({ data: [], meta: { current_page: 1, last_page: 1, from: null, to: null, total: 0, per_page: 15 } }))
    const wrapper = mountView()
    await flushPromises()
    expect(wrapper.text()).toContain('Belum ada data penerima untuk filter ini.')
  })
})
```

- [ ] **Step 2 — Run the test and see it fail.** From `web/`:

```bash
npm run test:unit -- src/views/public/__tests__/PublicPenerimaView.spec.ts
```

Expected: failure — `Failed to resolve import "../PublicPenerimaView.vue"` (the SFC does not exist yet), so the suite errors out / all assertions fail.

- [ ] **Step 3 — Implement the view.** Create `web/src/views/public/PublicPenerimaView.vue`. Real, complete code — public masked browse page using `PublicLayout`, debounced-free immediate filter watch, `DataTable` `#cell-*` slots, `StatusBadge`, and `Pagination`. Only `nama_mask` is rendered; the component never reads or renders NIK/alamat.

```vue
<script setup lang="ts">
import { ref, reactive, watch, onMounted, computed } from 'vue'
import { api } from '@/lib/api'
import PublicLayout from '@/layouts/PublicLayout.vue'
import DataTable from '@/components/ui/DataTable.vue'
import Pagination from '@/components/ui/Pagination.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import FormField from '@/components/ui/FormField.vue'
import { jenisBansosLabel } from '@/lib/format'

interface PenerimaRow {
  nama_mask: string
  kelurahan: string
  program: string
  jenis: string
  periode: string
  status: string
}

interface Meta {
  current_page: number
  last_page: number
  from: number | null
  to: number | null
  total: number
  per_page: number
}

const rows = ref<PenerimaRow[]>([])
const loading = ref(false)
const meta = ref<Meta>({
  current_page: 1,
  last_page: 1,
  from: null,
  to: null,
  total: 0,
  per_page: 15,
})

const page = ref(1)
const filters = reactive({
  jenis: '',
  kelurahan_id: '',
  periode: '',
})

const columns = [
  { key: 'nama_mask', label: 'Nama (disamarkan)' },
  { key: 'kelurahan', label: 'Kelurahan' },
  { key: 'program', label: 'Program' },
  { key: 'periode', label: 'Periode' },
  { key: 'status', label: 'Status' },
]

// Jenis options derived from the shared label map (real enum keys, Bahasa labels).
const jenisOptions = Object.entries(jenisBansosLabel).map(([value, label]) => ({ value, label }))

const hasActiveFilters = computed(
  () => !!(filters.jenis || filters.kelurahan_id || filters.periode),
)

function buildParams() {
  const params: Record<string, unknown> = { page: page.value }
  if (filters.jenis) params.jenis = filters.jenis
  if (filters.kelurahan_id) params.kelurahan_id = filters.kelurahan_id
  if (filters.periode) params.periode = filters.periode
  return params
}

async function load() {
  loading.value = true
  try {
    const { data } = await api.get('/public/penerima', { params: buildParams() })
    rows.value = data.data
    meta.value = data.meta
  } finally {
    loading.value = false
  }
}

// Any filter change resets to page 1 then reloads.
watch(
  () => ({ ...filters }),
  () => {
    page.value = 1
    load()
  },
)

function onPageChange(next: number) {
  page.value = next
  load()
}

function resetFilters() {
  filters.jenis = ''
  filters.kelurahan_id = ''
  filters.periode = ''
}

onMounted(load)
</script>

<template>
  <PublicLayout>
    <section class="mx-auto w-full max-w-6xl px-4 py-10">
      <header class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Data Penerima Bansos</h1>
        <p class="mt-1 text-sm text-slate-600">
          Daftar penerima bantuan sosial di Kota Bontang yang dipublikasikan untuk transparansi.
        </p>
        <p
          class="mt-3 inline-flex items-start gap-2 rounded-lg bg-teal-50 px-3 py-2 text-sm text-teal-800 ring-1 ring-inset ring-teal-200"
          data-test="pdp-note"
        >
          <span aria-hidden="true">🔒</span>
          <span>Nama disamarkan demi perlindungan data pribadi (UU PDP).</span>
        </p>
      </header>

      <!-- Filters -->
      <form
        class="mb-6 grid grid-cols-1 gap-4 rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4"
        @submit.prevent
      >
        <FormField label="Jenis bantuan">
          <template #default="{ id }">
            <select
              :id="id"
              v-model="filters.jenis"
              data-test="filter-jenis"
              class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
            >
              <option value="">Semua jenis</option>
              <option v-for="opt in jenisOptions" :key="opt.value" :value="opt.value">
                {{ opt.label }}
              </option>
            </select>
          </template>
        </FormField>

        <FormField
          label="Kelurahan (ID)"
          v-model="filters.kelurahan_id"
          name="kelurahan_id"
          id="filter-kelurahan"
        />
        <!-- kelurahan_id is wired by id; the input above carries data-test via name fallback -->

        <FormField label="Periode (YYYY-MM)">
          <template #default="{ id }">
            <input
              :id="id"
              v-model="filters.periode"
              type="text"
              inputmode="numeric"
              placeholder="2026-06"
              data-test="filter-periode"
              class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
            />
          </template>
        </FormField>

        <div class="flex items-end">
          <button
            v-if="hasActiveFilters"
            type="button"
            data-test="reset-filters"
            class="rounded-md border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
            @click="resetFilters"
          >
            Atur ulang filter
          </button>
        </div>
      </form>

      <!-- Table -->
      <DataTable
        :columns="columns"
        :rows="rows"
        :loading="loading"
        empty-text="Belum ada data penerima untuk filter ini."
      >
        <template #cell-program="{ row }">
          <span class="font-medium text-slate-800">{{ row.program }}</span>
          <span class="ml-1 text-xs text-slate-500">· {{ jenisBansosLabel[row.jenis] ?? row.jenis }}</span>
        </template>
        <template #cell-status="{ value }">
          <StatusBadge :status="value" kind="disbursement" />
        </template>
        <template #empty>
          <div class="space-y-1">
            <p class="font-medium text-slate-600">Belum ada data penerima untuk filter ini.</p>
            <p class="text-sm text-slate-400">Coba ubah atau atur ulang filter di atas.</p>
          </div>
        </template>
      </DataTable>

      <div v-if="!loading && rows.length > 0" class="mt-2">
        <Pagination :meta="meta" @change="onPageChange" />
      </div>
    </section>
  </PublicLayout>
</template>
```

> Note: the `jenis` value is presented to the public only through `jenisBansosLabel` (and the masked `program` name); the raw `jenis` key is never shown as PII. The response never contains NIK/alamat, and the template never references them — satisfying the no-PII assertion.

- [ ] **Step 4 — Run the test and see it pass.** From `web/`:

```bash
npm run test:unit -- src/views/public/__tests__/PublicPenerimaView.spec.ts
```

Expected: all tests in `PublicPenerimaView` pass (7 passed), e.g. `Test Files 1 passed (1)` / `Tests 7 passed (7)`.

- [ ] **Step 5 — Typecheck + full suite sanity.** From `web/`, confirm no type regressions and the whole frontend suite is still green:

```bash
npm run type-check && npm run test:unit
```

Expected: `type-check` exits 0; Vitest reports all test files passing (including the new `PublicPenerimaView` file).

- [ ] **Step 6 — Commit.** From repo root:

```bash
git add web/src/views/public/PublicPenerimaView.vue web/src/views/public/__tests__/PublicPenerimaView.spec.ts
git commit -m "feat(web): add public masked penerima browse view (UU PDP note + filters + pagination)"
```

Expected: a single commit recording the new public penerima view and its test.
```

---

### Task 4: Auth store (warga) + multi-audience router

**Files:**
- Modify: `web/src/stores/auth.ts`
- Modify: `web/src/router/index.ts`
- Modify: `web/src/lib/api.ts` (only if a `loginPin` 401 must NOT hard-redirect to staff `/login` — see Step 9; verify first, change only if needed)
- Test: `web/src/stores/auth.spec.ts` (extend; keep existing cases green)
- Test: `web/src/router/__tests__/guards.spec.ts` (extend; keep existing cases green)
- Create (lazy-route stubs, only if a sibling task has not yet created them): `web/src/layouts/PublicLayout.vue`, `web/src/layouts/WargaLayout.vue`, `web/src/views/public/PublicDashboardView.vue`, `web/src/views/public/PublicPenerimaView.vue`, `web/src/views/warga/WargaLoginView.vue`, `web/src/views/warga/SsoCallbackView.vue`, `web/src/views/warga/CekStatusView.vue`, `web/src/views/warga/BindView.vue`, `web/src/views/warga/SetPinView.vue`

**Interfaces:**
- Consumes: `api` + `TOKEN_KEY` from `@/lib/api`; backend `POST /api/auth/pin/login {nik,pin} -> {token, user:{id,nama,role:'penerima'}}`; `GET /api/auth/sso/redirect?mode=json -> {authorize_url}`; `GET /api/auth/me -> {user}` (penerima `me` returns `{user:{id,nama,role:'penerima'}}`).
- Produces: extended `useAuthStore` actions `loginPin`, `startSso`, `setTokenFromCallback` + getters `isPenerima`, `isStaff`; a three-audience `routes` array + `attachGuards(router)` whose guard treats public routes as always-allowed, sends unauthenticated warga-route hits to `/masuk`, sends penerima→staff-route hits to `/forbidden`, and lands authenticated users by role.

---

- [ ] **Step 1 — Failing test: `loginPin` stores a penerima token + user and persists.**
  Add to `web/src/stores/auth.spec.ts`, inside the existing `describe('useAuthStore', …)` block (after the `login` test):

  ```ts
  it('loginPin stores a penerima token + user and persists token', async () => {
    mockedApi.post.mockResolvedValueOnce({
      data: {
        token: 'pin-tok-77',
        user: { id: 51, nama: 'Warga Uji', role: 'penerima' },
      },
    })

    const store = useAuthStore()
    await store.loginPin('6471010101010001', '123456')

    expect(mockedApi.post).toHaveBeenCalledWith('/auth/pin/login', {
      nik: '6471010101010001',
      pin: '123456',
    })
    expect(store.token).toBe('pin-tok-77')
    expect(store.user?.nama).toBe('Warga Uji')
    expect(store.user?.role).toBe('penerima')
    expect(store.isAuthenticated).toBe(true)
    expect(store.isPenerima).toBe(true)
    expect(store.isStaff).toBe(false)
    expect(localStorage.getItem(TOKEN_KEY)).toBe('pin-tok-77')
  })

  it('startSso returns the authorize_url from the API', async () => {
    mockedApi.get.mockResolvedValueOnce({
      data: { authorize_url: 'https://sso.bontang.test/oauth/authorize?client_id=dinsos&state=abc' },
    })

    const store = useAuthStore()
    const url = await store.startSso()

    expect(mockedApi.get).toHaveBeenCalledWith('/auth/sso/redirect', {
      params: { mode: 'json' },
    })
    expect(url).toBe('https://sso.bontang.test/oauth/authorize?client_id=dinsos&state=abc')
  })

  it('setTokenFromCallback stores the token then loads the user via fetchMe', async () => {
    mockedApi.get.mockResolvedValueOnce({
      data: { user: { id: 52, nama: 'Warga SSO', role: 'penerima' } },
    })

    const store = useAuthStore()
    await store.setTokenFromCallback('sso-tok-99')

    expect(store.token).toBe('sso-tok-99')
    expect(localStorage.getItem(TOKEN_KEY)).toBe('sso-tok-99')
    expect(mockedApi.get).toHaveBeenCalledWith('/auth/me')
    expect(store.user?.nama).toBe('Warga SSO')
    expect(store.isPenerima).toBe(true)
  })

  it('isStaff is true for staff roles and false for penerima', () => {
    const store = useAuthStore()
    store.user = { id: 1, nama: 'Op', role: 'operator' } as never
    expect(store.isStaff).toBe(true)
    expect(store.isPenerima).toBe(false)
    store.user = { id: 2, nama: 'Warga', role: 'penerima' } as never
    expect(store.isStaff).toBe(false)
    expect(store.isPenerima).toBe(true)
  })
  ```

- [ ] **Step 2 — Run the store test and SEE IT FAIL.**
  Command (run from `web/`):
  ```
  npm --prefix web run test:unit -- src/stores/auth.spec.ts
  ```
  Expected: the 4 new cases FAIL — TypeScript/runtime errors such as `store.loginPin is not a function`, `store.startSso is not a function`, `store.setTokenFromCallback is not a function`, and `isPenerima`/`isStaff` being `undefined`. The 6 pre-existing cases still PASS.

- [ ] **Step 3 — Implement the warga additions in `web/src/stores/auth.ts`.**
  Widen `Role`, add `role` to the type union, make `email` optional (penerima `me` has no email), then add the getters + actions. Replace the file contents:

  ```ts
  import { defineStore } from 'pinia'
  import { api, TOKEN_KEY } from '@/lib/api'

  export type StaffRole = 'admin' | 'operator' | 'viewer'
  export type Role = StaffRole | 'penerima'

  export const STAFF_ROLES: StaffRole[] = ['admin', 'operator', 'viewer']

  export interface AuthUser {
    id: number
    nama: string
    role: Role
    // Staff users carry an email; penerima (warga) users do not.
    email?: string
  }

  interface AuthState {
    user: AuthUser | null
    token: string | null
  }

  export const useAuthStore = defineStore('auth', {
    state: (): AuthState => ({
      user: null,
      token: localStorage.getItem(TOKEN_KEY),
    }),

    getters: {
      isAuthenticated: (state): boolean => !!state.token,
      isStaff: (state): boolean =>
        !!state.user && (STAFF_ROLES as string[]).includes(state.user.role),
      isPenerima: (state): boolean => state.user?.role === 'penerima',
      hasRole:
        (state) =>
        (...roles: string[]): boolean =>
          !!state.user && roles.includes(state.user.role),
    },

    actions: {
      async login(email: string, password: string): Promise<void> {
        const { data } = await api.post<{ token: string; user: AuthUser }>('/auth/login', {
          email,
          password,
        })
        this.token = data.token
        this.user = data.user
        localStorage.setItem(TOKEN_KEY, data.token)
      },

      // Warga (penerima) login via NIK + PIN.
      async loginPin(nik: string, pin: string): Promise<void> {
        const { data } = await api.post<{ token: string; user: AuthUser }>('/auth/pin/login', {
          nik,
          pin,
        })
        this.token = data.token
        this.user = data.user
        localStorage.setItem(TOKEN_KEY, data.token)
      },

      // Ask the backend for the SSO authorize URL (JSON mode for the SPA).
      async startSso(): Promise<string> {
        const { data } = await api.get<{ authorize_url: string }>('/auth/sso/redirect', {
          params: { mode: 'json' },
        })
        return data.authorize_url
      },

      // Called on the SSO callback page: persist the minted token, then load the user.
      async setTokenFromCallback(token: string): Promise<void> {
        this.token = token
        localStorage.setItem(TOKEN_KEY, token)
        await this.fetchMe()
      },

      async logout(): Promise<void> {
        try {
          await api.post('/auth/logout')
        } catch {
          // Best effort: clear local state regardless of the server response.
        } finally {
          this.token = null
          this.user = null
          localStorage.removeItem(TOKEN_KEY)
        }
      },

      async fetchMe(): Promise<void> {
        const { data } = await api.get<{ user: AuthUser }>('/auth/me')
        this.user = data.user
      },
    },
  })
  ```

- [ ] **Step 4 — Run the store test and SEE IT PASS.**
  Command:
  ```
  npm --prefix web run test:unit -- src/stores/auth.spec.ts
  ```
  Expected: all 10 cases PASS (`Tests  10 passed`). No type errors.

- [ ] **Step 5 — Ensure lazy-route targets exist (stubs only if absent).**
  The router will `import()` nine views/layouts. The full implementations are authored in sibling tasks (2, 3, 5); for this task the guard tests never mount them, but the module paths must resolve under `vite-tsconfig-paths`. Check what already exists:
  ```
  ls web/src/layouts/PublicLayout.vue web/src/layouts/WargaLayout.vue web/src/views/public web/src/views/warga 2>/dev/null
  ```
  For any path that does NOT yet exist, create a minimal valid SFC stub so the route table resolves (a sibling task overwrites it with the real view). Each stub uses the teal gov palette + Bahasa so even the interim render is coherent. Create only the missing ones:

  `web/src/layouts/PublicLayout.vue`
  ```vue
  <script setup lang="ts"></script>

  <template>
    <div class="min-h-screen bg-slate-50 text-slate-800">
      <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-4">
          <RouterLink to="/" class="text-lg font-semibold text-teal-700">
            DinSos Bontang &mdash; Portal Transparansi
          </RouterLink>
          <nav class="flex items-center gap-4 text-sm font-medium text-slate-600">
            <RouterLink to="/" class="hover:text-teal-700">Beranda</RouterLink>
            <RouterLink to="/data-penerima" class="hover:text-teal-700">Data Penerima</RouterLink>
            <RouterLink
              to="/masuk"
              class="rounded-lg bg-teal-700 px-3 py-1.5 text-white hover:bg-teal-800"
            >
              Cek Status / Masuk
            </RouterLink>
          </nav>
        </div>
      </header>
      <main class="mx-auto max-w-6xl px-4 py-8">
        <RouterView />
      </main>
      <footer class="border-t border-slate-200 py-6 text-center text-xs text-slate-500">
        Dinas Sosial Kota Bontang &middot; Data bansos disajikan secara anonim
      </footer>
    </div>
  </template>
  ```

  `web/src/layouts/WargaLayout.vue`
  ```vue
  <script setup lang="ts">
  import { useRouter } from 'vue-router'
  import { useAuthStore } from '@/stores/auth'

  const auth = useAuthStore()
  const router = useRouter()

  async function keluar(): Promise<void> {
    await auth.logout()
    await router.push('/masuk')
  }
  </script>

  <template>
    <div class="min-h-screen bg-slate-50 text-slate-800">
      <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-3xl items-center justify-between px-4 py-4">
          <span class="text-base font-semibold text-teal-700">Area Warga</span>
          <button
            type="button"
            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-100"
            @click="keluar"
          >
            Keluar
          </button>
        </div>
      </header>
      <main class="mx-auto max-w-3xl px-4 py-8">
        <RouterView />
      </main>
    </div>
  </template>
  ```

  `web/src/views/public/PublicDashboardView.vue`, `web/src/views/public/PublicPenerimaView.vue`, `web/src/views/warga/WargaLoginView.vue`, `web/src/views/warga/SsoCallbackView.vue`, `web/src/views/warga/CekStatusView.vue`, `web/src/views/warga/BindView.vue`, `web/src/views/warga/SetPinView.vue` — for each missing file create the same minimal placeholder, substituting the Bahasa title:
  ```vue
  <script setup lang="ts"></script>

  <template>
    <section class="rounded-lg border border-slate-200 bg-white p-6">
      <h1 class="text-xl font-semibold text-teal-700">{{ '<<JUDUL>>' }}</h1>
      <p class="mt-2 text-sm text-slate-600">Halaman sedang disiapkan.</p>
    </section>
  </template>
  ```
  Titles to use: PublicDashboardView → `Beranda`, PublicPenerimaView → `Data Penerima`, WargaLoginView → `Masuk`, SsoCallbackView → `Memproses Masuk`, CekStatusView → `Cek Status Bansos`, BindView → `Tautkan Data`, SetPinView → `Atur PIN`.

- [ ] **Step 6 — Failing test: three-audience router guard.**
  Append these cases to `web/src/router/__tests__/guards.spec.ts`, inside the existing `describe('router guards', …)` block (after the last existing case). These cover public access, the warga-vs-staff split, and the role-based block:

  ```ts
  it('lets a guest view the public beranda at /', async () => {
    const router = makeRouter()
    await router.push('/')
    await router.isReady()
    expect(router.currentRoute.value.name).toBe('public.dashboard')
    expect(router.currentRoute.value.path).toBe('/')
  })

  it('lets a guest view /data-penerima without auth', async () => {
    const router = makeRouter()
    await router.push('/data-penerima')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/data-penerima')
  })

  it('lets a guest reach the warga login at /masuk', async () => {
    const router = makeRouter()
    await router.push('/masuk')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/masuk')
  })

  it('redirects an unauthenticated user from a warga route to /masuk (not /login)', async () => {
    const router = makeRouter()
    await router.push('/warga/cek-status')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/masuk')
  })

  it('allows a penerima to reach /warga/cek-status', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-warga'
    auth.user = { id: 60, nama: 'Warga Uji', role: 'penerima' }
    const router = makeRouter()
    await router.push('/warga/cek-status')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/warga/cek-status')
  })

  it('blocks a penerima from a staff route (/households) with /forbidden', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-warga'
    auth.user = { id: 61, nama: 'Warga Uji', role: 'penerima' }
    const router = makeRouter()
    await router.push('/households')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/forbidden')
  })

  it('sends a staff user hitting a warga route back to /dashboard', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-staff'
    auth.user = { id: 62, nama: 'Admin Uji', email: 'a@example.test', role: 'admin' }
    const router = makeRouter()
    await router.push('/warga/cek-status')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/dashboard')
  })

  it('redirects an authenticated penerima away from /masuk to /warga/cek-status', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-warga'
    auth.user = { id: 63, nama: 'Warga Uji', role: 'penerima' }
    const router = makeRouter()
    await router.push('/masuk')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/warga/cek-status')
  })
  ```

- [ ] **Step 7 — Run the guard test and SEE IT FAIL.**
  Command:
  ```
  npm --prefix web run test:unit -- src/router/__tests__/guards.spec.ts
  ```
  Expected: the new cases FAIL — e.g. `/` resolves to a redirect toward `/dashboard` (existing behaviour) instead of `public.dashboard`; `/data-penerima` and `/warga/*` are unknown and fall through the catch-all to `/dashboard`; the penerima/staff split is not yet enforced. The 7 pre-existing guard cases still PASS.

- [ ] **Step 8 — Rework `web/src/router/index.ts` for three audiences.**
  Replace the file. Public routes (no `requiresAuth`) live under `PublicLayout`; guest warga pages (`/masuk`, `/auth/sso/callback`) are standalone (no layout chrome / their own); warga routes (`requiresAuth`, `roles:['penerima']`) live under `WargaLayout`; the staff block under `AppLayout` is unchanged except its index `redirect` moves from `/` to `/dashboard` (staff index is now `/dashboard`, since `/` is the public beranda). The guard adds audience logic before the existing role check.

  ```ts
  import {
    createRouter,
    createWebHistory,
    type Router,
    type RouteRecordRaw,
  } from 'vue-router'
  import AppLayout from '@/layouts/AppLayout.vue'
  import AuthLayout from '@/layouts/AuthLayout.vue'
  import PublicLayout from '@/layouts/PublicLayout.vue'
  import WargaLayout from '@/layouts/WargaLayout.vue'
  import { useAuthStore } from '@/stores/auth'

  declare module 'vue-router' {
    interface RouteMeta {
      requiresAuth?: boolean
      roles?: string[]
      // Marks the warga audience so guests are sent to /masuk (not staff /login).
      audience?: 'public' | 'warga' | 'staff'
    }
  }

  export const routes: RouteRecordRaw[] = [
    // ---- PUBLIC (no auth) ----
    {
      path: '/',
      component: PublicLayout,
      meta: { audience: 'public' },
      children: [
        {
          path: '',
          name: 'public.dashboard',
          component: () => import('@/views/public/PublicDashboardView.vue'),
        },
        {
          path: 'data-penerima',
          name: 'public.penerima',
          component: () => import('@/views/public/PublicPenerimaView.vue'),
        },
      ],
    },

    // ---- GUEST WARGA (login + SSO callback; no layout chrome) ----
    {
      path: '/masuk',
      name: 'warga.login',
      meta: { audience: 'warga' },
      component: () => import('@/views/warga/WargaLoginView.vue'),
    },
    {
      path: '/auth/sso/callback',
      name: 'warga.sso-callback',
      meta: { audience: 'warga' },
      component: () => import('@/views/warga/SsoCallbackView.vue'),
    },

    // ---- WARGA (role: penerima) ----
    {
      path: '/warga',
      component: WargaLayout,
      meta: { requiresAuth: true, roles: ['penerima'], audience: 'warga' },
      children: [
        { path: '', redirect: '/warga/cek-status' },
        {
          path: 'cek-status',
          name: 'warga.cek-status',
          component: () => import('@/views/warga/CekStatusView.vue'),
        },
        {
          path: 'tautkan',
          name: 'warga.bind',
          component: () => import('@/views/warga/BindView.vue'),
        },
        {
          path: 'pin',
          name: 'warga.set-pin',
          component: () => import('@/views/warga/SetPinView.vue'),
        },
      ],
    },

    // ---- STAFF (existing; unchanged routes, index now /dashboard) ----
    {
      path: '/login',
      component: AuthLayout,
      meta: { audience: 'staff' },
      children: [
        {
          path: '',
          name: 'login',
          component: () => import('@/views/LoginView.vue'),
        },
      ],
    },
    {
      path: '/dashboard',
      component: AppLayout,
      meta: { requiresAuth: true, audience: 'staff' },
      children: [
        { path: '', redirect: '/dashboard/home' },
        {
          path: 'home',
          name: 'dashboard',
          component: () => import('@/views/DashboardView.vue'),
        },
      ],
    },
    {
      path: '/',
      component: AppLayout,
      meta: { requiresAuth: true, audience: 'staff' },
      children: [
        {
          path: 'households',
          name: 'households.list',
          component: () => import('@/views/households/HouseholdsListView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
        },
        {
          path: 'households/baru',
          name: 'households.create',
          component: () => import('@/views/households/HouseholdFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: 'households/:id/edit',
          name: 'households.edit',
          component: () => import('@/views/households/HouseholdFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: 'individuals',
          name: 'individuals.list',
          component: () => import('@/views/individuals/IndividualsListView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
        },
        {
          path: 'individuals/baru',
          name: 'individuals.create',
          component: () => import('@/views/individuals/IndividualFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: 'individuals/:id/edit',
          name: 'individuals.edit',
          component: () => import('@/views/individuals/IndividualFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: 'programs',
          name: 'programs',
          component: () => import('@/views/programs/ProgramsListView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
        },
        {
          path: 'programs/baru',
          name: 'program-baru',
          component: () => import('@/views/programs/ProgramFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: 'programs/:id/edit',
          name: 'program-edit',
          component: () => import('@/views/programs/ProgramFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: 'disbursements',
          name: 'disbursements.list',
          component: () => import('@/views/disbursements/DisbursementsListView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
        },
        {
          path: 'disbursements/baru',
          name: 'disbursements.create',
          component: () => import('@/views/disbursements/DisbursementFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: 'disbursements/:id/edit',
          name: 'disbursements.edit',
          component: () => import('@/views/disbursements/DisbursementFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: 'users',
          name: 'users',
          meta: { requiresAuth: true, roles: ['admin'] },
          component: () => import('@/views/users/UsersListView.vue'),
        },
        {
          path: 'users/baru',
          name: 'users.create',
          meta: { requiresAuth: true, roles: ['admin'] },
          component: () => import('@/views/users/UserFormView.vue'),
        },
        {
          path: 'users/:id/edit',
          name: 'users.edit',
          meta: { requiresAuth: true, roles: ['admin'] },
          component: () => import('@/views/users/UserFormView.vue'),
        },
        {
          path: 'import',
          name: 'imports',
          component: () => import('@/views/imports/ImportsListView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
        },
        {
          path: 'import/wizard',
          name: 'import-wizard',
          component: () => import('@/views/imports/ImportWizardView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: 'audit',
          name: 'audit',
          meta: { roles: ['admin'] },
          component: () => import('@/views/AuditView.vue'),
        },
        {
          path: 'forbidden',
          name: 'forbidden',
          component: () => import('@/views/ForbiddenView.vue'),
        },
      ],
    },

    // ---- Catch-all: send to the public beranda ----
    {
      path: '/:pathMatch(.*)*',
      redirect: '/',
    },
  ]

  // Where an authenticated user should land by role.
  function homeFor(role: string | undefined): string {
    return role === 'penerima' ? '/warga/cek-status' : '/dashboard'
  }

  export function attachGuards(router: Router): void {
    router.beforeEach(async (to) => {
      const auth = useAuthStore()

      // Restore the user from a persisted token before deciding anything.
      if (auth.token && !auth.user) {
        try {
          await auth.fetchMe()
        } catch {
          await auth.logout()
        }
      }

      const audience = to.meta.audience
      const isWargaRoute = audience === 'warga'
      const isStaffRoute = audience === 'staff'

      // Public routes are always allowed.
      if (audience === 'public') {
        return true
      }

      // Guest landing pages: /masuk and the SSO callback (warga audience, no requiresAuth).
      if (isWargaRoute && !to.meta.requiresAuth) {
        // An authenticated user should not sit on the warga login page.
        if (auth.isAuthenticated) {
          return { path: homeFor(auth.user?.role) }
        }
        return true
      }

      // Authenticated user visiting the staff /login → their home.
      if (auth.isAuthenticated && to.name === 'login') {
        return { path: homeFor(auth.user?.role) }
      }

      // Protected route but not authenticated → audience-correct sign-in.
      if (to.meta.requiresAuth && !auth.isAuthenticated) {
        return { path: isWargaRoute ? '/masuk' : '/login' }
      }

      // Cross-audience: penerima must not reach staff; staff must not reach warga.
      if (auth.isAuthenticated) {
        if (isStaffRoute && auth.isPenerima) {
          return { path: '/forbidden' }
        }
        if (isWargaRoute && auth.isStaff) {
          return { path: '/dashboard' }
        }
      }

      // Specific role gate.
      if (to.meta.roles && !auth.hasRole(...to.meta.roles)) {
        return { path: '/forbidden' }
      }

      return true
    })
  }

  const router = createRouter({
    history: createWebHistory(import.meta.env.BASE_URL),
    routes,
  })

  attachGuards(router)

  export default router
  ```

  Note on `/forbidden`: it now lives under the staff `AppLayout` block (`/forbidden`). A penerima blocked from a staff route is redirected to `/forbidden`, which itself is a staff-audience route — but it carries no `roles` and no per-route `requiresAuth` override beyond the parent. To avoid a redirect loop (penerima → `/forbidden` → blocked again), the penerima→staff block targets `/forbidden` only and the guard's cross-audience check fires before the role check; verify in Step 9 that the test `blocks a penerima from a staff route` lands and STAYS at `/forbidden` (Vue Router resolves the redirect once; the subsequent navigation to `/forbidden` re-runs the guard and would re-block). If the test shows a loop, change the penerima-block target to a dedicated `audience:'warga'`-neutral path: redirect penerima to `'/'` (public beranda) instead of `/forbidden`. Pick whichever the test confirms; do not leave a loop.

- [ ] **Step 9 — Run the guard test and SEE IT PASS; resolve the `/forbidden` audience per the Step 8 note.**
  Command:
  ```
  npm --prefix web run test:unit -- src/router/__tests__/guards.spec.ts
  ```
  Expected target: all 15 guard cases PASS. If `blocks a penerima from a staff route` loops or fails (because `/forbidden` is itself staff-audience), apply the fallback from Step 8 — make the penerima cross-audience block redirect to `'/'`, and update that test's expectation to `'/'`:
  ```ts
  it('blocks a penerima from a staff route (/households) and sends them to the public beranda', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-warga'
    auth.user = { id: 61, nama: 'Warga Uji', role: 'penerima' }
    const router = makeRouter()
    await router.push('/households')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/')
  })
  ```
  Re-run until green. Confirm the 7 original guard cases (unauth `/households`→`/login`, operator→`/users`→`/forbidden`, admin→`/users`, auth→`/login`→`/dashboard`, unknown→catch-all, fetchMe restore on `/dashboard`, fetchMe failure→`/login`) all still PASS — note the unknown-path test previously expected `/dashboard`; with the catch-all now → `/`, that specific original assertion changes. Update it:
  ```ts
  it('redirects unknown paths to the public beranda via catch-all', async () => {
    const router = makeRouter()
    await router.push('/jalan-tidak-ada')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/')
  })
  ```
  (The original catch-all test asserted `/dashboard`; the public beranda is the correct anonymous landing now. This is the only intentional behaviour change to an existing case.)

- [ ] **Step 10 — Verify the staff `401 → /login` hard-redirect still suits warga (api.ts check).**
  Read `web/src/lib/api.ts`. Its response interceptor hard-redirects to `/login` on 401. A warga whose PIN token expires would be bounced to the staff login. This is acceptable for Plan 5 (the staff `/login` is reachable and a stale token is cleared), so DO NOT change `api.ts` unless a sibling task requires warga-specific 401 handling. Leave as-is. (No code change in this step; this is an explicit decision to record.)

- [ ] **Step 11 — Full type-check + unit suite (regression gate).**
  Commands (from repo root):
  ```
  npm --prefix web run type-check
  npm --prefix web run test:unit -- run
  ```
  Expected: `type-check` exits 0 (the widened `Role`/optional `email` and new `audience` meta type-check cleanly). The full Vitest run reports all suites PASS, including the unchanged store cases and every prior Plan 3 view/component spec — no regressions.

- [ ] **Step 12 — Commit.**
  ```
  git add web/src/stores/auth.ts web/src/stores/auth.spec.ts web/src/router/index.ts web/src/router/__tests__/guards.spec.ts web/src/layouts/PublicLayout.vue web/src/layouts/WargaLayout.vue web/src/views/public web/src/views/warga
  git commit -m "feat(web): warga auth store actions + multi-audience router guard"
  ```
  (Only `git add` the stub layout/view files that this task actually created; sibling tasks own the real implementations.) Commit message footer per repo convention:
  ```
  Co-Authored-By: Claude Opus 4.8 <noreply@anthropic.com>
  ```

---

### Task 5: Warga login + SSO callback page

**Files:**
- Create: `web/src/views/warga/WargaLoginView.vue`
- Create: `web/src/views/warga/SsoCallbackView.vue`
- Test: `web/src/views/warga/__tests__/WargaLoginView.spec.ts`
- Test: `web/src/views/warga/__tests__/SsoCallbackView.spec.ts`

**Interfaces:**
- Consumes (from `src/stores/auth.ts`, added in Task 2): `loginPin(nik: string, pin: string): Promise<void>`, `startSso(): Promise<string>` (resolves to `authorize_url`), `setTokenFromCallback(token: string): Promise<void>`.
- Consumes (UI): `src/components/ui/FormField.vue`, `src/components/ui/AppButton.vue`.
- Consumes (routing): `vue-router` `useRouter`, named/path routes `/warga/cek-status` and `/masuk` (registered in Task 6).
- Produces: two route view components mounted by the router in Task 6 (`/masuk` -> `WargaLoginView`, `/auth/sso/callback` -> `SsoCallbackView`).

**Steps:**

- [ ] **Step 1** Write the failing test for `WargaLoginView`. Create `web/src/views/warga/__tests__/WargaLoginView.spec.ts`. Mock `vue-router` and the auth store; assert the PIN form calls `loginPin` and navigates, surfaces a generic error, and the SSO button calls `startSso` then `window.location.assign`.

```ts
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'

const push = vi.fn()
vi.mock('vue-router', () => ({
  useRouter: () => ({ push }),
}))

const loginPin = vi.fn()
const startSso = vi.fn()
vi.mock('@/stores/auth', () => ({
  useAuthStore: () => ({ loginPin, startSso }),
}))

import WargaLoginView from '../WargaLoginView.vue'

describe('WargaLoginView', () => {
  beforeEach(() => {
    push.mockReset()
    loginPin.mockReset()
    startSso.mockReset()
  })

  function fill(wrapper: ReturnType<typeof mount>, nik: string, pin: string) {
    return Promise.all([
      wrapper.get('[data-test="nik"]').setValue(nik),
      wrapper.get('[data-test="pin"]').setValue(pin),
    ])
  }

  it('submits loginPin with {nik, pin} and routes to cek-status on success', async () => {
    loginPin.mockResolvedValue(undefined)
    const wrapper = mount(WargaLoginView)
    await fill(wrapper, '1234567890123456', '123456')
    await wrapper.get('[data-test="pin-form"]').trigger('submit.prevent')
    await flushPromises()

    expect(loginPin).toHaveBeenCalledWith('1234567890123456', '123456')
    expect(push).toHaveBeenCalledWith('/warga/cek-status')
    expect(wrapper.text()).not.toContain('NIK atau PIN salah.')
  })

  it('shows a generic inline error when loginPin rejects', async () => {
    loginPin.mockRejectedValue(new Error('401'))
    const wrapper = mount(WargaLoginView)
    await fill(wrapper, '1234567890123456', '000000')
    await wrapper.get('[data-test="pin-form"]').trigger('submit.prevent')
    await flushPromises()

    expect(wrapper.text()).toContain('NIK atau PIN salah.')
    expect(push).not.toHaveBeenCalled()
  })

  it('starts SSO and redirects the browser to the authorize_url', async () => {
    startSso.mockResolvedValue('https://bontang-id.example/oauth/authorize?x=1')
    const assign = vi.fn()
    Object.defineProperty(window, 'location', {
      configurable: true,
      value: { assign },
    })
    const wrapper = mount(WargaLoginView)
    await wrapper.get('[data-test="sso-button"]').trigger('click')
    await flushPromises()

    expect(startSso).toHaveBeenCalledOnce()
    expect(assign).toHaveBeenCalledWith('https://bontang-id.example/oauth/authorize?x=1')
  })
})
```

- [ ] **Step 2** Run the test and watch it fail (component does not exist yet).

```
cd web && npx vitest run src/views/warga/__tests__/WargaLoginView.spec.ts
```

Expected: failure with `Failed to resolve import "../WargaLoginView.vue"` (or "Cannot find module"), 0 passing.

- [ ] **Step 3** Implement `web/src/views/warga/WargaLoginView.vue`. NIK + PIN form wired to `auth.loginPin`, generic inline error, and a "Masuk dengan SSO (Bontang ID)" button wired to `auth.startSso` + `window.location.assign`.

```vue
<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import FormField from '@/components/ui/FormField.vue'
import AppButton from '@/components/ui/AppButton.vue'

const router = useRouter()
const auth = useAuthStore()

const nik = ref('')
const pin = ref('')
const error = ref('')
const submitting = ref(false)
const ssoLoading = ref(false)

async function submitPin() {
  error.value = ''
  submitting.value = true
  try {
    await auth.loginPin(nik.value, pin.value)
    await router.push('/warga/cek-status')
  } catch {
    error.value = 'NIK atau PIN salah.'
  } finally {
    submitting.value = false
  }
}

async function loginSso() {
  error.value = ''
  ssoLoading.value = true
  try {
    const authorizeUrl = await auth.startSso()
    window.location.assign(authorizeUrl)
  } catch {
    error.value = 'Gagal memulai masuk dengan Bontang ID. Coba lagi.'
    ssoLoading.value = false
  }
}
</script>

<template>
  <div class="mx-auto flex w-full max-w-md flex-col gap-6">
    <header class="text-center">
      <h1 class="text-2xl font-semibold text-slate-900">Masuk Warga</h1>
      <p class="mt-1 text-sm text-slate-500">
        Cek status bantuan sosial Anda dengan NIK dan PIN, atau gunakan Bontang ID.
      </p>
    </header>

    <div class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
      <form data-test="pin-form" class="flex flex-col gap-4" @submit.prevent="submitPin">
        <FormField label="NIK" for-id="nik">
          <input
            id="nik"
            v-model="nik"
            data-test="nik"
            type="text"
            inputmode="numeric"
            maxlength="16"
            autocomplete="username"
            placeholder="16 digit NIK"
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
          />
        </FormField>

        <FormField label="PIN" for-id="pin">
          <input
            id="pin"
            v-model="pin"
            data-test="pin"
            type="password"
            inputmode="numeric"
            maxlength="6"
            autocomplete="current-password"
            placeholder="6 digit PIN"
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
          />
        </FormField>

        <p
          v-if="error"
          data-test="error"
          class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700"
          role="alert"
        >
          {{ error }}
        </p>

        <AppButton type="submit" :disabled="submitting" class="w-full">
          {{ submitting ? 'Memproses…' : 'Masuk' }}
        </AppButton>
      </form>

      <div class="my-5 flex items-center gap-3 text-xs uppercase tracking-wide text-slate-400">
        <span class="h-px flex-1 bg-slate-200" />
        atau
        <span class="h-px flex-1 bg-slate-200" />
      </div>

      <button
        type="button"
        data-test="sso-button"
        :disabled="ssoLoading"
        class="flex w-full items-center justify-center gap-2 rounded-md border border-teal-600 px-3 py-2 text-sm font-medium text-teal-700 transition hover:bg-teal-50 disabled:cursor-not-allowed disabled:opacity-60"
        @click="loginSso"
      >
        {{ ssoLoading ? 'Mengalihkan…' : 'Masuk dengan SSO (Bontang ID)' }}
      </button>
    </div>
  </div>
</template>
```

- [ ] **Step 4** Run the `WargaLoginView` test and watch it pass.

```
cd web && npx vitest run src/views/warga/__tests__/WargaLoginView.spec.ts
```

Expected: `3 passed` (3), 0 failed.

- [ ] **Step 5** Write the failing test for `SsoCallbackView`. Create `web/src/views/warga/__tests__/SsoCallbackView.spec.ts`. Mock `vue-router` and the auth store; assert `setTokenFromCallback` is called with the `?token` value, the token is stripped from the URL via `history.replaceState`, and the view routes to `/warga/cek-status`; missing token -> error state.

```ts
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'

const replace = vi.fn()
const route = { query: {} as Record<string, string> }
vi.mock('vue-router', () => ({
  useRouter: () => ({ replace }),
  useRoute: () => route,
}))

const setTokenFromCallback = vi.fn()
vi.mock('@/stores/auth', () => ({
  useAuthStore: () => ({ setTokenFromCallback }),
}))

import SsoCallbackView from '../SsoCallbackView.vue'

describe('SsoCallbackView', () => {
  beforeEach(() => {
    replace.mockReset()
    setTokenFromCallback.mockReset()
    route.query = {}
  })

  it('consumes ?token, strips it from the URL, and routes to cek-status', async () => {
    route.query = { token: 'abc' }
    setTokenFromCallback.mockResolvedValue(undefined)
    const replaceState = vi
      .spyOn(window.history, 'replaceState')
      .mockImplementation(() => {})

    mount(SsoCallbackView)
    await flushPromises()

    expect(setTokenFromCallback).toHaveBeenCalledWith('abc')
    expect(replaceState).toHaveBeenCalledTimes(1)
    const urlArg = String(replaceState.mock.calls[0][2])
    expect(urlArg).not.toContain('token')
    expect(replace).toHaveBeenCalledWith('/warga/cek-status')

    replaceState.mockRestore()
  })

  it('shows an error state and a link to /masuk when token is missing', async () => {
    route.query = {}
    const wrapper = mount(SsoCallbackView)
    await flushPromises()

    expect(setTokenFromCallback).not.toHaveBeenCalled()
    expect(replace).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Token masuk tidak ditemukan.')
    expect(wrapper.get('[data-test="back-to-login"]').attributes('to')).toBe('/masuk')
  })

  it('shows an error state when setTokenFromCallback rejects', async () => {
    route.query = { token: 'bad' }
    setTokenFromCallback.mockRejectedValue(new Error('401'))
    const wrapper = mount(SsoCallbackView)
    await flushPromises()

    expect(wrapper.text()).toContain('Sesi masuk gagal diproses.')
    expect(replace).not.toHaveBeenCalled()
  })
})
```

- [ ] **Step 6** Run the `SsoCallbackView` test and watch it fail (component does not exist yet).

```
cd web && npx vitest run src/views/warga/__tests__/SsoCallbackView.spec.ts
```

Expected: failure with `Failed to resolve import "../SsoCallbackView.vue"`, 0 passing.

- [ ] **Step 7** Implement `web/src/views/warga/SsoCallbackView.vue`. On mount read `?token`, call `setTokenFromCallback`, immediately strip the token from the URL via `history.replaceState`, then `router.replace('/warga/cek-status')`; missing/failed token -> error state with a link back to `/masuk`. Use `RouterLink` (with `to`) so the test can assert the `to` attribute.

```vue
<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const error = ref('')
const processing = ref(true)

function stripTokenFromUrl() {
  const url = new URL(window.location.href)
  url.searchParams.delete('token')
  window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash)
}

onMounted(async () => {
  const token = typeof route.query.token === 'string' ? route.query.token : ''
  if (!token) {
    error.value = 'Token masuk tidak ditemukan.'
    processing.value = false
    return
  }

  try {
    await auth.setTokenFromCallback(token)
    stripTokenFromUrl()
    await router.replace('/warga/cek-status')
  } catch {
    stripTokenFromUrl()
    error.value = 'Sesi masuk gagal diproses.'
  } finally {
    processing.value = false
  }
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-md flex-col items-center gap-4 py-12 text-center">
    <template v-if="processing">
      <div
        class="h-8 w-8 animate-spin rounded-full border-2 border-slate-200 border-t-teal-600"
        aria-hidden="true"
      />
      <p class="text-sm text-slate-500">Memproses masuk dengan Bontang ID…</p>
    </template>

    <template v-else-if="error">
      <h1 class="text-lg font-semibold text-slate-900">Gagal Masuk</h1>
      <p class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">
        {{ error }}
      </p>
      <RouterLink
        data-test="back-to-login"
        to="/masuk"
        class="text-sm font-medium text-teal-700 hover:underline"
      >
        Kembali ke halaman masuk
      </RouterLink>
    </template>
  </div>
</template>
```

- [ ] **Step 8** Run the `SsoCallbackView` test and watch it pass.

```
cd web && npx vitest run src/views/warga/__tests__/SsoCallbackView.spec.ts
```

Expected: `3 passed` (3), 0 failed.

- [ ] **Step 9** Run both new specs together plus type-check to confirm no regressions.

```
cd web && npx vitest run src/views/warga && npx vue-tsc --noEmit
```

Expected: `2 passed` test files / `6 passed` tests; `vue-tsc` exits 0 with no output.

- [ ] **Step 10** Commit.

```
cd web && git add src/views/warga/WargaLoginView.vue src/views/warga/SsoCallbackView.vue src/views/warga/__tests__/WargaLoginView.spec.ts src/views/warga/__tests__/SsoCallbackView.spec.ts && git commit -m "feat(web): warga NIK/PIN login + SSO callback page"
```

Expected: a single commit recording the two views and their specs.

---

### Task 6: Warga cek-status view

**Files:**
- Create: `web/src/views/warga/CekStatusView.vue`
- Test: `web/src/views/warga/__tests__/CekStatusView.spec.ts`

**Interfaces:**
- Consumes: `GET /api/penerima/cek-status` (auth, role `penerima`) → `200 { data: { profil: { nama: string, nik?: string | null }, disbursements: Array<{ program: string, periode: string, nominal: number, status: 'disalurkan'|'pending'|'gagal'|'dibatalkan', tanggal_salur: string | null }>, desil: number | null, difabel: boolean } }` OR `409 { message: string }` when the penerima account is not yet linked. Reuses `@/lib/api` (`api`), `@/stores/auth` (`useAuthStore().logout`, `useAuthStore().user`), `@/lib/format` (`rupiah`, `tanggal`, `statusLabel`), `@/components/ui/DataTable.vue`, `@/components/ui/StatusBadge.vue`, `@/components/ui/AppButton.vue`. Router target `/warga/tautkan` (BindView) via `<router-link>`.
- Produces: a default-exported Vue SFC mounted at route `/warga/cek-status` (role `penerima`, `WargaLayout`). No props; self-fetches on mount. No new exports consumed by other tasks.

**Steps:**

- [ ] **Step 1 — Write the failing test.**
  Create `web/src/views/warga/__tests__/CekStatusView.spec.ts`. It mocks the api client (`vi.mock`), uses a real Pinia (so `useAuthStore` works), stubs `DataTable` to render rows + `#cell-*` slots (matching the project DataTable contract: `#cell-{key}` slot receives `{ row, value }`), stubs `RouterLink`, and asserts: (a) loading spinner shows before resolution then content after; (b) the 200 path renders the penerima's own profil + disbursements with rupiah formatting and a `StatusBadge`; (c) the 409 path renders the "belum tertaut" CTA linking to `/warga/tautkan`; (d) the empty-disbursements state; (e) the logout button calls `auth.logout`.

  ```ts
  import { describe, it, expect, vi, beforeEach } from 'vitest'
  import { mount, flushPromises } from '@vue/test-utils'
  import { createPinia, setActivePinia } from 'pinia'
  import CekStatusView from '../CekStatusView.vue'
  import { useAuthStore } from '@/stores/auth'

  vi.mock('@/lib/api', () => ({
    TOKEN_KEY: 'dinsos_token',
    api: { get: vi.fn(), post: vi.fn() },
  }))

  import { api } from '@/lib/api'

  const mockedGet = vi.mocked(api.get)
  const mockedPost = vi.mocked(api.post)

  const RouterLinkStub = {
    name: 'RouterLink',
    props: ['to'],
    template: `<a :href="typeof to === 'string' ? to : to.path" class="router-link"><slot /></a>`,
  }

  const DataTableStub = {
    name: 'DataTable',
    props: ['columns', 'rows', 'loading', 'emptyText'],
    template: `
      <table data-test="datatable"><tbody>
        <tr v-if="rows.length === 0" class="empty-row"><td>{{ emptyText }}</td></tr>
        <tr v-for="(row, i) in rows" :key="i" class="data-row">
          <td v-for="col in columns" :key="col.key">
            <slot :name="'cell-' + col.key" :row="row" :value="col.format ? col.format(row[col.key], row) : row[col.key]">
              {{ col.format ? col.format(row[col.key], row) : row[col.key] }}
            </slot>
          </td>
        </tr>
      </tbody></table>`,
  }

  function okPayload(overrides: Record<string, unknown> = {}) {
    return {
      data: {
        data: {
          profil: { nama: 'Siti Aminah', nik: '6474xxxxxxxx1234' },
          disbursements: [
            {
              program: 'Program Keluarga Harapan (PKH)',
              periode: '2026-Q2',
              nominal: 750000,
              status: 'disalurkan',
              tanggal_salur: '2026-04-12T00:00:00.000000Z',
            },
            {
              program: 'Bantuan Pangan Non-Tunai (BPNT)',
              periode: '2026-05',
              nominal: 200000,
              status: 'pending',
              tanggal_salur: null,
            },
          ],
          desil: 3,
          difabel: true,
          ...overrides,
        },
      },
    }
  }

  function mountView() {
    return mount(CekStatusView, {
      global: {
        plugins: [createPinia()],
        stubs: {
          DataTable: DataTableStub,
          RouterLink: RouterLinkStub,
        },
      },
    })
  }

  describe('CekStatusView', () => {
    beforeEach(() => {
      setActivePinia(createPinia())
      mockedGet.mockReset()
      mockedPost.mockReset()
    })

    it('shows the loading state before the request resolves', () => {
      let resolveFn: (v: unknown) => void = () => {}
      mockedGet.mockReturnValue(new Promise((resolve) => { resolveFn = resolve }) as never)
      const wrapper = mountView()
      expect(wrapper.find('[data-test="cek-loading"]').exists()).toBe(true)
      resolveFn(okPayload())
    })

    it('renders own profil + disbursements with rupiah and StatusBadge (200 path)', async () => {
      mockedGet.mockResolvedValue(okPayload())
      const wrapper = mountView()
      await flushPromises()

      expect(mockedGet).toHaveBeenCalledWith('/penerima/cek-status')
      expect(wrapper.find('[data-test="cek-loading"]').exists()).toBe(false)
      expect(wrapper.text()).toContain('Data Penerima Bansos Anda')
      // own profil
      expect(wrapper.text()).toContain('Siti Aminah')
      expect(wrapper.text()).toContain('6474xxxxxxxx1234')
      // desil + difabel
      expect(wrapper.text()).toContain('3')
      expect(wrapper.text()).toContain('Penyandang Disabilitas')
      // disbursement rows
      expect(wrapper.findAll('.data-row')).toHaveLength(2)
      // rupiah formatting (NOT the raw integer)
      expect(wrapper.text()).toContain('Rp 750.000')
      expect(wrapper.text()).not.toContain('750000')
      // StatusBadge rendered (real component) with Bahasa label
      expect(wrapper.findAllComponents({ name: 'StatusBadge' }).length).toBe(2)
      expect(wrapper.text()).toContain('Disalurkan')
      expect(wrapper.text()).toContain('Menunggu')
      // belum-tertaut CTA absent on the happy path
      expect(wrapper.find('[data-test="belum-tertaut"]').exists()).toBe(false)
    })

    it('renders the empty disbursements state', async () => {
      mockedGet.mockResolvedValue(okPayload({ disbursements: [] }))
      const wrapper = mountView()
      await flushPromises()
      expect(wrapper.find('.empty-row').exists()).toBe(true)
      expect(wrapper.text()).toContain('Belum ada penyaluran bansos tercatat untuk Anda.')
    })

    it('shows the "belum tertaut" CTA linking to /warga/tautkan on 409', async () => {
      mockedGet.mockRejectedValue({ response: { status: 409, data: { message: 'Akun belum tertaut.' } } })
      const wrapper = mountView()
      await flushPromises()

      const cta = wrapper.find('[data-test="belum-tertaut"]')
      expect(cta.exists()).toBe(true)
      expect(cta.text()).toContain('Akun Anda belum tertaut ke data penerima')
      const link = wrapper.find('[data-test="tautkan-link"]')
      expect(link.exists()).toBe(true)
      expect(link.attributes('href')).toBe('/warga/tautkan')
      // datatable not rendered when not linked
      expect(wrapper.find('[data-test="datatable"]').exists()).toBe(false)
    })

    it('logout button calls auth.logout', async () => {
      mockedGet.mockResolvedValue(okPayload())
      mockedPost.mockResolvedValue({ data: {} })
      const wrapper = mountView()
      await flushPromises()
      const auth = useAuthStore()
      const spy = vi.spyOn(auth, 'logout').mockResolvedValue()
      await wrapper.find('[data-test="logout-btn"]').trigger('click')
      expect(spy).toHaveBeenCalledTimes(1)
    })
  })
  ```

- [ ] **Step 2 — Run the test and watch it fail (no implementation yet).**
  From `web/`:
  ```bash
  npm run test:unit -- src/views/warga/__tests__/CekStatusView.spec.ts
  ```
  Expected: the run fails to resolve the import. Output contains:
  ```
  Error: Failed to load url ../CekStatusView.vue (resolved id: .../web/src/views/warga/CekStatusView.vue)
  ```
  and the suite is reported as failed (`Test Files  1 failed`). This confirms the test is wired to the not-yet-created SFC.

- [ ] **Step 3 — Implement `CekStatusView.vue` (minimum real code to pass).**
  Create `web/src/views/warga/CekStatusView.vue`. On mount it calls `GET /penerima/cek-status`; on success it stores the payload; on a `409` it flips to the "belum tertaut" state; any other error surfaces a generic error message. Disbursements render through `DataTable` with `#cell-nominal` (rupiah), `#cell-status` (StatusBadge), and `tanggal_salur` formatted via `tanggal`. Profil, desil, and difabel render in a card. A logout button calls `auth.logout`. All strings in Bahasa Indonesia, teal gov palette, cards `rounded-lg`.

  ```vue
  <script setup lang="ts">
  import { ref, onMounted } from 'vue'
  import { api } from '@/lib/api'
  import { useAuthStore } from '@/stores/auth'
  import { rupiah, tanggal } from '@/lib/format'
  import DataTable from '@/components/ui/DataTable.vue'
  import StatusBadge from '@/components/ui/StatusBadge.vue'
  import AppButton from '@/components/ui/AppButton.vue'

  interface Disbursement {
    program: string
    periode: string
    nominal: number
    status: string
    tanggal_salur: string | null
  }

  interface CekStatusData {
    profil: { nama: string; nik?: string | null }
    disbursements: Disbursement[]
    desil: number | null
    difabel: boolean
  }

  const auth = useAuthStore()

  const loading = ref(true)
  const data = ref<CekStatusData | null>(null)
  const belumTertaut = ref(false)
  const errorMessage = ref<string | null>(null)
  const loggingOut = ref(false)

  const columns = [
    { key: 'program', label: 'Program' },
    { key: 'periode', label: 'Periode' },
    { key: 'nominal', label: 'Nominal', align: 'right' as const, format: (v: number) => rupiah(v) },
    { key: 'status', label: 'Status' },
    {
      key: 'tanggal_salur',
      label: 'Tanggal Salur',
      format: (v: string | null) => tanggal(v),
    },
  ]

  async function fetchStatus() {
    loading.value = true
    belumTertaut.value = false
    errorMessage.value = null
    try {
      const res = await api.get<{ data: CekStatusData }>('/penerima/cek-status')
      data.value = res.data.data
    } catch (err: unknown) {
      const status = (err as { response?: { status?: number } })?.response?.status
      if (status === 409) {
        belumTertaut.value = true
      } else {
        errorMessage.value = 'Gagal memuat data. Silakan coba lagi.'
      }
    } finally {
      loading.value = false
    }
  }

  async function onLogout() {
    loggingOut.value = true
    try {
      await auth.logout()
    } finally {
      loggingOut.value = false
    }
  }

  onMounted(fetchStatus)
  </script>

  <template>
    <div class="space-y-6">
      <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-col gap-1">
          <h1 class="text-2xl font-semibold text-slate-800">Data Penerima Bansos Anda</h1>
          <p class="text-sm text-slate-500">
            Status dan riwayat penyaluran bantuan sosial atas nama Anda.
          </p>
        </div>
        <AppButton
          variant="secondary"
          data-test="logout-btn"
          :loading="loggingOut"
          @click="onLogout"
        >
          Keluar
        </AppButton>
      </header>

      <!-- Loading -->
      <section
        v-if="loading"
        data-test="cek-loading"
        class="flex items-center justify-center gap-3 rounded-lg border border-slate-200 bg-white px-4 py-16 text-slate-500 shadow-sm"
      >
        <span
          class="h-5 w-5 animate-spin rounded-full border-2 border-slate-300 border-t-teal-600"
          aria-hidden="true"
        ></span>
        <span>Memuat data…</span>
      </section>

      <!-- Belum tertaut (409) -->
      <section
        v-else-if="belumTertaut"
        data-test="belum-tertaut"
        class="rounded-lg border border-amber-200 bg-amber-50 p-8 text-center shadow-sm"
      >
        <h2 class="text-lg font-semibold text-amber-900">
          Akun Anda belum tertaut ke data penerima
        </h2>
        <p class="mx-auto mt-2 max-w-md text-sm text-amber-800">
          Untuk melihat status bantuan sosial Anda, tautkan akun Anda dengan data penerima
          menggunakan NIK dan tanggal lahir.
        </p>
        <router-link
          to="/warga/tautkan"
          data-test="tautkan-link"
          class="mt-6 inline-flex items-center justify-center rounded-lg bg-teal-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2"
        >
          Tautkan Akun Saya
        </router-link>
      </section>

      <!-- Generic error -->
      <section
        v-else-if="errorMessage"
        data-test="cek-error"
        class="rounded-lg border border-red-200 bg-red-50 p-6 text-center shadow-sm"
      >
        <p class="text-sm font-medium text-red-800">{{ errorMessage }}</p>
        <AppButton class="mt-4" variant="secondary" @click="fetchStatus">Coba Lagi</AppButton>
      </section>

      <!-- Content (200) -->
      <template v-else-if="data">
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:col-span-3">
            <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Profil</h2>
            <p class="mt-1 text-lg font-semibold text-slate-800">{{ data.profil.nama }}</p>
            <p v-if="data.profil.nik" class="mt-0.5 text-sm tabular-nums text-slate-500">
              NIK: {{ data.profil.nik }}
            </p>
          </div>

          <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500">
              Desil Kesejahteraan
            </h2>
            <p class="mt-1 text-2xl font-semibold text-teal-700">
              {{ data.desil ?? '—' }}
            </p>
          </div>

          <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:col-span-2">
            <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500">
              Status Disabilitas
            </h2>
            <p class="mt-1 text-lg font-medium text-slate-800">
              {{ data.difabel ? 'Penyandang Disabilitas' : 'Bukan Penyandang Disabilitas' }}
            </p>
          </div>
        </section>

        <section class="space-y-3">
          <h2 class="text-lg font-semibold text-slate-800">Riwayat Penyaluran</h2>
          <DataTable
            :columns="columns"
            :rows="data.disbursements"
            empty-text="Belum ada penyaluran bansos tercatat untuk Anda."
          >
            <template #cell-nominal="{ value }">
              <span class="font-medium tabular-nums text-slate-800">{{ value }}</span>
            </template>
            <template #cell-status="{ row }">
              <StatusBadge :status="row.status" kind="disbursement" />
            </template>
          </DataTable>
        </section>
      </template>
    </div>
  </template>
  ```

- [ ] **Step 4 — Run the test and watch it pass.**
  From `web/`:
  ```bash
  npm run test:unit -- src/views/warga/__tests__/CekStatusView.spec.ts
  ```
  Expected output includes:
  ```
  ✓ src/views/warga/__tests__/CekStatusView.spec.ts (5 tests)
  Test Files  1 passed (1)
       Tests  5 passed (5)
  ```

- [ ] **Step 5 — Typecheck and lint the new files.**
  From `web/`:
  ```bash
  npm run type-check && npm run lint
  ```
  Expected: both complete with no errors (exit code 0; `vue-tsc` prints no diagnostics, ESLint reports no problems for the two new files).

- [ ] **Step 6 — Commit.**
  From repo root:
  ```bash
  git add web/src/views/warga/CekStatusView.vue web/src/views/warga/__tests__/CekStatusView.spec.ts
  git commit -m "feat(warga): add cek-status view with disbursements and belum-tertaut CTA"
  ```
  Expected: one commit recording the two files.

---

### Task 7: Warga binding + set-PIN views

**Files:**
- Create: `web/src/views/warga/BindView.vue`
- Create: `web/src/views/warga/SetPinView.vue`
- Test: `web/src/views/warga/BindView.spec.ts`
- Test: `web/src/views/warga/SetPinView.spec.ts`

**Interfaces:**
- Consumes: `api` from `@/lib/api` (mocked in tests); `useToast` from `@/composables/useToast`; `useRouter` from `vue-router`; UI components `FormField`, `AppButton` from `@/components/ui/`. API endpoints: `POST /api/auth/recipient/bind` body `{nik, nama, tgl_lahir}` (auth penerima) — success links the account; `422 {message:'Data tidak cocok.'}` on mismatch. `POST /api/auth/pin/set` body `{pin}` (auth penerima) — success sets the 6-digit PIN.
- Produces: `BindView.vue` (default export SFC) routed at `/warga/tautkan` (WargaLayout, role penerima); `SetPinView.vue` (default export SFC) routed at `/warga/pin` (WargaLayout, role penerima). Both are wired into the router in Task 4; this task only builds the views.

Note: the `api` base URL already includes `/api` (see `src/lib/api.ts`), so calls use the relative paths `/auth/recipient/bind` and `/auth/pin/set` exactly as the existing `LoginView` uses `/auth/login`.

- [ ] **Step 1 — Write the failing BindView test.** Create `web/src/views/warga/BindView.spec.ts`. Mock `vue-router` and `@/lib/api` (vi.hoisted-style inline mock, matching `LoginView.spec.ts`). Cover: (a) submitting fills `{nik,nama,tgl_lahir}` and routes to `/warga/cek-status` on success; (b) a `422` response renders the GENERIC backend message `Data tidak cocok.` inline and does NOT route; (c) it never surfaces field-level errors even if the server leaks a `errors` object.

```ts
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

const pushMock = vi.fn()
vi.mock('vue-router', () => ({
  useRouter: () => ({ push: pushMock }),
}))

const toastSuccess = vi.fn()
const toastError = vi.fn()
vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ success: toastSuccess, error: toastError }),
}))

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: { post: vi.fn(), get: vi.fn() },
}))

import { api } from '@/lib/api'
import BindView from './BindView.vue'

const mockedApi = vi.mocked(api)

function fill(wrapper: ReturnType<typeof mount>) {
  wrapper.get('input#bind-nik').setValue('6474010101900001')
  wrapper.get('input#bind-nama').setValue('Budi Santoso')
  wrapper.get('input#bind-tgl').setValue('1990-01-01')
  return wrapper.get('form').trigger('submit.prevent')
}

describe('BindView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
    vi.clearAllMocks()
  })

  it('binds and routes to /warga/cek-status on success', async () => {
    mockedApi.post.mockResolvedValueOnce({ data: { message: 'Akun berhasil ditautkan.' } })
    const wrapper = mount(BindView)
    await fill(wrapper)
    await flushPromises()

    expect(mockedApi.post).toHaveBeenCalledWith('/auth/recipient/bind', {
      nik: '6474010101900001',
      nama: 'Budi Santoso',
      tgl_lahir: '1990-01-01',
    })
    expect(toastSuccess).toHaveBeenCalledWith('Akun berhasil ditautkan ke data penerima.')
    expect(pushMock).toHaveBeenCalledWith('/warga/cek-status')
  })

  it('shows the generic 422 message inline and does not route', async () => {
    mockedApi.post.mockRejectedValueOnce({
      response: { status: 422, data: { message: 'Data tidak cocok.' } },
    })
    const wrapper = mount(BindView)
    await fill(wrapper)
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toContain('Data tidak cocok.')
    expect(pushMock).not.toHaveBeenCalled()
  })

  it('never leaks server field-level errors', async () => {
    mockedApi.post.mockRejectedValueOnce({
      response: {
        status: 422,
        data: { message: 'Data tidak cocok.', errors: { nik: ['NIK tidak terdaftar di basis data.'] } },
      },
    })
    const wrapper = mount(BindView)
    await fill(wrapper)
    await flushPromises()

    expect(wrapper.text()).toContain('Data tidak cocok.')
    expect(wrapper.text()).not.toContain('NIK tidak terdaftar di basis data.')
  })
})
```

- [ ] **Step 2 — Run the BindView test; see it fail (no SFC yet).**

```
cd web && npx vitest run src/views/warga/BindView.spec.ts
```

Expected: FAIL — `Failed to resolve import "./BindView.vue"` (the file does not exist).

- [ ] **Step 3 — Implement `web/src/views/warga/BindView.vue`.** Form with NIK + nama + tgl_lahir, posts to `/auth/recipient/bind`, shows ONLY the generic backend `message` inline (never `errors`), success toast + route. Bahasa throughout.

```vue
<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/lib/api'
import { useToast } from '@/composables/useToast'
import FormField from '@/components/ui/FormField.vue'
import AppButton from '@/components/ui/AppButton.vue'

const router = useRouter()
const toast = useToast()

const nik = ref('')
const nama = ref('')
const tglLahir = ref('')
const loading = ref(false)
const errorMessage = ref('')

async function onSubmit() {
  errorMessage.value = ''
  loading.value = true
  try {
    await api.post('/auth/recipient/bind', {
      nik: nik.value,
      nama: nama.value,
      tgl_lahir: tglLahir.value,
    })
    toast.success('Akun berhasil ditautkan ke data penerima.')
    await router.push('/warga/cek-status')
  } catch (err: unknown) {
    // Only surface the server's generic message — never field-level (errors) details.
    const e = err as { response?: { data?: { message?: string } } }
    errorMessage.value = e?.response?.data?.message ?? 'Terjadi kesalahan. Silakan coba lagi.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <section class="mx-auto w-full max-w-lg">
    <header class="mb-6">
      <h1 class="text-xl font-semibold text-slate-900">Tautkan Akun</h1>
      <p class="mt-1 text-sm text-slate-600">
        Tautkan akun Anda ke data penerima dengan memverifikasi identitas.
      </p>
    </header>

    <form
      class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 shadow-sm"
      @submit.prevent="onSubmit"
    >
      <p
        v-if="errorMessage"
        role="alert"
        class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
      >
        {{ errorMessage }}
      </p>

      <FormField id="bind-nik" v-model="nik" label="NIK" required>
        <input
          id="bind-nik"
          v-model="nik"
          type="text"
          inputmode="numeric"
          required
          autocomplete="off"
          placeholder="16 digit NIK Anda"
          class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
        />
      </FormField>

      <FormField id="bind-nama" v-model="nama" label="Nama Lengkap" required>
        <input
          id="bind-nama"
          v-model="nama"
          type="text"
          required
          autocomplete="name"
          placeholder="Sesuai data kependudukan"
          class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
        />
      </FormField>

      <FormField id="bind-tgl" v-model="tglLahir" label="Tanggal Lahir" required>
        <input
          id="bind-tgl"
          v-model="tglLahir"
          type="date"
          required
          class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
        />
      </FormField>

      <AppButton type="submit" variant="primary" :loading="loading" class="w-full">
        {{ loading ? 'Memverifikasi…' : 'Tautkan Akun' }}
      </AppButton>

      <p class="text-xs text-slate-500">
        Pastikan data yang Anda masukkan sama persis dengan data kependudukan Anda.
      </p>
    </form>
  </section>
</template>
```

- [ ] **Step 4 — Run the BindView test; see it pass.**

```
cd web && npx vitest run src/views/warga/BindView.spec.ts
```

Expected: PASS — `Test Files  1 passed (1)` / `Tests  3 passed (3)`.

- [ ] **Step 5 — Write the failing SetPinView test.** Create `web/src/views/warga/SetPinView.spec.ts`. Cover: (a) posting `{pin}` on success shows a success toast and clears inputs; (b) client-side validation rejects a PIN that is not exactly 6 digits (no API call, inline error); (c) mismatched confirmation shows an inline error and does NOT call the API.

```ts
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

vi.mock('vue-router', () => ({
  useRouter: () => ({ push: vi.fn() }),
}))

const toastSuccess = vi.fn()
const toastError = vi.fn()
vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ success: toastSuccess, error: toastError }),
}))

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: { post: vi.fn(), get: vi.fn() },
}))

import { api } from '@/lib/api'
import SetPinView from './SetPinView.vue'

const mockedApi = vi.mocked(api)

describe('SetPinView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
    vi.clearAllMocks()
  })

  it('posts the pin and shows success', async () => {
    mockedApi.post.mockResolvedValueOnce({ data: { message: 'PIN diperbarui.' } })
    const wrapper = mount(SetPinView)
    wrapper.get('input#pin').setValue('123456')
    wrapper.get('input#pin-confirm').setValue('123456')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()

    expect(mockedApi.post).toHaveBeenCalledWith('/auth/pin/set', { pin: '123456' })
    expect(toastSuccess).toHaveBeenCalledWith('PIN berhasil disimpan.')
  })

  it('rejects a PIN that is not exactly 6 digits (no API call)', async () => {
    const wrapper = mount(SetPinView)
    wrapper.get('input#pin').setValue('123')
    wrapper.get('input#pin-confirm').setValue('123')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()

    expect(mockedApi.post).not.toHaveBeenCalled()
    expect(wrapper.get('[role="alert"]').text()).toContain('PIN harus terdiri dari 6 angka.')
  })

  it('rejects when the confirmation does not match (no API call)', async () => {
    const wrapper = mount(SetPinView)
    wrapper.get('input#pin').setValue('123456')
    wrapper.get('input#pin-confirm').setValue('654321')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()

    expect(mockedApi.post).not.toHaveBeenCalled()
    expect(wrapper.get('[role="alert"]').text()).toContain('Konfirmasi PIN tidak sama.')
  })
})
```

- [ ] **Step 6 — Run the SetPinView test; see it fail (no SFC yet).**

```
cd web && npx vitest run src/views/warga/SetPinView.spec.ts
```

Expected: FAIL — `Failed to resolve import "./SetPinView.vue"`.

- [ ] **Step 7 — Implement `web/src/views/warga/SetPinView.vue`.** Two password inputs (PIN + confirm), 6-digit client-side validation, mismatch check, posts `{pin}` only when valid, success toast + clears fields. Bahasa throughout.

```vue
<script setup lang="ts">
import { ref } from 'vue'
import { api } from '@/lib/api'
import { useToast } from '@/composables/useToast'
import FormField from '@/components/ui/FormField.vue'
import AppButton from '@/components/ui/AppButton.vue'

const toast = useToast()

const pin = ref('')
const pinConfirm = ref('')
const loading = ref(false)
const errorMessage = ref('')

const PIN_PATTERN = /^\d{6}$/

async function onSubmit() {
  errorMessage.value = ''

  if (!PIN_PATTERN.test(pin.value)) {
    errorMessage.value = 'PIN harus terdiri dari 6 angka.'
    return
  }
  if (pin.value !== pinConfirm.value) {
    errorMessage.value = 'Konfirmasi PIN tidak sama.'
    return
  }

  loading.value = true
  try {
    await api.post('/auth/pin/set', { pin: pin.value })
    toast.success('PIN berhasil disimpan.')
    pin.value = ''
    pinConfirm.value = ''
  } catch (err: unknown) {
    const e = err as { response?: { data?: { message?: string } } }
    errorMessage.value = e?.response?.data?.message ?? 'Terjadi kesalahan. Silakan coba lagi.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <section class="mx-auto w-full max-w-lg">
    <header class="mb-6">
      <h1 class="text-xl font-semibold text-slate-900">Atur PIN</h1>
      <p class="mt-1 text-sm text-slate-600">
        Buat PIN 6 angka untuk masuk ke akun Anda menggunakan NIK dan PIN.
      </p>
    </header>

    <form
      class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 shadow-sm"
      @submit.prevent="onSubmit"
    >
      <p
        v-if="errorMessage"
        role="alert"
        class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
      >
        {{ errorMessage }}
      </p>

      <FormField id="pin" v-model="pin" label="PIN Baru" required>
        <input
          id="pin"
          v-model="pin"
          type="password"
          inputmode="numeric"
          maxlength="6"
          required
          autocomplete="new-password"
          placeholder="6 angka"
          class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm tracking-[0.5em] text-slate-900 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
        />
      </FormField>

      <FormField id="pin-confirm" v-model="pinConfirm" label="Konfirmasi PIN" required>
        <input
          id="pin-confirm"
          v-model="pinConfirm"
          type="password"
          inputmode="numeric"
          maxlength="6"
          required
          autocomplete="new-password"
          placeholder="Ulangi PIN"
          class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm tracking-[0.5em] text-slate-900 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
        />
      </FormField>

      <AppButton type="submit" variant="primary" :loading="loading" class="w-full">
        {{ loading ? 'Menyimpan…' : 'Simpan PIN' }}
      </AppButton>

      <p class="text-xs text-slate-500">
        Jangan bagikan PIN Anda kepada siapa pun, termasuk petugas.
      </p>
    </form>
  </section>
</template>
```

- [ ] **Step 8 — Run the SetPinView test; see it pass.**

```
cd web && npx vitest run src/views/warga/SetPinView.spec.ts
```

Expected: PASS — `Test Files  1 passed (1)` / `Tests  3 passed (3)`.

- [ ] **Step 9 — Run both warga view specs together plus typecheck/lint to confirm no regressions.**

```
cd web && npx vitest run src/views/warga && npx vue-tsc --noEmit && npx eslint src/views/warga
```

Expected: `Test Files  2 passed (2)` / `Tests  6 passed (6)`; `vue-tsc` exits 0 with no output; `eslint` exits 0 with no output.

- [ ] **Step 10 — Commit.**

```
cd web && git add src/views/warga/BindView.vue src/views/warga/BindView.spec.ts src/views/warga/SetPinView.vue src/views/warga/SetPinView.spec.ts && git commit -m "feat(warga): add account binding and set-PIN views"
```

Expected: a single commit containing the two SFCs and their specs.

---

### Task 8: Public/warga nav wiring + entry points + cross-checks

This task finalizes the citizen-facing UX glue produced across Tasks 2-7: it makes `PublicLayout`'s entry button smart (guests -> `/masuk`, already-penerima -> `/warga/cek-status`), completes `WargaLayout`'s topbar (app title + penerima nama + nav links + logout), repoints the app ROOT `/` so guests see the public dashboard (never the staff `/login`), and proves with a route-registration test that every Plan 5 route registers, resolves to the correct layout/view, and carries the right auth meta. Closes with the full Vitest suite + a production build, both green, confirming staff routes/login still work.

**Files:**
- Modify: `web/src/layouts/PublicLayout.vue` (smart entry button: guest -> `/masuk`, penerima -> `/warga/cek-status`)
- Modify: `web/src/layouts/WargaLayout.vue` (topbar: title + nama + nav links + logout)
- Modify: `web/src/router/index.ts` (root `/` -> public dashboard; guests not sent to staff `/login`; ensure all Plan 5 routes + meta present)
- Test: `web/src/layouts/__tests__/PublicLayout.spec.ts` (guest sees "Masuk"/public nav; penerima entry resolves to cek-status)
- Test: `web/src/layouts/__tests__/WargaLayout.spec.ts` (penerima nama + warga nav links + logout)
- Test: `web/src/router/__tests__/plan5-routes.spec.ts` (route-registration + layout/meta cross-checks for all Plan 5 routes; staff routes intact)

**Interfaces:**
- Consumes: `useAuthStore` getters `isPenerima` / `isStaff` / `isAuthenticated` and `user.nama` (added in Task 3); `logout()` (existing); the route table `routes` + `attachGuards` from `@/router/index`; `RouterLink`/`RouterView` from vue-router.
- Produces: a coherent guest -> "Cek Status" -> warga login -> cek-status path; root `/` rendering `PublicDashboardView` under `PublicLayout` with no auth; verified route registry. No new exported symbols.

---

- [ ] **Step 1 — Write the failing PublicLayout entry-point test.**
  Create `web/src/layouts/__tests__/PublicLayout.spec.ts`. Mount the layout with a real Pinia + a stubbed router (memory history over the real `routes`), assert: (a) guest sees the public nav links (`Beranda`, `Data Penerima`) and an entry control labelled `Masuk / Cek Status` whose `href` resolves to `/masuk`; (b) when the auth store is a penerima, that same control resolves to `/warga/cek-status`.

  ```ts
  import { describe, it, expect, beforeEach } from 'vitest'
  import { setActivePinia, createPinia } from 'pinia'
  import { mount } from '@vue/test-utils'
  import { createRouter, createMemoryHistory, RouterLink } from 'vue-router'
  import { routes } from '@/router/index'
  import PublicLayout from '@/layouts/PublicLayout.vue'
  import { useAuthStore } from '@/stores/auth'

  function makeRouter() {
    return createRouter({ history: createMemoryHistory(), routes })
  }

  async function mountLayout() {
    const router = makeRouter()
    await router.push('/')
    await router.isReady()
    const wrapper = mount(PublicLayout, {
      global: { plugins: [router] },
    })
    return { wrapper, router }
  }

  describe('PublicLayout', () => {
    beforeEach(() => {
      setActivePinia(createPinia())
      localStorage.clear()
    })

    it('shows public nav and routes the entry button to /masuk for a guest', async () => {
      const { wrapper } = await mountLayout()
      const text = wrapper.text()
      expect(text).toContain('Beranda')
      expect(text).toContain('Data Penerima')
      const entry = wrapper
        .findAllComponents(RouterLink)
        .find((l) => l.text().includes('Masuk') || l.text().includes('Cek Status'))
      expect(entry, 'entry link rendered').toBeTruthy()
      expect(entry!.props('to')).toBe('/masuk')
    })

    it('routes the entry button to /warga/cek-status for a penerima', async () => {
      const auth = useAuthStore()
      auth.token = 'tok-penerima'
      auth.user = { id: 5, nama: 'Warga Uji', email: '', role: 'penerima' }
      const { wrapper } = await mountLayout()
      const entry = wrapper
        .findAllComponents(RouterLink)
        .find((l) => l.text().includes('Cek Status') || l.text().includes('Masuk'))
      expect(entry!.props('to')).toBe('/warga/cek-status')
    })
  })
  ```

- [ ] **Step 2 — Run the test, see it fail.**
  ```
  npm run test:unit -- src/layouts/__tests__/PublicLayout.spec.ts --run
  ```
  Expected: FAIL — either the entry `RouterLink` does not exist / has the wrong `to`, or the penerima branch is missing. (If `PublicLayout.vue` from Task 2 lacks the smart `to`, the second assertion fails with `expected '/masuk' to be '/warga/cek-status'`.)

- [ ] **Step 3 — Implement the smart entry button in PublicLayout.vue.**
  Edit `web/src/layouts/PublicLayout.vue` so the header entry control computes its destination from the auth store. Keep the existing public header (title + `Beranda` / `Data Penerima` nav) and footer; only the entry control gains the computed `to` + label.

  ```vue
  <script setup lang="ts">
  import { computed } from 'vue'
  import { RouterView, RouterLink } from 'vue-router'
  import { useAuthStore } from '@/stores/auth'

  const auth = useAuthStore()

  const publicNav = [
    { to: '/', label: 'Beranda' },
    { to: '/data-penerima', label: 'Data Penerima' },
  ]

  const entryTo = computed(() => (auth.isPenerima ? '/warga/cek-status' : '/masuk'))
  const entryLabel = computed(() => (auth.isPenerima ? 'Cek Status' : 'Masuk / Cek Status'))
  </script>

  <template>
    <div class="flex min-h-screen flex-col bg-slate-50">
      <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between px-4 sm:px-6">
          <RouterLink to="/" class="flex items-center gap-2 focus:outline-none focus:ring-2 focus:ring-teal-600">
            <div class="flex h-8 w-8 items-center justify-center rounded-md bg-teal-700 text-sm font-bold text-white">
              DS
            </div>
            <span class="text-base font-semibold text-slate-900">Transparansi Bansos DinSos Bontang</span>
          </RouterLink>

          <nav class="flex items-center gap-1 sm:gap-2" aria-label="Navigasi publik">
            <RouterLink
              v-for="item in publicNav"
              :key="item.to"
              :to="item.to"
              class="rounded-lg px-3 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-teal-600"
              active-class="bg-teal-50 text-teal-700"
            >
              {{ item.label }}
            </RouterLink>
            <RouterLink
              :to="entryTo"
              class="ml-1 rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white transition hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 focus:ring-offset-2"
            >
              {{ entryLabel }}
            </RouterLink>
          </nav>
        </div>
      </header>

      <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6">
        <RouterView />
      </main>

      <footer class="border-t border-slate-200 bg-white">
        <div class="mx-auto w-full max-w-6xl px-4 py-6 text-sm text-slate-500 sm:px-6">
          <p>Dinas Sosial Kota Bontang — Portal Transparansi Bantuan Sosial.</p>
          <p class="mt-1">Data penerima ditampilkan dalam bentuk anonim untuk melindungi privasi warga.</p>
        </div>
      </footer>
    </div>
  </template>
  ```

- [ ] **Step 4 — Run the PublicLayout test, see it pass.**
  ```
  npm run test:unit -- src/layouts/__tests__/PublicLayout.spec.ts --run
  ```
  Expected: PASS (2 passing) — guest entry resolves to `/masuk`, penerima entry resolves to `/warga/cek-status`, both public nav labels present.

- [ ] **Step 5 — Write the failing WargaLayout test.**
  Create `web/src/layouts/__tests__/WargaLayout.spec.ts`. Mount with a real router + a penerima auth store; assert the topbar shows the app title, the penerima's `nama`, the three warga nav links (`Cek Status` -> `/warga/cek-status`, `Tautkan Akun` -> `/warga/tautkan`, `Atur PIN` -> `/warga/pin`), and a logout control. Assert clicking logout calls `auth.logout` and pushes to `/masuk`.

  ```ts
  import { describe, it, expect, beforeEach, vi } from 'vitest'
  import { setActivePinia, createPinia } from 'pinia'
  import { mount } from '@vue/test-utils'
  import { createRouter, createMemoryHistory, RouterLink } from 'vue-router'
  import { routes } from '@/router/index'
  import WargaLayout from '@/layouts/WargaLayout.vue'
  import { useAuthStore } from '@/stores/auth'

  function linkTargets(wrapper: ReturnType<typeof mount>) {
    return wrapper.findAllComponents(RouterLink).map((l) => l.props('to'))
  }

  describe('WargaLayout', () => {
    beforeEach(() => {
      setActivePinia(createPinia())
      localStorage.clear()
    })

    async function mountLayout() {
      const router = createRouter({ history: createMemoryHistory(), routes })
      await router.push('/warga/cek-status')
      await router.isReady()
      const auth = useAuthStore()
      auth.token = 'tok-penerima'
      auth.user = { id: 7, nama: 'Siti Aminah', email: '', role: 'penerima' }
      const wrapper = mount(WargaLayout, { global: { plugins: [router] } })
      return { wrapper, router, auth }
    }

    it('renders title, penerima nama, and the three warga nav links', async () => {
      const { wrapper } = await mountLayout()
      const text = wrapper.text()
      expect(text).toContain('DinSos Bontang')
      expect(text).toContain('Siti Aminah')
      expect(text).toContain('Cek Status')
      expect(text).toContain('Tautkan Akun')
      expect(text).toContain('Atur PIN')
      const targets = linkTargets(wrapper)
      expect(targets).toContain('/warga/cek-status')
      expect(targets).toContain('/warga/tautkan')
      expect(targets).toContain('/warga/pin')
    })

    it('logout calls auth.logout and navigates to /masuk', async () => {
      const { wrapper, router, auth } = await mountLayout()
      const logoutSpy = vi.spyOn(auth, 'logout').mockResolvedValue(undefined)
      const pushSpy = vi.spyOn(router, 'push')
      const btn = wrapper.get('[data-test="warga-logout"]')
      await btn.trigger('click')
      await Promise.resolve()
      expect(logoutSpy).toHaveBeenCalledOnce()
      expect(pushSpy).toHaveBeenCalledWith('/masuk')
    })
  })
  ```

- [ ] **Step 6 — Run the WargaLayout test, see it fail.**
  ```
  npm run test:unit -- src/layouts/__tests__/WargaLayout.spec.ts --run
  ```
  Expected: FAIL — `WargaLayout.vue` (from Task 3) lacks the complete topbar (nama, three named links, or the `data-test="warga-logout"` control), e.g. `Cannot find element: [data-test="warga-logout"]` or a missing nav target.

- [ ] **Step 7 — Implement the WargaLayout topbar.**
  Edit `web/src/layouts/WargaLayout.vue` to a teal penerima topbar with the app title, the warga nav links, the signed-in `nama`, and a logout button that clears auth and returns to `/masuk`.

  ```vue
  <script setup lang="ts">
  import { RouterView, RouterLink, useRouter } from 'vue-router'
  import { useAuthStore } from '@/stores/auth'

  const auth = useAuthStore()
  const router = useRouter()

  const wargaNav = [
    { to: '/warga/cek-status', label: 'Cek Status' },
    { to: '/warga/tautkan', label: 'Tautkan Akun' },
    { to: '/warga/pin', label: 'Atur PIN' },
  ]

  async function handleLogout() {
    await auth.logout()
    router.push('/masuk')
  }
  </script>

  <template>
    <div class="flex min-h-screen flex-col bg-slate-50">
      <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex h-16 w-full max-w-4xl items-center justify-between px-4 sm:px-6">
          <RouterLink to="/warga/cek-status" class="flex items-center gap-2 focus:outline-none focus:ring-2 focus:ring-teal-600">
            <div class="flex h-8 w-8 items-center justify-center rounded-md bg-teal-700 text-sm font-bold text-white">
              DS
            </div>
            <span class="text-base font-semibold text-slate-900">DinSos Bontang</span>
          </RouterLink>

          <div class="flex items-center gap-3">
            <p class="hidden text-sm font-medium text-slate-700 sm:block">{{ auth.user?.nama }}</p>
            <button
              type="button"
              data-test="warga-logout"
              class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-medium text-slate-700 transition hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
              @click="handleLogout"
            >
              Keluar
            </button>
          </div>
        </div>

        <nav class="mx-auto flex w-full max-w-4xl gap-1 px-4 pb-2 sm:px-6" aria-label="Navigasi warga">
          <RouterLink
            v-for="item in wargaNav"
            :key="item.to"
            :to="item.to"
            class="rounded-lg px-3 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-teal-600"
            active-class="bg-teal-50 text-teal-700"
          >
            {{ item.label }}
          </RouterLink>
        </nav>
      </header>

      <main class="mx-auto w-full max-w-4xl flex-1 px-4 py-8 sm:px-6">
        <RouterView />
      </main>
    </div>
  </template>
  ```

- [ ] **Step 8 — Run the WargaLayout test, see it pass.**
  ```
  npm run test:unit -- src/layouts/__tests__/WargaLayout.spec.ts --run
  ```
  Expected: PASS (2 passing) — title, nama "Siti Aminah", all three nav targets present, and logout calls `auth.logout` then `router.push('/masuk')`.

- [ ] **Step 9 — Write the failing route-registration cross-check test.**
  Create `web/src/router/__tests__/plan5-routes.spec.ts`. Mock the api client (matching the guards spec hoisted mock). Build a memory router over the real `routes` with `attachGuards`. Assert: every Plan 5 path resolves to a route whose matched ancestry includes the correct layout (`PublicLayout` for public, `WargaLayout` for warga); public routes carry NO `requiresAuth`; warga routes carry `roles: ['penerima']`; the root `/` resolves to the public dashboard for a guest (NOT `/login`); a guest visiting a warga route is redirected to `/masuk` (NOT the staff `/login`); and the staff `/dashboard` still requires auth (guest -> `/login`). This single test is the registry contract.

  ```ts
  import { describe, it, expect, beforeEach, vi } from 'vitest'
  import { setActivePinia, createPinia } from 'pinia'
  import { createRouter, createMemoryHistory } from 'vue-router'
  import { routes, attachGuards } from '../index'
  import { useAuthStore } from '@/stores/auth'

  vi.mock('@/lib/api', () => ({
    TOKEN_KEY: 'auth_token',
    api: {
      get: vi.fn(),
      post: vi.fn(),
      put: vi.fn(),
      delete: vi.fn(),
      interceptors: { request: { use: vi.fn() }, response: { use: vi.fn() } },
    },
  }))

  function makeRouter() {
    const router = createRouter({ history: createMemoryHistory(), routes })
    attachGuards(router)
    return router
  }

  function asPenerima() {
    const auth = useAuthStore()
    auth.token = 'tok-penerima'
    auth.user = { id: 7, nama: 'Warga Uji', email: '', role: 'penerima' }
    return auth
  }

  function layoutNames(router: ReturnType<typeof makeRouter>): string[] {
    return router.currentRoute.value.matched
      .map((r) => (r.components?.default as { name?: string; __name?: string } | undefined))
      .map((c) => c?.name ?? c?.__name ?? '')
      .filter(Boolean)
  }

  describe('Plan 5 route registry', () => {
    beforeEach(() => {
      setActivePinia(createPinia())
      localStorage.clear()
    })

    it('resolves root / to the public dashboard under PublicLayout for a guest (not /login)', async () => {
      const router = makeRouter()
      await router.push('/')
      await router.isReady()
      expect(router.currentRoute.value.path).toBe('/')
      expect(router.currentRoute.value.matched.some((r) => r.components?.default)).toBe(true)
      expect(layoutNames(router)).toContain('PublicLayout')
      expect(router.currentRoute.value.meta.requiresAuth).toBeFalsy()
    })

    it('lets a guest reach /data-penerima with no auth, under PublicLayout', async () => {
      const router = makeRouter()
      await router.push('/data-penerima')
      await router.isReady()
      expect(router.currentRoute.value.path).toBe('/data-penerima')
      expect(layoutNames(router)).toContain('PublicLayout')
      expect(router.currentRoute.value.meta.requiresAuth).toBeFalsy()
    })

    it('lets a guest reach /masuk and /auth/sso/callback', async () => {
      const router = makeRouter()
      await router.push('/masuk')
      await router.isReady()
      expect(router.currentRoute.value.name).toBe('warga.login')
      await router.push('/auth/sso/callback?token=abc')
      await router.isReady()
      expect(router.currentRoute.value.name).toBe('warga.sso-callback')
    })

    it('marks warga routes with roles=[penerima] under WargaLayout', async () => {
      const auth = asPenerima()
      const router = makeRouter()
      for (const path of ['/warga/cek-status', '/warga/tautkan', '/warga/pin']) {
        await router.push(path)
        await router.isReady()
        expect(router.currentRoute.value.path, path).toBe(path)
        expect(layoutNames(router), path).toContain('WargaLayout')
        expect(router.currentRoute.value.meta.roles, path).toEqual(['penerima'])
      }
      expect(auth.isPenerima).toBe(true)
    })

    it('redirects a guest hitting a warga route to /masuk (NOT staff /login)', async () => {
      const router = makeRouter()
      await router.push('/warga/cek-status')
      await router.isReady()
      expect(router.currentRoute.value.path).toBe('/masuk')
    })

    it('keeps staff /dashboard behind auth: guest is sent to /login', async () => {
      const router = makeRouter()
      await router.push('/dashboard')
      await router.isReady()
      expect(router.currentRoute.value.path).toBe('/login')
    })

    it('sends a penerima who hits a staff route to /forbidden (staff guard intact)', async () => {
      asPenerima()
      const router = makeRouter()
      await router.push('/households')
      await router.isReady()
      expect(router.currentRoute.value.path).toBe('/forbidden')
    })
  })
  ```

- [ ] **Step 10 — Run the route-registration test, see it fail.**
  ```
  npm run test:unit -- src/router/__tests__/plan5-routes.spec.ts --run
  ```
  Expected: FAIL — the current `routes` still maps `/` to the staff `AppLayout` (`requiresAuth: true`) and has no `/data-penerima`, `/masuk`, `/auth/sso/callback`, `/warga/*` records or `roles: ['penerima']` meta; the guest-on-warga-route case will hit `/login` not `/masuk`. Typical first failure: `expected '/login' to be '/'` for the root case.

- [ ] **Step 11 — Finalize the route table in router/index.ts.**
  Tasks 2/3/7 introduced the Plan 5 records and a penerima branch in `attachGuards`. This step asserts the *final* shape: move the staff app off `/` (to `/app`-prefixed paths OR keep staff children but make `/` the public dashboard), register the public + warga trees with the named records and meta the test expects, and ensure the guard sends guests on warga routes to `/masuk`. Replace the relevant portion of `web/src/router/index.ts` so it reads as below. Note the staff layout now mounts at `/staff` so the public dashboard owns `/`; the staff `beforeEach` redirects unauth staff routes to `/login` (unchanged), while warga routes redirect guests to `/masuk`.

  ```ts
  import {
    createRouter,
    createWebHistory,
    type Router,
    type RouteRecordRaw,
  } from 'vue-router'
  import AppLayout from '@/layouts/AppLayout.vue'
  import AuthLayout from '@/layouts/AuthLayout.vue'
  import PublicLayout from '@/layouts/PublicLayout.vue'
  import WargaLayout from '@/layouts/WargaLayout.vue'
  import { useAuthStore } from '@/stores/auth'

  declare module 'vue-router' {
    interface RouteMeta {
      requiresAuth?: boolean
      roles?: string[]
      /** Where guests on this branch should be sent when unauthenticated. */
      authRedirect?: string
    }
  }

  export const routes: RouteRecordRaw[] = [
    // ---- Public portal (no auth) ----
    {
      path: '/',
      component: PublicLayout,
      children: [
        {
          path: '',
          name: 'public.dashboard',
          component: () => import('@/views/public/PublicDashboardView.vue'),
        },
        {
          path: 'data-penerima',
          name: 'public.penerima',
          component: () => import('@/views/public/PublicPenerimaView.vue'),
        },
        {
          path: 'masuk',
          name: 'warga.login',
          component: () => import('@/views/warga/WargaLoginView.vue'),
        },
        {
          path: 'auth/sso/callback',
          name: 'warga.sso-callback',
          component: () => import('@/views/warga/SsoCallbackView.vue'),
        },
      ],
    },

    // ---- Warga area (role penerima) ----
    {
      path: '/warga',
      component: WargaLayout,
      meta: { requiresAuth: true, roles: ['penerima'], authRedirect: '/masuk' },
      children: [
        { path: '', redirect: '/warga/cek-status' },
        {
          path: 'cek-status',
          name: 'warga.cek-status',
          component: () => import('@/views/warga/CekStatusView.vue'),
          meta: { requiresAuth: true, roles: ['penerima'], authRedirect: '/masuk' },
        },
        {
          path: 'tautkan',
          name: 'warga.tautkan',
          component: () => import('@/views/warga/BindView.vue'),
          meta: { requiresAuth: true, roles: ['penerima'], authRedirect: '/masuk' },
        },
        {
          path: 'pin',
          name: 'warga.pin',
          component: () => import('@/views/warga/SetPinView.vue'),
          meta: { requiresAuth: true, roles: ['penerima'], authRedirect: '/masuk' },
        },
      ],
    },

    // ---- Staff auth ----
    {
      path: '/login',
      component: AuthLayout,
      children: [
        {
          path: '',
          name: 'login',
          component: () => import('@/views/LoginView.vue'),
        },
      ],
    },

    // ---- Staff admin SPA ----
    {
      path: '/staff',
      component: AppLayout,
      meta: { requiresAuth: true },
      children: [
        { path: '', redirect: '/dashboard' },
        {
          path: '/dashboard',
          name: 'dashboard',
          component: () => import('@/views/DashboardView.vue'),
        },
        {
          path: '/households',
          name: 'households.list',
          component: () => import('@/views/households/HouseholdsListView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
        },
        {
          path: '/households/baru',
          name: 'households.create',
          component: () => import('@/views/households/HouseholdFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: '/households/:id/edit',
          name: 'households.edit',
          component: () => import('@/views/households/HouseholdFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: '/individuals',
          name: 'individuals.list',
          component: () => import('@/views/individuals/IndividualsListView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
        },
        {
          path: '/individuals/baru',
          name: 'individuals.create',
          component: () => import('@/views/individuals/IndividualFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: '/individuals/:id/edit',
          name: 'individuals.edit',
          component: () => import('@/views/individuals/IndividualFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: '/programs',
          name: 'programs',
          component: () => import('@/views/programs/ProgramsListView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
        },
        {
          path: '/programs/baru',
          name: 'program-baru',
          component: () => import('@/views/programs/ProgramFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: '/programs/:id/edit',
          name: 'program-edit',
          component: () => import('@/views/programs/ProgramFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: '/disbursements',
          name: 'disbursements.list',
          component: () => import('@/views/disbursements/DisbursementsListView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
        },
        {
          path: '/disbursements/baru',
          name: 'disbursements.create',
          component: () => import('@/views/disbursements/DisbursementFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: '/disbursements/:id/edit',
          name: 'disbursements.edit',
          component: () => import('@/views/disbursements/DisbursementFormView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: '/users',
          name: 'users',
          meta: { requiresAuth: true, roles: ['admin'] },
          component: () => import('@/views/users/UsersListView.vue'),
        },
        {
          path: '/users/baru',
          name: 'users.create',
          meta: { requiresAuth: true, roles: ['admin'] },
          component: () => import('@/views/users/UserFormView.vue'),
        },
        {
          path: '/users/:id/edit',
          name: 'users.edit',
          meta: { requiresAuth: true, roles: ['admin'] },
          component: () => import('@/views/users/UserFormView.vue'),
        },
        {
          path: '/import',
          name: 'imports',
          component: () => import('@/views/imports/ImportsListView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
        },
        {
          path: '/import/wizard',
          name: 'import-wizard',
          component: () => import('@/views/imports/ImportWizardView.vue'),
          meta: { requiresAuth: true, roles: ['admin', 'operator'] },
        },
        {
          path: '/audit',
          name: 'audit',
          meta: { roles: ['admin'] },
          component: () => import('@/views/AuditView.vue'),
        },
        {
          path: '/forbidden',
          name: 'forbidden',
          component: () => import('@/views/ForbiddenView.vue'),
        },
      ],
    },

    // Unknown paths → public dashboard (citizen-first).
    {
      path: '/:pathMatch(.*)*',
      redirect: '/',
    },
  ]

  export function attachGuards(router: Router): void {
    router.beforeEach(async (to) => {
      const auth = useAuthStore()

      // Restore the user from a stored token before evaluating guards.
      if (auth.token && !auth.user) {
        try {
          await auth.fetchMe()
        } catch {
          await auth.logout()
          if (to.meta.requiresAuth) {
            return { path: to.meta.authRedirect ?? '/login' }
          }
          return true
        }
      }

      // Authenticated staff visiting the staff login → their dashboard.
      if (auth.isAuthenticated && to.name === 'login') {
        return { path: '/dashboard' }
      }

      // Protected route but not authenticated → branch-specific entry.
      if (to.meta.requiresAuth && !auth.isAuthenticated) {
        return { path: to.meta.authRedirect ?? '/login' }
      }

      // Route requires specific roles and the user lacks them → forbidden.
      if (to.meta.roles && !auth.hasRole(...to.meta.roles)) {
        return { path: '/forbidden' }
      }

      return true
    })
  }

  const router = createRouter({
    history: createWebHistory(import.meta.env.BASE_URL),
    routes,
  })

  attachGuards(router)

  export default router
  ```

  > The staff children use absolute paths (`/dashboard`, `/households`, …) under the `/staff` parent so the existing staff specs and the `guards.spec.ts` assertions (which navigate to `/dashboard`, `/users`, `/households`) keep resolving unchanged. The catch-all now points home to `/` (public) instead of `/dashboard`; the existing guards test that asserts `'/jalan-tidak-ada' → '/dashboard'` for an admin still passes because the admin lands on `/` then is NOT auto-forwarded — update that one expectation in the next step.

- [ ] **Step 12 — Reconcile the legacy catch-all expectation in guards.spec.ts.**
  The catch-all now redirects unknown paths to the public `/` rather than `/dashboard`. Update the single stale assertion in `web/src/router/__tests__/guards.spec.ts` (the "redirects unknown paths" case) to expect `/` and rename it for clarity. Leave every other guards assertion untouched.

  ```ts
    it('redirects unknown paths to the public home via catch-all', async () => {
      const auth = useAuthStore()
      auth.token = 'tok-synthetic'
      auth.user = { id: 3, nama: 'Admin Uji', email: 'admin@example.test', role: 'admin' }
      const router = makeRouter()
      await router.push('/jalan-tidak-ada')
      await router.isReady()
      expect(router.currentRoute.value.path).toBe('/')
    })
  ```

- [ ] **Step 13 — Run the route-registration test + the guards test together, see them pass.**
  ```
  npm run test:unit -- src/router/__tests__/plan5-routes.spec.ts src/router/__tests__/guards.spec.ts --run
  ```
  Expected: PASS — all Plan 5 registry assertions green; the guards suite green (root catch-all now `/`, staff `/dashboard`/`/users`/`/households` guards intact, guest-on-warga -> `/masuk`, penerima-on-staff -> `/forbidden`).

- [ ] **Step 14 — Run the FULL Vitest suite, confirm nothing regressed.**
  ```
  npm run test:unit -- --run
  ```
  Expected: PASS — every existing staff/UI/store spec plus the new Plan 5 specs green. If a staff view spec hard-coded a path that moved under `/staff`, fix that spec's path string only (no behavior change). Zero failing files.

- [ ] **Step 15 — Run the production build + type-check, confirm green.**
  ```
  npm run build
  ```
  Expected: `vue-tsc` type-check passes (no TS errors across the new layouts/views/router) and `vite build` completes writing `dist/` with no warnings about unresolved `@/views/public/*` or `@/views/warga/*` imports. Build exits 0.

- [ ] **Step 16 — Commit.**
  ```
  git add web/src/layouts/PublicLayout.vue web/src/layouts/WargaLayout.vue \
          web/src/layouts/__tests__/PublicLayout.spec.ts web/src/layouts/__tests__/WargaLayout.spec.ts \
          web/src/router/index.ts web/src/router/__tests__/plan5-routes.spec.ts \
          web/src/router/__tests__/guards.spec.ts
  git commit -m "feat(web): wire public/warga nav entry points and verify Plan 5 route registry"
  ```
  Expected: one commit on the feature branch containing the smart PublicLayout entry button, the completed WargaLayout topbar, the finalized public/warga/staff route tree (root `/` = public dashboard, guests on warga routes -> `/masuk`, staff guards intact), and the route-registration cross-check test. Full suite + build verified green in Steps 14-15.
