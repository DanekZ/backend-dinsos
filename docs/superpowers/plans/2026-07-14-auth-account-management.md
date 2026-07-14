# Auth Account Management Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give Sanctum tokens a bounded lifetime with a sliding-window refresh endpoint, and let any staff member change their own password (revoking other sessions).

**Architecture:** Enable Sanctum's global `expiration` (8h, env-driven, enforced off `created_at`). Add `POST /api/auth/refresh` that rotates the current token (mint new with identical abilities, delete old) while it is still valid. Add `POST /api/auth/password` (staff-only) that verifies the current password, sets a new one, and revokes all other tokens. No migration — `personal_access_tokens` already carries everything Sanctum needs.

**Tech Stack:** Laravel 11, PHP 8.4, Laravel Sanctum (PAT), Pest, PostgreSQL.

## Global Constraints

- **≤20 LOC per function** in `app/` — enforced by `tests/Feature/Architecture/BackendSizeLimitTest.php`. Extract helpers.
- **≤500 lines** in `backend/public/openapi.yaml` — enforced by `OpenApiDocsTest` ("keeps OpenAPI under the file LOC ceiling"). The file is at **493** lines; Task 1 first reclaims 8 lines by inlining two existing multi-line `parameters:` blocks, then adds the new paths.
- **Every `/api/*` route documented** in `backend/public/openapi.yaml` (path + method + `security` for sanctum routes + a success response + error envelopes) — enforced by `OpenApiDocsTest` + `tests/Feature/Documentation/OpenApiContractTest.php`.
- **No secret in audit/logs:** never write a password (plaintext or hash) to `audit_logs` or logs. Audit snapshots carry only non-secret fields.
- **No privilege drift:** a refreshed token keeps the exact abilities of the token it replaced.
- **Tests authenticate with real Bearer tokens** (`$user->createToken(...)->plainTextToken` + `Authorization: Bearer` header), **not** `Sanctum::actingAs()`. `refresh` and `changePassword` call `currentAccessToken()`, which is a real `PersonalAccessToken` (has `id`/`name`/`abilities`/`delete()`) only for real tokens; `actingAs` yields a `TransientToken` that lacks them.
- Token TTL default: `SANCTUM_EXPIRATION_MINUTES=480`. Password policy: `min:8` + letters + numbers, `confirmed`, `different` from current.

---

### Task 1: Token TTL + refresh rotation

**Files:**
- Modify: `backend/config/sanctum.php` (line 53, `'expiration' => null`)
- Modify: `backend/app/Http/Controllers/Auth/AuthController.php` (add `refresh()` + helper)
- Modify: `backend/routes/api.php` (auth group, ~line 40)
- Modify: `backend/public/openapi.yaml` (inline 2 param blocks; add `/api/auth/refresh`)
- Test: `backend/tests/Feature/Auth/TokenLifetimeTest.php` (create)

**Interfaces:**
- Consumes: `AuthController::userPayload(User): array` (existing private helper), Sanctum PAT.
- Produces: `POST /api/auth/refresh` → `{ token: string, user: {...} }` (schema `AuthTokenResponse`). Global `sanctum.expiration` now non-null (480 min).

- [ ] **Step 1: Write the failing test**

Create `backend/tests/Feature/Auth/TokenLifetimeTest.php`:

```php
<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function bearer(string $token): array
{
    return ['Authorization' => "Bearer {$token}"];
}

it('rotates a valid token: new token works, old token is revoked', function () {
    $user = User::factory()->create();
    $old = $user->createToken('staff-api', ['staff'])->plainTextToken;

    $res = postJson('/api/auth/refresh', [], bearer($old))->assertOk()
        ->assertJsonStructure(['token', 'user' => ['id', 'email', 'role']]);
    $new = $res->json('token');

    expect($new)->not->toBe($old);
    getJson('/api/auth/me', bearer($new))->assertOk();
    app('auth')->forgetGuards();
    getJson('/api/auth/me', bearer($old))->assertStatus(401);
    expect($user->fresh()->tokens()->count())->toBe(1);
});

it('preserves the exact abilities of the replaced token', function () {
    $user = User::factory()->create(['role' => UserRole::penerima, 'password' => null]);
    $old = $user->createToken('penerima-pin', ['penerima'])->plainTextToken;

    postJson('/api/auth/refresh', [], bearer($old))->assertOk();

    expect($user->fresh()->tokens()->sole()->abilities)->toBe(['penerima']);
});

it('rejects refresh for a token older than the TTL', function () {
    config(['sanctum.expiration' => 480]);
    $user = User::factory()->create();
    $token = $user->createToken('staff-api', ['staff'])->plainTextToken;
    $user->tokens()->update(['created_at' => now()->subMinutes(481)]);

    postJson('/api/auth/refresh', [], bearer($token))->assertStatus(401);
});

it('rejects a protected route with a token older than the TTL', function () {
    config(['sanctum.expiration' => 480]);
    $user = User::factory()->create();
    $token = $user->createToken('staff-api', ['staff'])->plainTextToken;
    $user->tokens()->update(['created_at' => now()->subMinutes(481)]);

    getJson('/api/auth/me', bearer($token))->assertStatus(401);
});

it('rejects refresh for a deactivated user', function () {
    $user = User::factory()->create(['aktif' => true]);
    $token = $user->createToken('staff-api', ['staff'])->plainTextToken;
    $user->update(['aktif' => false]);
    app('auth')->forgetGuards();

    postJson('/api/auth/refresh', [], bearer($token))->assertStatus(401);
});

it('rejects refresh without a token', function () {
    postJson('/api/auth/refresh')->assertStatus(401);
});
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test tests/Feature/Auth/TokenLifetimeTest.php`
Expected: FAIL — `POST /api/auth/refresh` returns 404 (route not defined).

- [ ] **Step 3: Enable the token TTL**

In `backend/config/sanctum.php`, change line 53 from `'expiration' => null,` to:

```php
    'expiration' => (int) env('SANCTUM_EXPIRATION_MINUTES', 480),
```

- [ ] **Step 4: Add the `refresh()` action**

In `backend/app/Http/Controllers/Auth/AuthController.php`, add these two methods (place `refresh()` after `logout()`; keep each ≤20 LOC):

```php
    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $user->currentAccessToken();
        $token = $user->createToken($current->name, $this->tokenAbilities($current))->plainTextToken;
        $current->delete();

        return response()->json(['token' => $token, 'user' => $this->userPayload($user)]);
    }

    /**
     * @return array<int, string>
     */
    private function tokenAbilities(\Laravel\Sanctum\PersonalAccessToken $token): array
    {
        return $token->abilities ?: ['*'];
    }
```

- [ ] **Step 5: Register the route**

In `backend/routes/api.php`, inside the `Route::prefix('auth')->middleware('no-store')->group(...)` block (next to `logout`), add:

```php
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware(['auth:sanctum', 'throttle:30,1']);
```

- [ ] **Step 6: Reclaim OpenAPI lines (inline two `parameters:` blocks)**

In `backend/public/openapi.yaml`, replace the multi-line `/api/public/penerima` parameters block:

```yaml
      parameters:
        - {$ref: '#/components/parameters/Page'}
        - {$ref: '#/components/parameters/ProgramIdQuery'}
        - {$ref: '#/components/parameters/KelurahanIdQuery'}
        - {$ref: '#/components/parameters/PeriodeQuery'}
        - {$ref: '#/components/parameters/JenisQuery'}
        - {$ref: '#/components/parameters/CaptchaTokenHeader'}
```

with the single line:

```yaml
      parameters: [{$ref: '#/components/parameters/Page'}, {$ref: '#/components/parameters/ProgramIdQuery'}, {$ref: '#/components/parameters/KelurahanIdQuery'}, {$ref: '#/components/parameters/PeriodeQuery'}, {$ref: '#/components/parameters/JenisQuery'}, {$ref: '#/components/parameters/CaptchaTokenHeader'}]
```

And replace the `/api/auth/sso/callback` parameters block:

```yaml
      parameters:
        - {name: state, in: query, required: true, schema: {type: string}}
        - {name: code, in: query, required: true, schema: {type: string}}
```

with the single line:

```yaml
      parameters: [{name: state, in: query, required: true, schema: {type: string}}, {name: code, in: query, required: true, schema: {type: string}}]
```

- [ ] **Step 7: Document the refresh path**

In `backend/public/openapi.yaml`, add immediately after the `/api/auth/logout:` operation block (before `/api/auth/me:`):

```yaml
  /api/auth/refresh:
    post:
      tags: [Auth]
      summary: Rotasi token aktif menjadi token baru dengan masa berlaku diperbarui
      security: [{sanctum: []}]
      responses: {'200': {description: Token baru, content: {application/json: {schema: {$ref: '#/components/schemas/AuthTokenResponse'}}}}, '401': {$ref: '#/components/responses/Unauthorized'}, '429': {$ref: '#/components/responses/Error'}}
```

- [ ] **Step 8: Run tests to verify they pass**

Run: `php artisan test tests/Feature/Auth/TokenLifetimeTest.php tests/Feature/OpenApiDocsTest.php tests/Feature/Documentation/OpenApiContractTest.php tests/Feature/Architecture/BackendSizeLimitTest.php`
Expected: PASS. Also confirm `wc -l backend/public/openapi.yaml` ≤ 500.

- [ ] **Step 9: Run the full suite**

Run: `php artisan test`
Expected: PASS (baseline 506 + 6 new tests → 512).

- [ ] **Step 10: Commit**

```bash
git add backend/config/sanctum.php backend/app/Http/Controllers/Auth/AuthController.php backend/routes/api.php backend/public/openapi.yaml backend/tests/Feature/Auth/TokenLifetimeTest.php
git commit -m "feat(auth): token TTL + sliding-window refresh endpoint"
```

---

### Task 2: Staff self-service change-password

**Files:**
- Modify: `backend/app/Http/Controllers/Auth/AuthController.php` (add `changePassword()` + helpers)
- Modify: `backend/routes/api.php` (auth group)
- Modify: `backend/public/openapi.yaml` (add `/api/auth/password`)
- Test: `backend/tests/Feature/Auth/PasswordChangeTest.php` (create)

**Interfaces:**
- Consumes: `User` model with `password` (`hashed` cast), Sanctum PAT, `AuditLogger::record`.
- Produces: `POST /api/auth/password` → `{ message: string }` (200); revokes all tokens except the caller's.

- [ ] **Step 1: Write the failing test**

Create `backend/tests/Feature/Auth/PasswordChangeTest.php`:

```php
<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function staffToken(User $user, string $name = 'staff-api'): string
{
    return $user->createToken($name, ['staff'])->plainTextToken;
}

function authHeader(string $token): array
{
    return ['Authorization' => "Bearer {$token}"];
}

$valid = ['current_password' => 'oldpass123', 'new_password' => 'newpass456', 'new_password_confirmation' => 'newpass456'];

it('changes the password, keeps the current session, revokes the others', function () use ($valid) {
    $user = User::factory()->create(['password' => Hash::make('oldpass123')]);
    $keep = staffToken($user, 'current');
    $other = staffToken($user, 'other');

    postJson('/api/auth/password', $valid, authHeader($keep))->assertOk();

    expect(Hash::check('newpass456', $user->fresh()->password))->toBeTrue();
    getJson('/api/auth/me', authHeader($keep))->assertOk();          // current survives
    app('auth')->forgetGuards();
    getJson('/api/auth/me', authHeader($other))->assertStatus(401);   // other revoked
});

it('writes an audit row without leaking the password', function () use ($valid) {
    $user = User::factory()->create(['password' => Hash::make('oldpass123')]);
    postJson('/api/auth/password', $valid, authHeader(staffToken($user)))->assertOk();

    $row = DB::table('audit_logs')->where('action', 'auth.password.change')->latest('id')->first();
    expect($row)->not->toBeNull();
    expect(json_encode($row))->not->toContain('newpass456')->not->toContain('oldpass123');
});

it('rejects a wrong current password with 422', function () {
    $user = User::factory()->create(['password' => Hash::make('oldpass123')]);
    postJson('/api/auth/password', [
        'current_password' => 'salah', 'new_password' => 'newpass456', 'new_password_confirmation' => 'newpass456',
    ], authHeader(staffToken($user)))->assertStatus(422);
});

it('rejects a weak new password with 422', function () {
    $user = User::factory()->create(['password' => Hash::make('oldpass123')]);
    postJson('/api/auth/password', [
        'current_password' => 'oldpass123', 'new_password' => 'short', 'new_password_confirmation' => 'short',
    ], authHeader(staffToken($user)))->assertStatus(422);
});

it('rejects reusing the current password with 422', function () {
    $user = User::factory()->create(['password' => Hash::make('oldpass123')]);
    postJson('/api/auth/password', [
        'current_password' => 'oldpass123', 'new_password' => 'oldpass123', 'new_password_confirmation' => 'oldpass123',
    ], authHeader(staffToken($user)))->assertStatus(422);
});

it('forbids a penerima (non-staff ability) from changing a password', function () use ($valid) {
    $user = User::factory()->create(['role' => UserRole::penerima, 'password' => null]);
    $token = $user->createToken('penerima-pin', ['penerima'])->plainTextToken;

    postJson('/api/auth/password', $valid, authHeader($token))->assertStatus(403);
});

it('rejects an unauthenticated change-password', function () use ($valid) {
    postJson('/api/auth/password', $valid)->assertStatus(401);
});
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test tests/Feature/Auth/PasswordChangeTest.php`
Expected: FAIL — `POST /api/auth/password` returns 404 (route not defined).

- [ ] **Step 3: Add the `changePassword()` action + helpers**

In `backend/app/Http/Controllers/Auth/AuthController.php`, add the import at the top:

```php
use Illuminate\Validation\Rules\Password;
```

and add these methods (keep each ≤20 LOC):

```php
    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $this->passwordRules($request);

        if (! Hash::check($data['current_password'], (string) $user->password)) {
            $this->rejectCurrentPassword();
        }

        $user->password = $data['new_password'];
        $user->save();
        $this->revokeOtherTokens($user, $user->currentAccessToken()->id);
        AuditLogger::record('auth.password.change', User::class, $user->id, [], ['role' => $user->role->value]);

        return response()->json(['message' => 'Kata sandi berhasil diperbarui.']);
    }

    private function passwordRules(Request $request): array
    {
        return $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ]);
    }

    private function rejectCurrentPassword(): never
    {
        throw ValidationException::withMessages([
            'current_password' => ['Kata sandi saat ini salah.'],
        ])->status(422);
    }

    private function revokeOtherTokens(User $user, int $keepId): void
    {
        $user->tokens()->where('id', '!=', $keepId)->delete();
    }
```

- [ ] **Step 4: Register the route**

In `backend/routes/api.php`, inside the `auth` group, add:

```php
    Route::post('/password', [AuthController::class, 'changePassword'])->middleware(['auth:sanctum', 'ability:staff', 'throttle:10,1']);
```

- [ ] **Step 5: Document the password path**

In `backend/public/openapi.yaml`, add after the `/api/auth/refresh:` block:

```yaml
  /api/auth/password:
    post:
      tags: [Auth]
      summary: Ganti kata sandi staff sendiri lalu cabut sesi lain
      security: [{sanctum: []}]
      requestBody: {required: true, content: {application/json: {schema: {type: object, required: [current_password, new_password, new_password_confirmation], properties: {current_password: {type: string}, new_password: {type: string, minLength: 8}, new_password_confirmation: {type: string}}}}}}
      responses: {'200': {$ref: '#/components/responses/Message'}, '401': {$ref: '#/components/responses/Unauthorized'}, '403': {$ref: '#/components/responses/Forbidden'}, '422': {$ref: '#/components/responses/ValidationError'}, '429': {$ref: '#/components/responses/Error'}}
```

- [ ] **Step 6: Run tests to verify they pass**

Run: `php artisan test tests/Feature/Auth/PasswordChangeTest.php tests/Feature/OpenApiDocsTest.php tests/Feature/Documentation/OpenApiContractTest.php tests/Feature/Architecture/BackendSizeLimitTest.php`
Expected: PASS. Confirm `wc -l backend/public/openapi.yaml` ≤ 500.

- [ ] **Step 7: Run the full suite**

Run: `php artisan test`
Expected: PASS (Task 1's 512 + 7 new tests → 519).

- [ ] **Step 8: Commit**

```bash
git add backend/app/Http/Controllers/Auth/AuthController.php backend/routes/api.php backend/public/openapi.yaml backend/tests/Feature/Auth/PasswordChangeTest.php
git commit -m "feat(auth): staff self-service change-password revoking other sessions"
```

---

### Task 3: Final verification & whole-branch review

**Files:** none (verification only).

- [ ] **Step 1: Full suite green**

Run: `php artisan test`
Expected: PASS (519), including `BackendSizeLimitTest`, `OpenApiDocsTest`, `OpenApiContractTest`.

- [ ] **Step 2: Whole-branch review**

Dispatch the final whole-branch code reviewer (opus) over `main..HEAD` with these focus points: (a) refresh cannot resurrect an expired/inactive token or escalate abilities; (b) change-password requires the real current password, forbids reuse, and never leaks a password to audit/logs; (c) "revoke other sessions" keeps exactly the caller's token; (d) the global TTL does not silently break existing SSO/pin/login flows; (e) OpenAPI stays ≤500 lines with both routes documented.

- [ ] **Step 3: Finish the branch**

Use `superpowers:finishing-a-development-branch` to present merge/PR options. (Open a PR only if the user asks — outward-facing.)

---

## Notes for the implementer

- **Sanctum expiration is `created_at`-based**, not `last_used_at`. "Sliding window" = each refresh mints a token with a fresh `created_at`. An already-expired token cannot refresh (the `auth:sanctum` guard rejects it first).
- **`different:current_password`** compares the two submitted fields; combined with the `Hash::check` on the stored hash, it blocks both "new equals the value I typed as current" and "new equals my actual current password."
- The `hashed` cast on `User::password` hashes on assignment — assign the plaintext `new_password` directly; do **not** wrap it in `Hash::make` (that double-hashes).
- Optional follow-up (out of scope): schedule `sanctum:prune-expired --hours=24` to reap abandoned expired token rows.
