# Staff-Assisted PIN Recovery Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give a warga who forgot their PIN a secure recovery path — staff resets it to a one-time temp PIN that the warga must change on first login.

**Architecture:** Additive columns on `pin_credentials` (`must_change`, `temp_expires_at`). A staff-only endpoint mints a hashed CSPRNG temp PIN (returned once). A new penerima `pin/change` endpoint verifies the old PIN and sets a new one, clearing the temp flags. A middleware blocks every penerima route except change/logout while `must_change` is set. `pin/login` surfaces `must_change` and rejects expired temp PINs.

**Tech Stack:** Laravel 11, PHP 8.4, Pest, PostgreSQL, Sanctum. Spec: `docs/superpowers/specs/2026-07-14-staff-assisted-pin-recovery-design.md`.

## Global Constraints

- **≤20 LOC per function** in `backend/app` and routes — enforced by `tests/Feature/Architecture/BackendSizeLimitTest.php`. Extract helpers; keep comments in docblocks above the signature (they don't count).
- **Every `/api/*` route MUST be in `backend/public/openapi.yaml`** (path + method + security + responses) — enforced by `tests/Feature/OpenApiDocsTest.php` + `OpenApiContractTest.php`. Add the OpenAPI entry in the SAME task that adds the route.
- **No NIK enumeration:** unknown/not-registered NIK returns the SAME generic error as a wrong one. Never echo raw NIK.
- **PII:** identify a warga by `NikHasher::hash($nik)`; never store/log raw NIK. Temp PIN is CSPRNG, hashed at rest (`pin` cast is `hashed`), returned in plaintext ONCE.
- All work on branch `feat/pin-recovery`. Run the full suite (`php artisan test`) green before each commit.
- Working dir for all commands: `backend/`.

---

### Task 1: Migration + model — `must_change` + `temp_expires_at`

**Files:**
- Create: `backend/database/migrations/2026_07_14_000001_add_recovery_to_pin_credentials_table.php`
- Modify: `backend/app/Models/PinCredential.php`
- Test: `backend/tests/Unit/PinCredentialRecoveryTest.php`

**Interfaces:**
- Produces: `PinCredential` gains fillable/cast `must_change` (bool) + `temp_expires_at` (datetime). Table `pin_credentials` gains both columns.

- [ ] **Step 1: Write the failing test**

```php
<?php // backend/tests/Unit/PinCredentialRecoveryTest.php

use App\Models\PinCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('casts must_change to bool and temp_expires_at to a date, defaulting off', function () {
    $cred = PinCredential::create([
        'nik_hash' => 'hash-1',
        'pin' => '123456',
    ]);

    expect($cred->must_change)->toBeFalse()
        ->and($cred->temp_expires_at)->toBeNull();

    $cred->update(['must_change' => true, 'temp_expires_at' => now()->addHours(72)]);
    $fresh = $cred->fresh();

    expect($fresh->must_change)->toBeTrue()
        ->and($fresh->temp_expires_at)->toBeInstanceOf(\Illuminate\Support\Carbon::class);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/PinCredentialRecoveryTest.php`
Expected: FAIL — `must_change` column/attribute missing.

- [ ] **Step 3: Write the migration**

```php
<?php // backend/database/migrations/2026_07_14_000001_add_recovery_to_pin_credentials_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pin_credentials', function (Blueprint $table): void {
            // Staff-reset temp PIN must be changed by the warga on first login;
            // temp_expires_at bounds how long the reset stays usable.
            $table->boolean('must_change')->default(false)->after('locked_until');
            $table->timestamp('temp_expires_at')->nullable()->after('must_change');
        });
    }

    public function down(): void
    {
        Schema::table('pin_credentials', function (Blueprint $table): void {
            $table->dropColumn(['must_change', 'temp_expires_at']);
        });
    }
};
```

- [ ] **Step 4: Update the model**

In `backend/app/Models/PinCredential.php`, add to `$fillable` (after `'locked_until',`):

```php
        'must_change',
        'temp_expires_at',
```

And in `casts()` (after `'locked_until' => 'datetime',`):

```php
            'must_change' => 'boolean',
            'temp_expires_at' => 'datetime',
```

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test tests/Unit/PinCredentialRecoveryTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add database/migrations/2026_07_14_000001_add_recovery_to_pin_credentials_table.php app/Models/PinCredential.php tests/Unit/PinCredentialRecoveryTest.php
git commit -m "feat(pin): add must_change + temp_expires_at to pin_credentials"
```

---

### Task 2: Staff reset-PIN endpoint

**Files:**
- Create: `backend/app/Http/Controllers/Staff/PenerimaPinController.php`
- Modify: `backend/routes/api.php` (add route inside the `staff` prefix group)
- Modify: `backend/public/openapi.yaml` (add path + requestBody)
- Test: `backend/tests/Feature/Staff/PenerimaPinResetTest.php`

**Interfaces:**
- Consumes: `PinCredential` (Task 1), `NikHasher::hash`, `AuditLogger::record(action, entity, entityId, before, after)`.
- Produces: `POST /api/staff/penerima/reset-pin` — body `{nik}`; returns `{message, temp_pin}` (temp PIN once) on success, generic 422 when NIK is not an onboarded penerima. Writes `PinCredential` with `must_change=true`, `temp_expires_at=now()+72h`, `failed_attempts=0`, `locked_until=null`. Role: admin+operator only.

- [ ] **Step 1: Write the failing test**

```php
<?php // backend/tests/Feature/Staff/PenerimaPinResetTest.php

use App\Enums\UserRole;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function seedOnboardedPenerima(string $nik = '3274010101900001'): string
{
    $nikHash = NikHasher::hash($nik);
    $user = User::factory()->create(['role' => UserRole::penerima, 'aktif' => true, 'password' => null]);
    \DB::table('recipient_links')->insert([
        'user_id' => $user->id, 'sso_sub' => null, 'nik_hash' => $nikHash,
        'linked_via' => 'manual', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $nikHash;
}

it('lets an operator reset a penerima PIN, returning a temp PIN once and flagging must_change', function () {
    $nikHash = seedOnboardedPenerima();
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $res = actingAs($operator, 'sanctum')->postJson('/api/staff/penerima/reset-pin', ['nik' => '3274010101900001']);

    $res->assertOk()->assertJsonStructure(['message', 'temp_pin']);
    $temp = $res->json('temp_pin');
    expect($temp)->toMatch('/^\d{6}$/');

    $cred = PinCredential::where('nik_hash', $nikHash)->first();
    expect($cred)->not->toBeNull()
        ->and($cred->must_change)->toBeTrue()
        ->and($cred->temp_expires_at)->not->toBeNull()
        ->and(Hash::check($temp, $cred->getAttributes()['pin']))->toBeTrue();

    $this->assertDatabaseHas('audit_logs', ['action' => 'pin.reset', 'entity' => 'PinCredential']);
});

it('returns a generic 422 for a NIK that is not an onboarded penerima (no enumeration)', function () {
    $operator = User::factory()->create(['role' => UserRole::operator]);

    actingAs($operator, 'sanctum')
        ->postJson('/api/staff/penerima/reset-pin', ['nik' => '9999999999999999'])
        ->assertStatus(422);

    expect(PinCredential::count())->toBe(0);
});

it('forbids a viewer and a penerima, and rejects the unauthenticated', function () {
    seedOnboardedPenerima();

    actingAs(User::factory()->create(['role' => UserRole::viewer]), 'sanctum')
        ->postJson('/api/staff/penerima/reset-pin', ['nik' => '3274010101900001'])->assertStatus(403);
    actingAs(User::factory()->create(['role' => UserRole::penerima]), 'sanctum')
        ->postJson('/api/staff/penerima/reset-pin', ['nik' => '3274010101900001'])->assertStatus(403);
    postJson('/api/staff/penerima/reset-pin', ['nik' => '3274010101900001'])->assertStatus(401);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Staff/PenerimaPinResetTest.php`
Expected: FAIL — route `/api/staff/penerima/reset-pin` not defined (404/405).

- [ ] **Step 3: Create the controller**

```php
<?php // backend/app/Http/Controllers/Staff/PenerimaPinController.php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\PinCredential;
use App\Support\Audit\AuditLogger;
use App\Support\Pii\NikHasher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PenerimaPinController extends Controller
{
    private const TEMP_TTL_HOURS = 72;

    public function reset(Request $request): JsonResponse
    {
        $nik = $request->validate(['nik' => ['required', 'string', 'regex:/^\d{16}$/']])['nik'];
        $nikHash = NikHasher::hash($nik);

        if (! $this->isOnboardedPenerima($nikHash)) {
            // Generic — never reveal whether a NIK is registered.
            throw ValidationException::withMessages(['nik' => ['NIK tidak dapat direset.']])->status(422);
        }

        $tempPin = $this->writeTempPin($nikHash);
        AuditLogger::record('pin.reset', 'PinCredential', null, [], ['nik_hash' => $nikHash]);

        return response()->json([
            'message' => 'PIN sementara dibuat. Sampaikan ke warga; berlaku 72 jam dan wajib diganti saat login.',
            'temp_pin' => $tempPin,
        ]);
    }

    private function isOnboardedPenerima(string $nikHash): bool
    {
        return DB::table('recipient_links')
            ->where('nik_hash', $nikHash)
            ->whereNotNull('verified_at')
            ->exists();
    }

    private function writeTempPin(string $nikHash): string
    {
        $tempPin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        PinCredential::updateOrCreate(
            ['nik_hash' => $nikHash],
            [
                'pin' => $tempPin, // 'hashed' cast hashes on assignment
                'must_change' => true,
                'temp_expires_at' => now()->addHours(self::TEMP_TTL_HOURS),
                'failed_attempts' => 0,
                'locked_until' => null,
            ],
        );

        return $tempPin;
    }
}
```

- [ ] **Step 4: Register the route**

In `backend/routes/api.php`, inside the `Route::prefix('staff')->...->group(function () use (...) {` body (e.g. right after `$staffBaseRoutes();`), add:

```php
    Route::post('penerima/reset-pin', [\App\Http\Controllers\Staff\PenerimaPinController::class, 'reset'])
        ->middleware(['role:admin,operator', 'throttle:30,1']);
```

(The group already applies `role:admin,operator,viewer`; the extra `role:admin,operator` intersects to exclude viewer.)

- [ ] **Step 5: Document the route in OpenAPI**

In `backend/public/openapi.yaml`, under `paths:`, add (place near the other `/api/staff/...` paths):

```yaml
  /api/staff/penerima/reset-pin:
    post:
      tags: [Staff Penerima]
      summary: Reset PIN warga ke PIN sementara (staff)
      security: [{sanctum: []}]
      requestBody: {$ref: '#/components/requestBodies/PenerimaPinReset'}
      responses: {'200': {$ref: '#/components/responses/Message'}, '401': {$ref: '#/components/responses/Unauthorized'}, '403': {$ref: '#/components/responses/Forbidden'}, '422': {$ref: '#/components/responses/ValidationError'}, '429': {$ref: '#/components/responses/Error'}}
```

And under `components: requestBodies:` add:

```yaml
    PenerimaPinReset:
      required: true
      content:
        application/json:
          schema:
            type: object
            required: [nik]
            properties:
              nik: {type: string, pattern: '^\d{16}$', example: '3274010101900001'}
```

- [ ] **Step 6: Run the endpoint test + the OpenAPI + size gates**

Run: `php artisan test tests/Feature/Staff/PenerimaPinResetTest.php tests/Feature/OpenApiDocsTest.php tests/Feature/Documentation/OpenApiContractTest.php tests/Feature/Architecture/BackendSizeLimitTest.php`
Expected: PASS. (If a size failure lists `PenerimaPinController`, extract a helper until ≤20 LOC.)

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Staff/PenerimaPinController.php routes/api.php public/openapi.yaml tests/Feature/Staff/PenerimaPinResetTest.php
git commit -m "feat(pin): staff reset-pin endpoint issuing a one-time temp PIN"
```

---

### Task 3: Penerima change-PIN endpoint + weak-PIN blocklist

**Files:**
- Modify: `backend/app/Http/Controllers/Auth/PinController.php` (add `change()` + helpers)
- Modify: `backend/routes/api.php` (add route in the `auth` group)
- Modify: `backend/public/openapi.yaml`
- Test: `backend/tests/Feature/Auth/PinChangeTest.php`

**Interfaces:**
- Consumes: `PinCredential` (Task 1), the authenticated penerima → their verified `recipient_link` → `nik_hash`.
- Produces: `POST /api/auth/pin/change` — body `{old_pin, new_pin}`; verifies `old_pin`, blocks weak `new_pin`, sets `new_pin` (hashed) with `must_change=false`, `temp_expires_at=null`. Wrong old-pin → generic 422. Private helper `isWeakPin(string): bool` on `PinController`.

- [ ] **Step 1: Write the failing test**

```php
<?php // backend/tests/Feature/Auth/PinChangeTest.php

use App\Enums\UserRole;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function penerimaWithPin(string $oldPin, bool $mustChange = true): User
{
    $nik = '3274010101900001';
    $nikHash = NikHasher::hash($nik);
    $user = User::factory()->create(['role' => UserRole::penerima, 'aktif' => true, 'password' => null]);
    \DB::table('recipient_links')->insert([
        'user_id' => $user->id, 'sso_sub' => null, 'nik_hash' => $nikHash,
        'linked_via' => 'manual', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    PinCredential::create([
        'nik_hash' => $nikHash, 'pin' => $oldPin,
        'must_change' => $mustChange, 'temp_expires_at' => $mustChange ? now()->addHours(72) : null,
    ]);

    return $user;
}

it('changes the PIN with a correct old PIN and clears the must_change flag', function () {
    $user = penerimaWithPin('111111');
    Sanctum::actingAs($user, ['penerima']);

    $this->postJson('/api/auth/pin/change', ['old_pin' => '111111', 'new_pin' => '481902'])
        ->assertOk();

    $cred = PinCredential::first();
    expect(Hash::check('481902', $cred->getAttributes()['pin']))->toBeTrue()
        ->and($cred->must_change)->toBeFalse()
        ->and($cred->temp_expires_at)->toBeNull();
});

it('rejects a wrong old PIN with a generic 422', function () {
    $user = penerimaWithPin('111111');
    Sanctum::actingAs($user, ['penerima']);

    $this->postJson('/api/auth/pin/change', ['old_pin' => '000000', 'new_pin' => '481902'])
        ->assertStatus(422);
});

it('rejects a weak new PIN (000000, 123456, all-same)', function () {
    $user = penerimaWithPin('111111');
    Sanctum::actingAs($user, ['penerima']);

    foreach (['000000', '123456', '111111'] as $weak) {
        $this->postJson('/api/auth/pin/change', ['old_pin' => '111111', 'new_pin' => $weak])
            ->assertStatus(422);
    }
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Auth/PinChangeTest.php`
Expected: FAIL — route not defined.

- [ ] **Step 3: Add `change()` + helpers to `PinController`**

Add these methods inside `class PinController` (place after `login()`):

```php
    public function change(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'old_pin' => ['required', 'string'],
            'new_pin' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $link = $this->verifiedLink($request->user()->id);
        $cred = $link ? PinCredential::where('nik_hash', $link->nik_hash)->first() : null;

        if ($cred === null || ! $this->pinMatches($cred, $validated['old_pin'])) {
            $this->rejectPinLogin();
        }
        if ($this->isWeakPin($validated['new_pin'])) {
            $this->rejectWeakPin();
        }

        $cred->forceFill([
            'pin' => $validated['new_pin'],
            'must_change' => false,
            'temp_expires_at' => null,
        ])->save();

        return response()->json(['message' => 'PIN berhasil diganti.']);
    }

    private function isWeakPin(string $pin): bool
    {
        $blocklist = ['000000', '111111', '123456', '654321', '121212', '112233'];

        return in_array($pin, $blocklist, true) || (bool) preg_match('/^(\d)\1{5}$/', $pin);
    }

    private function rejectWeakPin(): never
    {
        throw ValidationException::withMessages([
            'new_pin' => ['PIN terlalu mudah ditebak. Pilih kombinasi lain.'],
        ])->status(422);
    }
```

Note: `verifiedLink`, `pinMatches`, `rejectPinLogin` already exist on `PinController`. `PinCredential`, `Request`, `JsonResponse`, `ValidationException` are already imported.

- [ ] **Step 4: Register the route**

In `backend/routes/api.php`, inside `Route::prefix('auth')->middleware('no-store')->group(...)`, after the `pin/set` line, add:

```php
    Route::post('/pin/change', [PinController::class, 'change'])
        ->middleware(['auth:sanctum', 'ability:penerima', 'role:penerima', 'throttle:pin-login']);
```

- [ ] **Step 5: Document in OpenAPI**

In `backend/public/openapi.yaml`, under `paths:` after `/api/auth/pin/set:` add:

```yaml
  /api/auth/pin/change:
    post:
      tags: [Auth]
      summary: Ganti PIN warga (old PIN -> new PIN), mengosongkan flag PIN sementara
      security: [{sanctum: []}]
      requestBody: {$ref: '#/components/requestBodies/PinChange'}
      responses: {'200': {$ref: '#/components/responses/Message'}, '401': {$ref: '#/components/responses/Unauthorized'}, '403': {$ref: '#/components/responses/Forbidden'}, '422': {$ref: '#/components/responses/ValidationError'}, '429': {$ref: '#/components/responses/Error'}}
```

Under `components: requestBodies:` add:

```yaml
    PinChange:
      required: true
      content:
        application/json:
          schema:
            type: object
            required: [old_pin, new_pin]
            properties:
              old_pin: {type: string, example: '111111'}
              new_pin: {type: string, pattern: '^\d{6}$', example: '481902'}
```

- [ ] **Step 6: Run tests + gates**

Run: `php artisan test tests/Feature/Auth/PinChangeTest.php tests/Feature/OpenApiDocsTest.php tests/Feature/Documentation/OpenApiContractTest.php tests/Feature/Architecture/BackendSizeLimitTest.php`
Expected: PASS. (If `change()` exceeds 20 LOC per the size test, extract the lookup into a `private function credentialForUser(int $userId): ?PinCredential` helper.)

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Auth/PinController.php routes/api.php public/openapi.yaml tests/Feature/Auth/PinChangeTest.php
git commit -m "feat(pin): penerima pin/change endpoint with weak-PIN blocklist"
```

---

### Task 4: `pin/login` temp handling + expiry

**Files:**
- Modify: `backend/app/Http/Controllers/Auth/PinController.php` (`login()` + helpers)
- Test: `backend/tests/Feature/Auth/PinLoginTempTest.php`

**Interfaces:**
- Consumes: `PinCredential.must_change`, `PinCredential.temp_expires_at` (Task 1).
- Produces: `pin/login` success response gains `must_change` (bool). An expired temp PIN (`temp_expires_at` in the past) is rejected 422 with a distinct message.

- [ ] **Step 1: Write the failing test**

```php
<?php // backend/tests/Feature/Auth/PinLoginTempTest.php

use App\Enums\UserRole;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function seedTempCred(string $pin, $expiresAt): void
{
    $nikHash = NikHasher::hash('3274010101900001');
    $user = User::factory()->create(['role' => UserRole::penerima, 'aktif' => true, 'password' => null]);
    \DB::table('recipient_links')->insert([
        'user_id' => $user->id, 'sso_sub' => null, 'nik_hash' => $nikHash,
        'linked_via' => 'manual', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    PinCredential::create([
        'nik_hash' => $nikHash, 'pin' => $pin, 'must_change' => true, 'temp_expires_at' => $expiresAt,
    ]);
}

it('logs in with a valid temp PIN and flags must_change in the response', function () {
    seedTempCred('222222', now()->addHours(1));

    postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '222222'])
        ->assertOk()
        ->assertJsonPath('must_change', true)
        ->assertJsonStructure(['token']);
});

it('rejects an expired temp PIN with a distinct message', function () {
    seedTempCred('222222', now()->subMinute());

    postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '222222'])
        ->assertStatus(422)
        ->assertJsonPath('errors.nik.0', 'PIN sementara sudah kedaluwarsa. Minta reset ke petugas.');
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Auth/PinLoginTempTest.php`
Expected: FAIL — response has no `must_change`; expired temp still logs in.

- [ ] **Step 3: Update `login()` + add helpers**

Replace `PinController::login()` with:

```php
    public function login(Request $request): JsonResponse
    {
        $validated = $this->validatedLogin($request);
        $cred = $this->credentialFor($validated['nik']);
        $this->rejectIfTempExpired($cred);
        $this->acceptCredential($cred, $validated['pin']);
        $user = $this->resolvePenerima($cred->nik_hash);

        AuditLogger::record('pin.login.success', 'User', $user->id, [], []);

        return response()->json($this->tokenPayload($user) + ['must_change' => (bool) $cred->must_change]);
    }

    private function rejectIfTempExpired(PinCredential $cred): void
    {
        if ($cred->temp_expires_at !== null && $cred->temp_expires_at->isPast()) {
            throw ValidationException::withMessages([
                'nik' => ['PIN sementara sudah kedaluwarsa. Minta reset ke petugas.'],
            ])->status(422);
        }
    }
```

- [ ] **Step 4: Run tests + gates**

Run: `php artisan test tests/Feature/Auth/PinLoginTempTest.php tests/Feature/Auth/PinLoginTest.php tests/Feature/Architecture/BackendSizeLimitTest.php`
Expected: PASS (existing `PinLoginTest` still green — `must_change` is additive; non-temp creds have `must_change=false`).

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Auth/PinController.php tests/Feature/Auth/PinLoginTempTest.php
git commit -m "feat(pin): surface must_change on login and reject expired temp PIN"
```

---

### Task 5: `pin.must-change` middleware — block penerima routes until changed

**Files:**
- Create: `backend/app/Http/Middleware/EnsurePinChanged.php`
- Modify: `backend/bootstrap/app.php` (register alias `pin.must-change`)
- Modify: `backend/routes/api.php` (apply to the `penerima` prefix group)
- Test: `backend/tests/Feature/Auth/PinMustChangeTest.php`

**Interfaces:**
- Consumes: authenticated penerima → verified `recipient_link` → `PinCredential.must_change` (Task 1).
- Produces: while `must_change=true`, any route in the `penerima` prefix returns 403; `pin/change` (in the `auth` group, not the `penerima` prefix) stays reachable.

- [ ] **Step 1: Write the failing test**

```php
<?php // backend/tests/Feature/Auth/PinMustChangeTest.php

use App\Enums\UserRole;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function penerimaMustChange(bool $mustChange): User
{
    $nikHash = NikHasher::hash('3274010101900001');
    $user = User::factory()->create(['role' => UserRole::penerima, 'aktif' => true, 'password' => null]);
    \DB::table('recipient_links')->insert([
        'user_id' => $user->id, 'sso_sub' => null, 'nik_hash' => $nikHash,
        'linked_via' => 'manual', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    PinCredential::create(['nik_hash' => $nikHash, 'pin' => '222222', 'must_change' => $mustChange]);

    return $user;
}

it('blocks cek-status while must_change is set, then allows it after changing', function () {
    $user = penerimaMustChange(true);
    Sanctum::actingAs($user, ['penerima']);

    $this->getJson('/api/penerima/cek-status')->assertStatus(403);

    // pin/change is NOT under the penerima prefix, so it is reachable.
    $this->postJson('/api/auth/pin/change', ['old_pin' => '222222', 'new_pin' => '481902'])->assertOk();

    $this->getJson('/api/penerima/cek-status')->assertStatus(409); // 409 = "belum tertaut ke data" (no Individual seeded); NOT 403
});

it('does not block a penerima whose PIN is not temporary', function () {
    $user = penerimaMustChange(false);
    Sanctum::actingAs($user, ['penerima']);

    $this->getJson('/api/penerima/cek-status')->assertStatus(409); // reaches the controller, not 403
});
```

Note: cek-status returns 409 when the user has no matching `Individual` master row (only a link) — that proves the middleware let the request THROUGH (not 403). We assert "not blocked", not a 200.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Auth/PinMustChangeTest.php`
Expected: FAIL — `must_change` user reaches cek-status (409/200), not 403.

- [ ] **Step 3: Create the middleware**

```php
<?php // backend/app/Http/Middleware/EnsurePinChanged.php

namespace App\Http\Middleware;

use App\Models\PinCredential;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsurePinChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->mustChange($request->user()?->id)) {
            return response()->json([
                'message' => 'Ganti PIN sementara Anda terlebih dahulu di /api/auth/pin/change.',
            ], 403);
        }

        return $next($request);
    }

    private function mustChange(?int $userId): bool
    {
        if ($userId === null) {
            return false;
        }

        $link = DB::table('recipient_links')
            ->where('user_id', $userId)
            ->whereNotNull('verified_at')
            ->first();

        return $link !== null
            && PinCredential::where('nik_hash', $link->nik_hash)->value('must_change') === true;
    }
}
```

- [ ] **Step 4: Register the alias**

In `backend/bootstrap/app.php`, inside `$middleware->alias([...])`, add:

```php
            'pin.must-change' => \App\Http\Middleware\EnsurePinChanged::class,
```

- [ ] **Step 5: Apply to the penerima group**

In `backend/routes/api.php`, add `'pin.must-change'` to the `penerima` group middleware array:

```php
Route::middleware(['no-store', 'auth:sanctum', 'ability:penerima', 'role:penerima', 'pin.must-change'])
    ->prefix('penerima')
```

- [ ] **Step 6: Run tests + full suite + gates**

Run: `php artisan test tests/Feature/Auth/PinMustChangeTest.php tests/Feature/Architecture/BackendSizeLimitTest.php`
Then the whole suite: `php artisan test`
Expected: ALL PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Http/Middleware/EnsurePinChanged.php bootstrap/app.php routes/api.php tests/Feature/Auth/PinMustChangeTest.php
git commit -m "feat(pin): block penerima routes until temp PIN is changed"
```

---

### Task 6: Final verification + push

- [ ] **Step 1: Full suite green**

Run: `php artisan test`
Expected: all pass, including `BackendSizeLimitTest`, `OpenApiDocsTest`, `OpenApiContractTest`.

- [ ] **Step 2: Push the branch**

```bash
git push -u origin feat/pin-recovery
```

- [ ] **Step 3: Open a PR** (only if the user asks — outward-facing)

```bash
gh pr create --base main --head feat/pin-recovery --title "Staff-assisted PIN recovery (reset + change + must-change)" --body "Implements docs/superpowers/specs/2026-07-14-staff-assisted-pin-recovery-design.md"
```

## Notes for the implementer

- **Generic errors:** the reset "NIK not found" and the change "wrong old PIN" MUST look identical to a valid attempt from the outside (same status, no field revealing existence). Do not add debug detail.
- **Temp PIN is shown once** in the reset response and never again; it is hashed at rest via the model's `pin` cast. Do not add a "view temp PIN" endpoint.
- **`must_change` default false** means every existing credential and every SSO/bind/pin-set path is unaffected — this whole feature only activates after a staff reset.
