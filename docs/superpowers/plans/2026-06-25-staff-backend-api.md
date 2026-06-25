# Staff Backend API Implementation Plan (Plan 2)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the staff-facing REST API (Laravel 13) for the DinSos Bontang app — break-glass auth, role authorization, full-detail CRUD for households/individuals/programs/disbursements, user management, the import HTTP endpoints, a staff dashboard, and the audit viewer — all under TDD. This is the API layer the Vue staff admin (Plan 3) will consume.

**Architecture:** Adds an authenticated `/api/staff/*` + `/api/auth/*` surface on top of the Plan 1 backend. Sanctum token auth (break-glass, pre-SSO; SSO replaces it in Plan 4). A `role` middleware gates routes by UserRole (admin=full, operator=data+import, viewer=read-only). Staff-tier API Resources return decrypted PII to authorized staff. Every write goes through `AuditLogger`. Import endpoints wire the Plan 1 `StageImport`/`ImportCommitter` services over HTTP.

**Tech Stack:** PHP 8.4, Laravel 13, Laravel Sanctum, PostgreSQL, Pest + pest-plugin-laravel.

## Global Constraints

- **Builds on Plan 1 (committed):** data model, enums, `NikHasher`/`NameMasker`/`AuditLogger`, `AggregationService`, import services (`StageImport`, `ImportCommitter`, `ExcelImportAdapter`, `ImportValidator`, `CommitImportJob`), public endpoints. DO NOT recreate or break these. Verify a Plan 1 service's real signature before calling it.
- **Path convention:** all paths relative to `backend/`; run `composer`/`artisan`/`pest` from inside `backend/`.
- Laravel 13.x / PHP 8.4; PostgreSQL (`pgsql`, role `leavend`); tests on `dinsos_test` (phpunit.xml set; `DINSOS_PII_PEPPER=test-pepper`). All tests in **Pest** + `pest-plugin-laravel`; `uses(RefreshDatabase::class)` for DB tests; **synthetic data only**.
- **Auth:** staff routes require `auth:sanctum`; authorization via the `role` middleware (`role:admin`, `role:admin,operator`). Policy: **admin** = full incl. user mgmt; **operator** = data CRUD + import (no user mgmt); **viewer** = read-only. Public `/api/public/*` routes stay open — do not touch them.
- **Audit backbone:** EVERY staff write (create/update/delete, import upload/stage/commit) calls `App\Support\Audit\AuditLogger::record($action,$entity,$entityId,$before,$after)`. Never log passwords or raw plaintext beyond what the action needs.
- **Staff-tier PII:** staff resources MAY include decrypted `nik`/`no_kk`/`alamat` because they are only ever returned behind `auth:sanctum`. Never expose PII on unauthenticated routes. `StaffUserResource` never includes `password`/tokens.
- User-facing validation/error messages in **Bahasa Indonesia**; JSON error envelope `{message, errors}`.
- snake_case tables/columns; PascalCase classes; conventional commits; commit after each task.

---

### Task 1: Sanctum + break-glass auth + UserFactory + role middleware

**Files:**
- Create: `backend/app/Http/Controllers/Auth/AuthController.php`
- Create: `backend/app/Http/Middleware/EnsureRole.php`
- Create: `backend/database/factories/UserFactory.php`
- Modify: `backend/app/Models/User.php`
- Modify: `backend/routes/api.php`
- Modify: `backend/bootstrap/app.php`
- Modify: `backend/config/auth.php` (none — uses default; no change needed)
- Test: `backend/tests/Feature/Auth/AuthTest.php`
- Test: `backend/tests/Feature/Auth/EnsureRoleTest.php`

**Interfaces:**
- Consumes from Plan 1: `App\Models\User` (cols `nama`, `email`, `password` nullable, `role`->`App\Enums\UserRole`, `aktif` bool, `is_break_glass` bool); `App\Enums\UserRole{Admin='admin',Operator='operator',Viewer='viewer'}`; existing `routes/api.php` (public routes) and `bootstrap/app.php` (api routing wired).
- Produces for later tasks:
  - `App\Http\Controllers\Auth\AuthController { login(Request): JsonResponse; logout(Request): JsonResponse; me(Request): JsonResponse }`
  - `App\Http\Middleware\EnsureRole` registered as alias `role` (usage `role:admin`, `role:admin,operator`) — consumed by all Staff controllers in later tasks.
  - `App\Models\User` now uses `Laravel\Sanctum\HasApiTokens` + `Illuminate\Database\Eloquent\Factories\HasFactory`.
  - `Database\Factories\UserFactory` (default `role=UserRole::Admin`, `password=Hash::make('password')`, `is_break_glass=false`, `aktif=true`) — used by every later test.
  - Routes: `POST /api/auth/login`, `POST /api/auth/logout` (auth:sanctum), `GET /api/auth/me` (auth:sanctum).

---

- [ ] **Step 1: Install Sanctum via composer.**
  Run from repo root:
  ```bash
  composer require laravel/sanctum --working-dir=backend
  ```
  Expected output ends with something like `Generating optimized autoload files` and `laravel/sanctum` listed under installed packages. Verify:
  ```bash
  composer show laravel/sanctum --working-dir=backend | grep -E '^name|^versions'
  ```
  Expected: `name : laravel/sanctum` and a version line (e.g. `versions : * v4.x`).

- [ ] **Step 2: Publish the Sanctum migration.**
  Run from inside `backend/`:
  ```bash
  php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider"
  ```
  Expected output: `Publishing [sanctum-migrations] ...` (and possibly `[sanctum-config]`) with `DONE`. Confirm the migration exists:
  ```bash
  ls backend/database/migrations | grep personal_access_tokens
  ```
  Expected: a file like `2019_12_14_000001_create_personal_access_tokens_table.php`.

- [ ] **Step 3: Run the migration against the test DB and confirm the table.**
  Run from inside `backend/`:
  ```bash
  php artisan migrate --env=testing --force
  ```
  Expected: a line `... create_personal_access_tokens_table ... DONE`. The table `personal_access_tokens` now exists on `dinsos_test`.

- [ ] **Step 4: Write the failing UserFactory smoke test.**
  Create `backend/tests/Feature/Auth/AuthTest.php` with the factory + login happy-path tests (this drives the factory, the User trait changes, the controller, and the routes). It will fail first because `UserFactory`, `AuthController`, and the routes do not exist yet.
  ```php
  <?php

  use App\Enums\UserRole;
  use App\Models\User;
  use Illuminate\Foundation\Testing\RefreshDatabase;
  use Illuminate\Support\Facades\Hash;

  use function Pest\Laravel\getJson;
  use function Pest\Laravel\postJson;

  uses(RefreshDatabase::class);

  it('creates a user via the restored factory with sane defaults', function () {
      $user = User::factory()->create();

      expect($user->role)->toBe(UserRole::Admin)
          ->and($user->aktif)->toBeTrue()
          ->and($user->is_break_glass)->toBeFalse()
          ->and(Hash::check('password', $user->password))->toBeTrue();
  });

  it('logs in a break-glass user with correct credentials and returns a token', function () {
      $user = User::factory()->create([
          'email' => 'admin@dinsos.test',
          'password' => Hash::make('rahasia123'),
          'is_break_glass' => true,
          'aktif' => true,
      ]);

      $response = postJson('/api/auth/login', [
          'email' => 'admin@dinsos.test',
          'password' => 'rahasia123',
      ]);

      $response->assertOk()
          ->assertJsonStructure([
              'token',
              'user' => ['id', 'nama', 'email', 'role'],
          ])
          ->assertJsonPath('user.email', 'admin@dinsos.test')
          ->assertJsonPath('user.role', 'admin');

      expect($user->fresh()->tokens()->count())->toBe(1);
  });

  it('rejects login with a wrong password', function () {
      User::factory()->create([
          'email' => 'admin@dinsos.test',
          'password' => Hash::make('rahasia123'),
      ]);

      postJson('/api/auth/login', [
          'email' => 'admin@dinsos.test',
          'password' => 'salah-password',
      ])->assertStatus(422)
        ->assertJsonPath('message', 'Email atau kata sandi salah.');
  });

  it('rejects login for an inactive user even with correct credentials', function () {
      User::factory()->create([
          'email' => 'nonaktif@dinsos.test',
          'password' => Hash::make('rahasia123'),
          'aktif' => false,
      ]);

      postJson('/api/auth/login', [
          'email' => 'nonaktif@dinsos.test',
          'password' => 'rahasia123',
      ])->assertStatus(403)
        ->assertJsonPath('message', 'Akun Anda tidak aktif.');
  });

  it('validates required login fields with Bahasa messages', function () {
      postJson('/api/auth/login', [])
          ->assertStatus(422)
          ->assertJsonValidationErrors(['email', 'password']);
  });

  it('returns the current user from /api/auth/me with a valid token', function () {
      $user = User::factory()->create([
          'email' => 'me@dinsos.test',
          'password' => Hash::make('rahasia123'),
      ]);

      $token = $user->createToken('test')->plainTextToken;

      getJson('/api/auth/me', ['Authorization' => "Bearer {$token}"])
          ->assertOk()
          ->assertJsonPath('user.email', 'me@dinsos.test')
          ->assertJsonPath('user.role', 'admin');
  });

  it('rejects /api/auth/me without a token', function () {
      getJson('/api/auth/me')->assertStatus(401);
  });

  it('revokes the current token on logout', function () {
      $user = User::factory()->create([
          'email' => 'logout@dinsos.test',
          'password' => Hash::make('rahasia123'),
      ]);

      $token = $user->createToken('test')->plainTextToken;
      expect($user->fresh()->tokens()->count())->toBe(1);

      postJson('/api/auth/logout', [], ['Authorization' => "Bearer {$token}"])
          ->assertOk()
          ->assertJsonPath('message', 'Berhasil keluar.');

      expect($user->fresh()->tokens()->count())->toBe(0);
  });
  ```

- [ ] **Step 5: Run the auth test and watch it fail.**
  Run from inside `backend/`:
  ```bash
  ./vendor/bin/pest tests/Feature/Auth/AuthTest.php
  ```
  Expected failure: errors such as `Call to undefined method App\Models\User::factory()` (HasFactory not yet restored) and/or `Method Illuminate\Testing\TestResponse::assertOk` failing with 404 for `/api/auth/login` because routes/controller are missing.

- [ ] **Step 6: Restore `HasFactory` and add Sanctum's `HasApiTokens` to the User model.**
  Open `backend/app/Models/User.php` and ensure the imports and class `use` line read as below. Add the two import lines and the two traits to the existing `use` statement inside the class (keep any other existing traits/properties such as `Notifiable`, `$fillable`, `$casts`).
  ```php
  use Illuminate\Database\Eloquent\Factories\HasFactory;
  use Laravel\Sanctum\HasApiTokens;
  ```
  And inside the class body, the traits line:
  ```php
      use HasApiTokens, HasFactory, Notifiable;
  ```
  Ensure the model's `protected static string $factory = \Database\Factories\UserFactory::class;` is NOT needed (default resolution works because factory namespace matches). Confirm `email` and `password` and the relevant attributes are fillable; if `$fillable` is missing any of `nama, email, password, role, sso_sub, kelurahan_scope_id, is_break_glass, aktif`, add them so the factory/tests can mass-assign.

- [ ] **Step 7: Create the UserFactory.**
  Create `backend/database/factories/UserFactory.php`:
  ```php
  <?php

  namespace Database\Factories;

  use App\Enums\UserRole;
  use App\Models\User;
  use Illuminate\Database\Eloquent\Factories\Factory;
  use Illuminate\Support\Facades\Hash;

  /**
   * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
   */
  class UserFactory extends Factory
  {
      protected $model = User::class;

      public function definition(): array
      {
          return [
              'nama' => fake()->name(),
              'email' => fake()->unique()->safeEmail(),
              'password' => Hash::make('password'),
              'role' => UserRole::Admin,
              'sso_sub' => null,
              'kelurahan_scope_id' => null,
              'is_break_glass' => false,
              'aktif' => true,
          ];
      }

      public function operator(): static
      {
          return $this->state(fn () => ['role' => UserRole::Operator]);
      }

      public function viewer(): static
      {
          return $this->state(fn () => ['role' => UserRole::Viewer]);
      }

      public function inactive(): static
      {
          return $this->state(fn () => ['aktif' => false]);
      }
  }
  ```

- [ ] **Step 8: Create the AuthController.**
  Create `backend/app/Http/Controllers/Auth/AuthController.php`:
  ```php
  <?php

  namespace App\Http\Controllers\Auth;

  use App\Http\Controllers\Controller;
  use App\Models\User;
  use Illuminate\Http\JsonResponse;
  use Illuminate\Http\Request;
  use Illuminate\Support\Facades\Hash;
  use Illuminate\Validation\ValidationException;

  class AuthController extends Controller
  {
      public function login(Request $request): JsonResponse
      {
          $credentials = $request->validate([
              'email' => ['required', 'email'],
              'password' => ['required', 'string'],
          ], [
              'email.required' => 'Email wajib diisi.',
              'email.email' => 'Format email tidak valid.',
              'password.required' => 'Kata sandi wajib diisi.',
          ]);

          $user = User::where('email', $credentials['email'])->first();

          if (! $user || $user->password === null || ! Hash::check($credentials['password'], $user->password)) {
              throw ValidationException::withMessages([
                  'email' => ['Email atau kata sandi salah.'],
              ])->status(422);
          }

          if (! $user->aktif) {
              return response()->json([
                  'message' => 'Akun Anda tidak aktif.',
                  'errors' => ['email' => ['Akun Anda tidak aktif.']],
              ], 403);
          }

          $token = $user->createToken('staff-api')->plainTextToken;

          return response()->json([
              'token' => $token,
              'user' => [
                  'id' => $user->id,
                  'nama' => $user->nama,
                  'email' => $user->email,
                  'role' => $user->role->value,
                  'is_break_glass' => $user->is_break_glass,
                  'kelurahan_scope_id' => $user->kelurahan_scope_id,
              ],
          ]);
      }

      public function logout(Request $request): JsonResponse
      {
          $request->user()->currentAccessToken()->delete();

          return response()->json([
              'message' => 'Berhasil keluar.',
          ]);
      }

      public function me(Request $request): JsonResponse
      {
          $user = $request->user();

          return response()->json([
              'user' => [
                  'id' => $user->id,
                  'nama' => $user->nama,
                  'email' => $user->email,
                  'role' => $user->role->value,
                  'is_break_glass' => $user->is_break_glass,
                  'kelurahan_scope_id' => $user->kelurahan_scope_id,
              ],
          ]);
      }
  }
  ```
  Note: the 422 `ValidationException` produces the `{message, errors}` envelope automatically with `message` = the first error string `Email atau kata sandi salah.`.

- [ ] **Step 9: Add the auth routes to `routes/api.php`.**
  Append the auth routes WITHOUT touching the existing `/api/public/*` routes. Add these imports at the top (alongside existing imports) and the route block at the end of the file:
  ```php
  use App\Http\Controllers\Auth\AuthController;
  ```
  Route block (append):
  ```php
  Route::prefix('auth')->group(function () {
      Route::post('/login', [AuthController::class, 'login']);
      Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
      Route::get('/me', [AuthController::class, 'me'])->middleware('auth:sanctum');
  });
  ```

- [ ] **Step 10: Run the auth test and watch it pass.**
  Run from inside `backend/`:
  ```bash
  ./vendor/bin/pest tests/Feature/Auth/AuthTest.php
  ```
  Expected: all assertions green — `Tests: 8 passed`. If `currentAccessToken()` is null in any path, ensure the test sends the `Authorization: Bearer` header (it does) and that `HasApiTokens` is on the model.

- [ ] **Step 11: Write the failing EnsureRole middleware test.**
  Create `backend/tests/Feature/Auth/EnsureRoleTest.php`. It registers throwaway routes guarded by the `role` middleware and asserts allow/deny behavior. It fails first because the `role` alias and `EnsureRole` class do not exist.
  ```php
  <?php

  use App\Http\Middleware\EnsureRole;
  use App\Models\User;
  use Illuminate\Foundation\Testing\RefreshDatabase;
  use Illuminate\Support\Facades\Route;

  use function Pest\Laravel\actingAs;
  use function Pest\Laravel\getJson;

  uses(RefreshDatabase::class);

  beforeEach(function () {
      Route::middleware(['auth:sanctum', 'role:admin'])
          ->get('/_test/admin-only', fn () => response()->json(['ok' => true]));

      Route::middleware(['auth:sanctum', 'role:admin,operator'])
          ->get('/_test/admin-or-operator', fn () => response()->json(['ok' => true]));
  });

  it('registers the role alias pointing at EnsureRole', function () {
      $aliases = app('router')->getMiddleware();

      expect($aliases)->toHaveKey('role')
          ->and($aliases['role'])->toBe(EnsureRole::class);
  });

  it('allows an admin through an admin-only route', function () {
      actingAs(User::factory()->create(), 'sanctum');

      getJson('/_test/admin-only')->assertOk()->assertJsonPath('ok', true);
  });

  it('forbids an operator on an admin-only route', function () {
      actingAs(User::factory()->operator()->create(), 'sanctum');

      getJson('/_test/admin-only')
          ->assertStatus(403)
          ->assertJsonPath('message', 'Anda tidak memiliki akses untuk tindakan ini.');
  });

  it('allows operator on an admin-or-operator route', function () {
      actingAs(User::factory()->operator()->create(), 'sanctum');

      getJson('/_test/admin-or-operator')->assertOk();
  });

  it('forbids a viewer on an admin-or-operator route', function () {
      actingAs(User::factory()->viewer()->create(), 'sanctum');

      getJson('/_test/admin-or-operator')->assertStatus(403);
  });

  it('rejects an unauthenticated request before role check', function () {
      getJson('/_test/admin-only')->assertStatus(401);
  });
  ```

- [ ] **Step 12: Run the middleware test and watch it fail.**
  Run from inside `backend/`:
  ```bash
  ./vendor/bin/pest tests/Feature/Auth/EnsureRoleTest.php
  ```
  Expected failure: `Class "App\Http\Middleware\EnsureRole" not found` (test import) and/or the `role` alias assertion failing because it is not registered.

- [ ] **Step 13: Create the EnsureRole middleware.**
  Create `backend/app/Http/Middleware/EnsureRole.php`:
  ```php
  <?php

  namespace App\Http\Middleware;

  use Closure;
  use Illuminate\Http\Request;
  use Symfony\Component\HttpFoundation\Response;

  class EnsureRole
  {
      /**
       * @param  string  ...$roles  Allowed role values, e.g. 'admin', 'operator'.
       */
      public function handle(Request $request, Closure $next, string ...$roles): Response
      {
          $user = $request->user();

          if ($user === null) {
              return response()->json([
                  'message' => 'Tidak terautentikasi.',
                  'errors' => [],
              ], 401);
          }

          $currentRole = $user->role->value;

          if (! in_array($currentRole, $roles, true)) {
              return response()->json([
                  'message' => 'Anda tidak memiliki akses untuk tindakan ini.',
                  'errors' => [],
              ], 403);
          }

          return $next($request);
      }
  }
  ```

- [ ] **Step 14: Register the `role` alias in `bootstrap/app.php`.**
  In `backend/bootstrap/app.php`, inside the existing `->withMiddleware(function (Middleware $middleware) { ... })` closure, add the alias registration (keep existing api routing/config). Ensure the import `use App\Http\Middleware\EnsureRole;` is present at the top, then add:
  ```php
      $middleware->alias([
          'role' => \App\Http\Middleware\EnsureRole::class,
      ]);
  ```
  If a `$middleware->alias([...])` block already exists, add the `'role'` key into it rather than creating a second call.

- [ ] **Step 15: Run the middleware test and watch it pass.**
  Run from inside `backend/`:
  ```bash
  ./vendor/bin/pest tests/Feature/Auth/EnsureRoleTest.php
  ```
  Expected: `Tests: 6 passed`.

- [ ] **Step 16: Run the full suite to confirm no regressions (public routes intact).**
  Run from inside `backend/`:
  ```bash
  ./vendor/bin/pest
  ```
  Expected: all tests pass, including the pre-existing Plan 1 public-endpoint tests — confirming the appended auth routes and middleware alias did not disturb `/api/public/*`.

- [ ] **Step 17: Commit the task.**
  Run from inside `backend/`:
  ```bash
  git add -A && git commit -m "feat(auth): add Sanctum break-glass auth, UserFactory, and role middleware"
  ```
  Expected: a single commit containing the Sanctum install, migration, User model traits, `UserFactory`, `AuthController`, `EnsureRole`, route + middleware-alias wiring, and both Pest feature tests.

---

### Task 2: Role authorization matrix (EnsureRole) + protected route test

**Files:**
- Create: `backend/app/Http/Middleware/EnsureRole.php`
- Create: `backend/database/factories/UserFactory.php`
- Create: `backend/tests/Feature/Auth/RoleMatrixTest.php`
- Modify: `backend/app/Models/User.php` (restore `HasFactory`)
- Modify: `backend/bootstrap/app.php` (register `role` alias)
- Modify: `backend/routes/api.php` (add role-guarded probe routes under staff group)

**Interfaces:**
- Consumes from Plan 1: `App\Models\User` (cols: nama, email, password[nullable], role->UserRole, is_break_glass, aktif), `App\Enums\UserRole{Admin,Operator,Viewer}`.
- Consumes from Task 1: Sanctum installed; `App\Models\User` uses `HasApiTokens`; `auth:sanctum` guard wired.
- Produces for later tasks (Task 3+): `App\Http\Middleware\EnsureRole` registered as alias `role`, usable as `role:admin` and `role:admin,operator`. Signature: `EnsureRole::handle(Request $request, Closure $next, string ...$roles): Response` — returns 401 if unauthenticated, 403 (`{message}`) if role not in allow-list. `database\factories\UserFactory` with states `->admin()`, `->operator()`, `->viewer()`. This is the authorization contract every Staff CRUD task relies on.

**Policy (locked here):** admin = full access; operator = data CRUD + import (no user management); viewer = read-only. Enforced at the route layer: read routes require any authenticated staff (`auth:sanctum` only); data write routes require `role:admin,operator`; user-management routes require `role:admin`.

---

- [ ] **Step 1: Restore HasFactory on User model.**
  Edit `backend/app/Models/User.php`. Add the trait import and apply it so `User::factory()` works.
  Add the import near the other `use` statements at the top of the file:
  ```php
  use Illuminate\Database\Eloquent\Factories\HasFactory;
  ```
  Then update the class `use` line inside the class body. Locate the existing traits line (it currently uses `HasApiTokens, Notifiable` after Task 1) and make it include `HasFactory`:
  ```php
      use HasApiTokens, HasFactory, Notifiable;
  ```
  (If the project's User has a different trait list, append `HasFactory` to it — do not remove existing traits.)

- [ ] **Step 2: Create UserFactory with role states.**
  Create `backend/database/factories/UserFactory.php`:
  ```php
  <?php

  namespace Database\Factories;

  use App\Enums\UserRole;
  use App\Models\User;
  use Illuminate\Database\Eloquent\Factories\Factory;
  use Illuminate\Support\Facades\Hash;

  /**
   * @extends Factory<User>
   */
  class UserFactory extends Factory
  {
      protected $model = User::class;

      public function definition(): array
      {
          return [
              'nama' => fake()->name(),
              'email' => fake()->unique()->safeEmail(),
              'password' => Hash::make('password'),
              'role' => UserRole::Admin,
              'kelurahan_scope_id' => null,
              'sso_sub' => null,
              'is_break_glass' => false,
              'aktif' => true,
          ];
      }

      public function admin(): static
      {
          return $this->state(fn (array $attributes): array => [
              'role' => UserRole::Admin,
          ]);
      }

      public function operator(): static
      {
          return $this->state(fn (array $attributes): array => [
              'role' => UserRole::Operator,
          ]);
      }

      public function viewer(): static
      {
          return $this->state(fn (array $attributes): array => [
              'role' => UserRole::Viewer,
          ]);
      }
  }
  ```

- [ ] **Step 3: Write the failing role matrix test.**
  Create `backend/tests/Feature/Auth/RoleMatrixTest.php`. This drives the middleware, the factory states, and the probe routes. It asserts the full matrix: unauthenticated -> 401; viewer -> 200 read / 403 writes; operator -> 200 read + data write / 403 admin-only; admin -> 200 everywhere.
  ```php
  <?php

  use App\Models\User;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  use function Pest\Laravel\getJson;
  use function Pest\Laravel\postJson;

  uses(RefreshDatabase::class);

  // --- Unauthenticated ---

  it('returns 401 for unauthenticated access to a staff read route', function (): void {
      getJson('/api/staff/_probe/read')->assertStatus(401);
  });

  it('returns 401 for unauthenticated access to a staff data-write route', function (): void {
      postJson('/api/staff/_probe/data')->assertStatus(401);
  });

  it('returns 401 for unauthenticated access to a staff admin route', function (): void {
      postJson('/api/staff/_probe/admin')->assertStatus(401);
  });

  // --- Viewer: read-only ---

  it('allows viewer to hit the read route', function (): void {
      $viewer = User::factory()->viewer()->create();

      actingAs($viewer, 'sanctum')
          ->getJson('/api/staff/_probe/read')
          ->assertOk()
          ->assertJson(['ok' => true, 'scope' => 'read']);
  });

  it('forbids viewer from the data-write route', function (): void {
      $viewer = User::factory()->viewer()->create();

      actingAs($viewer, 'sanctum')
          ->postJson('/api/staff/_probe/data')
          ->assertStatus(403);
  });

  it('forbids viewer from the admin route', function (): void {
      $viewer = User::factory()->viewer()->create();

      actingAs($viewer, 'sanctum')
          ->postJson('/api/staff/_probe/admin')
          ->assertStatus(403);
  });

  // --- Operator: data + import, no user mgmt ---

  it('allows operator to hit the read route', function (): void {
      $operator = User::factory()->operator()->create();

      actingAs($operator, 'sanctum')
          ->getJson('/api/staff/_probe/read')
          ->assertOk()
          ->assertJson(['ok' => true, 'scope' => 'read']);
  });

  it('allows operator to hit the data-write route', function (): void {
      $operator = User::factory()->operator()->create();

      actingAs($operator, 'sanctum')
          ->postJson('/api/staff/_probe/data')
          ->assertOk()
          ->assertJson(['ok' => true, 'scope' => 'data']);
  });

  it('forbids operator from the admin route', function (): void {
      $operator = User::factory()->operator()->create();

      actingAs($operator, 'sanctum')
          ->postJson('/api/staff/_probe/admin')
          ->assertStatus(403);
  });

  // --- Admin: full access ---

  it('allows admin to hit the read route', function (): void {
      $admin = User::factory()->admin()->create();

      actingAs($admin, 'sanctum')
          ->getJson('/api/staff/_probe/read')
          ->assertOk()
          ->assertJson(['ok' => true, 'scope' => 'read']);
  });

  it('allows admin to hit the data-write route', function (): void {
      $admin = User::factory()->admin()->create();

      actingAs($admin, 'sanctum')
          ->postJson('/api/staff/_probe/data')
          ->assertOk()
          ->assertJson(['ok' => true, 'scope' => 'data']);
  });

  it('allows admin to hit the admin route', function (): void {
      $admin = User::factory()->admin()->create();

      actingAs($admin, 'sanctum')
          ->postJson('/api/staff/_probe/admin')
          ->assertOk()
          ->assertJson(['ok' => true, 'scope' => 'admin']);
  });

  it('returns a Bahasa Indonesia message when role is forbidden', function (): void {
      $viewer = User::factory()->viewer()->create();

      actingAs($viewer, 'sanctum')
          ->postJson('/api/staff/_probe/admin')
          ->assertStatus(403)
          ->assertJson(['message' => 'Anda tidak memiliki hak akses untuk tindakan ini.']);
  });
  ```

- [ ] **Step 4: Run the test and watch it fail.**
  From inside `backend/`:
  ```bash
  ./vendor/bin/pest tests/Feature/Auth/RoleMatrixTest.php
  ```
  Expected failure: the `role` middleware alias and probe routes do not exist yet, so requests hit a 404 (Laravel returns 404 for the unknown `/api/staff/_probe/*` URIs). Output shows failures like:
  ```
  FAILED  Tests\Feature\Auth\RoleMatrixTest > returns 401 for unauthenticated access to a staff read route
  Expected response status code [401] but received 404.
  ```
  (Several assertions fail with `404` instead of the expected `401/403/200`.) This confirms the routes/middleware are not yet wired.

- [ ] **Step 5: Create the EnsureRole middleware.**
  Create `backend/app/Http/Middleware/EnsureRole.php`:
  ```php
  <?php

  namespace App\Http\Middleware;

  use Closure;
  use Illuminate\Http\Request;
  use Symfony\Component\HttpFoundation\Response;

  class EnsureRole
  {
      /**
       * @param  Closure(Request): Response  $next
       */
      public function handle(Request $request, Closure $next, string ...$roles): Response
      {
          $user = $request->user();

          if ($user === null) {
              return response()->json([
                  'message' => 'Tidak terautentikasi.',
              ], 401);
          }

          $role = $user->role instanceof \BackedEnum
              ? $user->role->value
              : (string) $user->role;

          if (! in_array($role, $roles, true)) {
              return response()->json([
                  'message' => 'Anda tidak memiliki hak akses untuk tindakan ini.',
              ], 403);
          }

          return $next($request);
      }
  }
  ```

- [ ] **Step 6: Register the `role` middleware alias.**
  Edit `backend/bootstrap/app.php`. Inside the `->withMiddleware(function (Middleware $middleware) { ... })` closure, add the alias. Ensure the import `use App\Http\Middleware\EnsureRole;` is present at the top of the file, then add:
  ```php
      ->withMiddleware(function (Middleware $middleware): void {
          $middleware->alias([
              'role' => \App\Http\Middleware\EnsureRole::class,
          ]);
      })
  ```
  (If a `withMiddleware` closure already exists with other aliases, add the `'role' => ...` entry to the existing `$middleware->alias([...])` array instead of creating a second call.)

- [ ] **Step 7: Add the role-guarded probe routes.**
  Edit `backend/routes/api.php`. Append the staff probe group at the end of the file (do NOT touch existing `/api/public/*` routes). These probes encode the policy: read = any authenticated staff; data = `role:admin,operator`; admin = `role:admin`.
  ```php
  Route::prefix('staff')->middleware('auth:sanctum')->group(function (): void {
      // Read route: any authenticated staff (no role restriction).
      Route::get('/_probe/read', fn () => response()->json(['ok' => true, 'scope' => 'read']));

      // Data-write route: admin + operator (data CRUD + import).
      Route::post('/_probe/data', fn () => response()->json(['ok' => true, 'scope' => 'data']))
          ->middleware('role:admin,operator');

      // Admin-only route: user management tier.
      Route::post('/_probe/admin', fn () => response()->json(['ok' => true, 'scope' => 'admin']))
          ->middleware('role:admin');
  });
  ```
  Add `use Illuminate\Support\Facades\Route;` at the top only if it is not already imported.

- [ ] **Step 8: Run the test and watch it pass.**
  From inside `backend/`:
  ```bash
  ./vendor/bin/pest tests/Feature/Auth/RoleMatrixTest.php
  ```
  Expected output: all 13 assertions green, e.g.:
  ```
  PASS  Tests\Feature\Auth\RoleMatrixTest
  ✓ returns 401 for unauthenticated access to a staff read route
  ✓ returns 401 for unauthenticated access to a staff data-write route
  ✓ returns 401 for unauthenticated access to a staff admin route
  ✓ allows viewer to hit the read route
  ✓ forbids viewer from the data-write route
  ✓ forbids viewer from the admin route
  ✓ allows operator to hit the read route
  ✓ allows operator to hit the data-write route
  ✓ forbids operator from the admin route
  ✓ allows admin to hit the read route
  ✓ allows admin to hit the data-write route
  ✓ allows admin to hit the admin route
  ✓ returns a Bahasa Indonesia message when role is forbidden

  Tests:  13 passed
  ```

- [ ] **Step 9: Run the full suite to confirm no regressions.**
  From inside `backend/`:
  ```bash
  ./vendor/bin/pest
  ```
  Expected: the Plan 1 + Task 1 tests plus the new 13 assertions all pass (no failures, no errors). Confirms the new alias/routes did not break existing public or auth tests.

- [ ] **Step 10: Commit.**
  ```bash
  git add app/Http/Middleware/EnsureRole.php database/factories/UserFactory.php app/Models/User.php bootstrap/app.php routes/api.php tests/Feature/Auth/RoleMatrixTest.php
  git commit -m "feat(auth): add EnsureRole role middleware and lock authorization matrix

  Add 'role' middleware alias gating staff routes by UserRole (admin/operator/viewer).
  Restore HasFactory on User and add UserFactory with admin/operator/viewer states.
  Probe routes + feature test lock the policy: admin=full, operator=data+import, viewer=read-only."
  ```

---

### Task 3: Staff API Resources (full-detail, PII for authorized staff)

**Files:**
- Create: `backend/app/Http/Resources/Staff/StaffHouseholdResource.php`
- Create: `backend/app/Http/Resources/Staff/StaffIndividualResource.php`
- Create: `backend/app/Http/Resources/Staff/StaffDisabilityResource.php`
- Create: `backend/app/Http/Resources/Staff/StaffProgramResource.php`
- Create: `backend/app/Http/Resources/Staff/StaffDisbursementResource.php`
- Create: `backend/app/Http/Resources/Staff/StaffUserResource.php`
- Test: `backend/tests/Unit/Resources/StaffResourcesTest.php`

**Interfaces:**

Consumes from earlier tasks / Plan 1:
- `App\Models\{Household, Individual, Disability, BansosProgram, BansosDisbursement, User, Kelurahan}` (Eloquent models; `no_kk`/`alamat`/`nik` are decrypted on attribute access).
- `App\Enums\{DisabilityType, DisabilityLevel, BansosJenis, SumberDana, DisbursementStatus, UserRole}` (backed enums; access `->value`).
- `database/factories/UserFactory.php` (restored in Task 1). For this task, Household/Individual/Disability/Program/Disbursement are created via direct `::create([...])` since their factories are not part of the registry; `User` uses its factory.
- PostgreSQL test DB `dinsos_test` (configured in `phpunit.xml`), `DINSOS_PII_PEPPER=test-pepper`.

Produces for later tasks (Staff controllers, Tasks 4-11):
- `StaffHouseholdResource` — wraps a `Household`; emits `{id, no_kk, alamat, kelurahan:{id,nama}|null, desil, source_import_id, created_at, updated_at}` (decrypted PII).
- `StaffIndividualResource` — wraps an `Individual`; emits `{id, nik, nama, tgl_lahir, jenis_kelamin, hubungan_keluarga, is_difabel, household:{id,no_kk,kelurahan}|null, disabilities:[StaffDisabilityResource], source_import_id, created_at, updated_at}` (decrypted PII).
- `StaffDisabilityResource` — `{id, jenis, tingkat, keterangan}` (enum `->value`).
- `StaffProgramResource` — `{id, nama, jenis, sumber_dana, periode_mulai, aktif}`.
- `StaffDisbursementResource` — `{id, program:{id,nama}|null, individual_id, household_id, periode, nominal, status, tanggal_salur, metode}`.
- `StaffUserResource` — `{id, nama, email, role, kelurahan_scope_id, is_break_glass, aktif}` — NEVER `password`/tokens.
- NOTE: these resources INTENTIONALLY expose decrypted `nik`/`no_kk`/`alamat`. They MUST only ever be returned behind `auth:sanctum` (+ role) — enforced by the Staff controllers in later tasks and tested there. Do NOT wire any route to them in this task.

**Steps:**

- [ ] **Step 1: Write the failing test for all six Staff resources.**

  Create `backend/tests/Unit/Resources/StaffResourcesTest.php`:

```php
<?php

use App\Enums\BansosJenis;
use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use App\Enums\DisbursementStatus;
use App\Enums\SumberDana;
use App\Enums\UserRole;
use App\Http\Resources\Staff\StaffDisbursementResource;
use App\Http\Resources\Staff\StaffHouseholdResource;
use App\Http\Resources\Staff\StaffIndividualResource;
use App\Http\Resources\Staff\StaffProgramResource;
use App\Http\Resources\Staff\StaffUserResource;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Disability;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;

uses(RefreshDatabase::class);

function makeKelurahan(): Kelurahan
{
    $kec = Kecamatan::create(['nama' => 'Bontang Utara']);

    return Kelurahan::create(['kecamatan_id' => $kec->id, 'nama' => 'Guntung']);
}

function makeIndividualWithDisability(): Individual
{
    $kel = makeKelurahan();

    $household = Household::create([
        'no_kk' => '6474010101010001',
        'alamat' => 'Jl. Mawar No. 1',
        'kelurahan_id' => $kel->id,
        'desil' => 1,
        'source_import_id' => null,
    ]);

    $individual = Individual::create([
        'nik' => '6474010101010001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
        'jenis_kelamin' => 'L',
        'household_id' => $household->id,
        'hubungan_keluarga' => 'Kepala Keluarga',
        'is_difabel' => true,
        'source_import_id' => null,
    ]);

    Disability::create([
        'individual_id' => $individual->id,
        'jenis' => DisabilityType::Netra,
        'tingkat' => DisabilityLevel::Berat,
        'keterangan' => 'Tunanetra total',
    ]);

    return $individual->fresh(['household.kelurahan', 'disabilities']);
}

it('StaffHouseholdResource exposes decrypted no_kk, alamat and nested kelurahan', function () {
    $individual = makeIndividualWithDisability();
    $household = $individual->household;

    $data = (new StaffHouseholdResource($household))->toArray(Request::create('/'));

    expect($data['id'])->toBe($household->id)
        ->and($data['no_kk'])->toBe('6474010101010001')
        ->and($data['alamat'])->toBe('Jl. Mawar No. 1')
        ->and($data['desil'])->toBe(1)
        ->and($data['source_import_id'])->toBeNull()
        ->and($data['kelurahan'])->toMatchArray(['nama' => 'Guntung'])
        ->and($data['kelurahan']['id'])->toBe($household->kelurahan_id)
        ->and($data)->toHaveKeys(['created_at', 'updated_at']);
});

it('StaffIndividualResource exposes decrypted nik plus nested household and disabilities', function () {
    $individual = makeIndividualWithDisability();

    $data = (new StaffIndividualResource($individual))->toArray(Request::create('/'));

    expect($data['id'])->toBe($individual->id)
        ->and($data['nik'])->toBe('6474010101010001')
        ->and($data['nama'])->toBe('Budi Santoso')
        ->and($data['jenis_kelamin'])->toBe('L')
        ->and($data['hubungan_keluarga'])->toBe('Kepala Keluarga')
        ->and($data['is_difabel'])->toBeTrue()
        ->and($data['source_import_id'])->toBeNull()
        ->and($data['household'])->toMatchArray([
            'id' => $individual->household_id,
            'no_kk' => '6474010101010001',
            'kelurahan' => 'Guntung',
        ])
        ->and($data['disabilities'])->toHaveCount(1)
        ->and($data['disabilities'][0]->toArray(Request::create('/')))->toMatchArray([
            'jenis' => 'netra',
            'tingkat' => 'berat',
            'keterangan' => 'Tunanetra total',
        ])
        ->and($data)->toHaveKeys(['created_at', 'updated_at']);
});

it('StaffProgramResource emits enum values', function () {
    $program = BansosProgram::create([
        'nama' => 'PKH 2026',
        'jenis' => BansosJenis::Pkh,
        'sumber_dana' => SumberDana::Apbn,
        'periode_mulai' => '2026-01-01',
        'aktif' => true,
    ]);

    $data = (new StaffProgramResource($program))->toArray(Request::create('/'));

    expect($data)->toMatchArray([
        'id' => $program->id,
        'nama' => 'PKH 2026',
        'jenis' => 'pkh',
        'sumber_dana' => 'apbn',
        'aktif' => true,
    ])->and($data)->toHaveKey('periode_mulai');
});

it('StaffDisbursementResource emits nested program and status value', function () {
    $individual = makeIndividualWithDisability();

    $program = BansosProgram::create([
        'nama' => 'PKH 2026',
        'jenis' => BansosJenis::Pkh,
        'sumber_dana' => SumberDana::Apbn,
        'periode_mulai' => '2026-01-01',
        'aktif' => true,
    ]);

    $disbursement = BansosDisbursement::create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'household_id' => null,
        'periode' => '2026-01',
        'nominal' => 750000,
        'status' => DisbursementStatus::Disalurkan,
        'tanggal_salur' => '2026-01-15',
        'metode' => 'transfer',
        'source_import_id' => null,
    ])->fresh('program');

    $data = (new StaffDisbursementResource($disbursement))->toArray(Request::create('/'));

    expect($data)->toMatchArray([
        'id' => $disbursement->id,
        'individual_id' => $individual->id,
        'household_id' => null,
        'periode' => '2026-01',
        'nominal' => 750000,
        'status' => 'disalurkan',
        'metode' => 'transfer',
    ])
        ->and($data['program'])->toMatchArray(['id' => $program->id, 'nama' => 'PKH 2026'])
        ->and($data)->toHaveKey('tanggal_salur');
});

it('StaffUserResource exposes role value but NEVER password', function () {
    $user = User::factory()->create([
        'nama' => 'Admin Satu',
        'email' => 'admin.satu@dinsos.test',
        'role' => UserRole::Admin,
        'kelurahan_scope_id' => null,
        'is_break_glass' => false,
        'aktif' => true,
    ]);

    $data = (new StaffUserResource($user))->toArray(Request::create('/'));

    expect($data)->toMatchArray([
        'id' => $user->id,
        'nama' => 'Admin Satu',
        'email' => 'admin.satu@dinsos.test',
        'role' => 'admin',
        'kelurahan_scope_id' => null,
        'is_break_glass' => false,
        'aktif' => true,
    ])
        ->and($data)->not->toHaveKey('password')
        ->and($data)->not->toHaveKey('remember_token')
        ->and(json_encode($data))->not->toContain('password');
});
```

- [ ] **Step 2: Run the test and see it fail (classes do not exist yet).**

  Run from inside `backend/`:

```
./vendor/bin/pest tests/Unit/Resources/StaffResourcesTest.php
```

  Expected failure: an error/fatal because the resource classes cannot be found, e.g. `Error: Class "App\Http\Resources\Staff\StaffHouseholdResource" not found` — all 5 tests error (0 passed).

- [ ] **Step 3: Implement StaffDisabilityResource (leaf, used by Individual).**

  Create `backend/app/Http/Resources/Staff/StaffDisabilityResource.php`:

```php
<?php

namespace App\Http\Resources\Staff;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffDisabilityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'jenis' => $this->jenis->value,
            'tingkat' => $this->tingkat->value,
            'keterangan' => $this->keterangan,
        ];
    }
}
```

- [ ] **Step 4: Implement StaffHouseholdResource (decrypted no_kk/alamat + nested kelurahan).**

  Create `backend/app/Http/Resources/Staff/StaffHouseholdResource.php`:

```php
<?php

namespace App\Http\Resources\Staff;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffHouseholdResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'no_kk' => $this->no_kk,
            'alamat' => $this->alamat,
            'kelurahan' => $this->whenLoaded('kelurahan', fn () => [
                'id' => $this->kelurahan->id,
                'nama' => $this->kelurahan->nama,
            ], $this->kelurahan_id === null ? null : [
                'id' => $this->kelurahan_id,
                'nama' => optional($this->kelurahan)->nama,
            ]),
            'desil' => $this->desil,
            'source_import_id' => $this->source_import_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
```

- [ ] **Step 5: Implement StaffIndividualResource (decrypted nik + nested household + disabilities).**

  Create `backend/app/Http/Resources/Staff/StaffIndividualResource.php`:

```php
<?php

namespace App\Http\Resources\Staff;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffIndividualResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nik' => $this->nik,
            'nama' => $this->nama,
            'tgl_lahir' => $this->tgl_lahir,
            'jenis_kelamin' => $this->jenis_kelamin,
            'hubungan_keluarga' => $this->hubungan_keluarga,
            'is_difabel' => (bool) $this->is_difabel,
            'household' => $this->household === null ? null : [
                'id' => $this->household->id,
                'no_kk' => $this->household->no_kk,
                'kelurahan' => optional($this->household->kelurahan)->nama,
            ],
            'disabilities' => StaffDisabilityResource::collection($this->whenLoaded('disabilities')),
            'source_import_id' => $this->source_import_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
```

- [ ] **Step 6: Implement StaffProgramResource.**

  Create `backend/app/Http/Resources/Staff/StaffProgramResource.php`:

```php
<?php

namespace App\Http\Resources\Staff;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffProgramResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'jenis' => $this->jenis->value,
            'sumber_dana' => $this->sumber_dana->value,
            'periode_mulai' => $this->periode_mulai,
            'aktif' => (bool) $this->aktif,
        ];
    }
}
```

- [ ] **Step 7: Implement StaffDisbursementResource (nested program + status value).**

  Create `backend/app/Http/Resources/Staff/StaffDisbursementResource.php`:

```php
<?php

namespace App\Http\Resources\Staff;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffDisbursementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'program' => $this->program === null ? null : [
                'id' => $this->program->id,
                'nama' => $this->program->nama,
            ],
            'individual_id' => $this->individual_id,
            'household_id' => $this->household_id,
            'periode' => $this->periode,
            'nominal' => (int) $this->nominal,
            'status' => $this->status->value,
            'tanggal_salur' => $this->tanggal_salur,
            'metode' => $this->metode,
        ];
    }
}
```

- [ ] **Step 8: Implement StaffUserResource (no password/token ever).**

  Create `backend/app/Http/Resources/Staff/StaffUserResource.php`:

```php
<?php

namespace App\Http\Resources\Staff;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'email' => $this->email,
            'role' => $this->role->value,
            'kelurahan_scope_id' => $this->kelurahan_scope_id,
            'is_break_glass' => (bool) $this->is_break_glass,
            'aktif' => (bool) $this->aktif,
        ];
    }
}
```

- [ ] **Step 9: Run the test and see it pass.**

  Run from inside `backend/`:

```
./vendor/bin/pest tests/Unit/Resources/StaffResourcesTest.php
```

  Expected output: all 5 tests pass, e.g. `Tests: 5 passed` (green). No PII leak failures, no missing-key failures.

- [ ] **Step 10: Run the full suite to confirm no regressions.**

  Run from inside `backend/`:

```
./vendor/bin/pest
```

  Expected output: the entire suite is green (all prior Plan 1 + Task 1/2 tests plus the 5 new resource tests pass), e.g. `Tests: <N> passed`.

- [ ] **Step 11: Commit.**

  Run from inside `backend/`:

```
git add app/Http/Resources/Staff tests/Unit/Resources/StaffResourcesTest.php
git commit -m "feat(staff): add full-detail staff API resources with PII for authorized staff"
```

---

### Task 4: Wilayah reference read endpoints (kecamatan/kelurahan)

**Files:**
- Create: `backend/app/Http/Controllers/Staff/WilayahController.php`
- Create: `backend/database/seeders/BontangGeographySeeder.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/Staff/WilayahApiTest.php`

**Interfaces:**
- Consumes from Plan 1: `App\Models\Kecamatan` (cols: `nama`; `hasMany kelurahans`), `App\Models\Kelurahan` (cols: `kecamatan_id`, `nama`; `belongsTo kecamatan`).
- Consumes from Task 1: Sanctum installed, `auth:sanctum` guard, staff route group `prefix('staff')->middleware(['auth:sanctum'])`.
- Consumes from Task 2: `App\Models\User` has `HasFactory` + `database/factories/UserFactory.php`.
- Produces for later tasks: `App\Http\Controllers\Staff\WilayahController { index(Request): JsonResponse; kelurahan(Request): JsonResponse }`. Routes `GET /api/staff/kecamatan`, `GET /api/staff/kelurahan?kecamatan_id=`. `BontangGeographySeeder` (3 kecamatan, 15 kelurahan) reusable by other test/seed flows.

**Steps:**

- [ ] **Step 1: Write the geography seeder (fixture for tests).**
  Create `backend/database/seeders/BontangGeographySeeder.php`:
  ```php
  <?php

  namespace Database\Seeders;

  use App\Models\Kecamatan;
  use App\Models\Kelurahan;
  use Illuminate\Database\Seeder;

  class BontangGeographySeeder extends Seeder
  {
      public function run(): void
      {
          $data = [
              'Bontang Utara' => ['Api-Api', 'Bontang Kuala', 'Gunung Elai', 'Loktuan', 'Guntung'],
              'Bontang Selatan' => ['Berbas Pantai', 'Berbas Tengah', 'Tanjung Laut', 'Tanjung Laut Indah', 'Satimpo', 'Bontang Lestari'],
              'Bontang Barat' => ['Belimbing', 'Kanaan', 'Telihan', 'Gunung Telihan'],
          ];

          foreach ($data as $namaKecamatan => $kelurahans) {
              $kecamatan = Kecamatan::create(['nama' => $namaKecamatan]);
              foreach ($kelurahans as $namaKelurahan) {
                  Kelurahan::create([
                      'kecamatan_id' => $kecamatan->id,
                      'nama' => $namaKelurahan,
                  ]);
              }
          }
      }
  }
  ```
  (5 + 6 + 4 = 15 kelurahan across 3 kecamatan.)

- [ ] **Step 2: Write the failing feature test.**
  Create `backend/tests/Feature/Staff/WilayahApiTest.php`:
  ```php
  <?php

  use App\Models\Kecamatan;
  use App\Models\User;
  use Database\Seeders\BontangGeographySeeder;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  use function Pest\Laravel\getJson;

  uses(RefreshDatabase::class);

  beforeEach(function () {
      $this->seed(BontangGeographySeeder::class);
  });

  it('rejects unauthenticated access to kecamatan list', function () {
      getJson('/api/staff/kecamatan')
          ->assertUnauthorized();
  });

  it('rejects unauthenticated access to kelurahan list', function () {
      getJson('/api/staff/kelurahan')
          ->assertUnauthorized();
  });

  it('returns seeded kecamatan with nested kelurahans for authenticated staff', function () {
      $user = User::factory()->create();
      $token = $user->createToken('test')->plainTextToken;

      $response = getJson('/api/staff/kecamatan', [
          'Authorization' => "Bearer {$token}",
      ]);

      $response->assertOk()
          ->assertJsonCount(3, 'data')
          ->assertJsonStructure([
              'data' => [
                  ['id', 'nama', 'kelurahans' => [['id', 'nama', 'kecamatan_id']]],
              ],
          ]);

      $totalKelurahan = collect($response->json('data'))
          ->sum(fn ($k) => count($k['kelurahans']));
      expect($totalKelurahan)->toBe(15);
  });

  it('returns all 15 kelurahan for authenticated staff', function () {
      $user = User::factory()->create();
      $token = $user->createToken('test')->plainTextToken;

      getJson('/api/staff/kelurahan', [
          'Authorization' => "Bearer {$token}",
      ])
          ->assertOk()
          ->assertJsonCount(15, 'data')
          ->assertJsonStructure([
              'data' => [['id', 'nama', 'kecamatan_id']],
          ]);
  });

  it('narrows kelurahan list by kecamatan_id filter', function () {
      $user = User::factory()->create();
      $token = $user->createToken('test')->plainTextToken;

      $utara = Kecamatan::where('nama', 'Bontang Utara')->firstOrFail();

      $response = getJson("/api/staff/kelurahan?kecamatan_id={$utara->id}", [
          'Authorization' => "Bearer {$token}",
      ]);

      $response->assertOk()
          ->assertJsonCount(5, 'data');

      collect($response->json('data'))->each(
          fn ($k) => expect($k['kecamatan_id'])->toBe($utara->id)
      );
  });
  ```

- [ ] **Step 3: Run the test and see it fail (no route/controller yet).**
  Run from inside `backend/`:
  ```
  ./vendor/bin/pest tests/Feature/Staff/WilayahApiTest.php
  ```
  Expected: all 5 tests FAIL. Auth tests fail because `GET /api/staff/kecamatan` is undefined (404 returned, `assertUnauthorized` expects 401); authenticated tests fail with `Expected response status code [200] but received 404. The route api/staff/kecamatan could not be found.`

- [ ] **Step 4: Create the WilayahController (minimal implementation).**
  Create `backend/app/Http/Controllers/Staff/WilayahController.php`:
  ```php
  <?php

  namespace App\Http\Controllers\Staff;

  use App\Http\Controllers\Controller;
  use App\Models\Kecamatan;
  use App\Models\Kelurahan;
  use Illuminate\Http\JsonResponse;
  use Illuminate\Http\Request;

  class WilayahController extends Controller
  {
      public function index(Request $request): JsonResponse
      {
          $kecamatan = Kecamatan::query()
              ->with(['kelurahans' => fn ($q) => $q->orderBy('nama')])
              ->orderBy('nama')
              ->get()
              ->map(fn (Kecamatan $k) => [
                  'id' => $k->id,
                  'nama' => $k->nama,
                  'kelurahans' => $k->kelurahans->map(fn (Kelurahan $kel) => [
                      'id' => $kel->id,
                      'nama' => $kel->nama,
                      'kecamatan_id' => $kel->kecamatan_id,
                  ])->values(),
              ]);

          return response()->json(['data' => $kecamatan]);
      }

      public function kelurahan(Request $request): JsonResponse
      {
          $validated = $request->validate([
              'kecamatan_id' => ['nullable', 'integer', 'exists:kecamatans,id'],
          ], [
              'kecamatan_id.integer' => 'Kecamatan tidak valid.',
              'kecamatan_id.exists' => 'Kecamatan tidak ditemukan.',
          ]);

          $kelurahan = Kelurahan::query()
              ->when(
                  isset($validated['kecamatan_id']),
                  fn ($q) => $q->where('kecamatan_id', $validated['kecamatan_id'])
              )
              ->orderBy('nama')
              ->get()
              ->map(fn (Kelurahan $kel) => [
                  'id' => $kel->id,
                  'nama' => $kel->nama,
                  'kecamatan_id' => $kel->kecamatan_id,
              ]);

          return response()->json(['data' => $kelurahan]);
      }
  }
  ```
  (Note: `exists:kecamatans,id` — confirm the table name is `kecamatans` per Plan 1; adjust to the actual table name if it differs.)

- [ ] **Step 5: Register the routes inside the existing staff group.**
  In `backend/routes/api.php`, add the import and routes. Add near the other `use` statements:
  ```php
  use App\Http\Controllers\Staff\WilayahController;
  ```
  Then, inside the existing staff group `Route::prefix('staff')->middleware(['auth:sanctum'])->group(function () { ... });`, add (read routes, any authenticated role — no `role` middleware):
  ```php
      Route::get('/kecamatan', [WilayahController::class, 'index']);
      Route::get('/kelurahan', [WilayahController::class, 'kelurahan']);
  ```

- [ ] **Step 6: Run the test and see it pass.**
  Run from inside `backend/`:
  ```
  ./vendor/bin/pest tests/Feature/Staff/WilayahApiTest.php
  ```
  Expected: `Tests: 5 passed`. All assertions green (401 on unauthenticated, 3 kecamatan / 15 nested kelurahan, 15 flat kelurahan, 5 filtered for Bontang Utara).

- [ ] **Step 7: Run the full staff suite to confirm no regression.**
  Run from inside `backend/`:
  ```
  ./vendor/bin/pest tests/Feature/Staff
  ```
  Expected: all prior Task 1-3 tests plus the 5 new Wilayah tests pass (`Tests: N passed`, no failures).

- [ ] **Step 8: Commit.**
  Run from inside `backend/`:
  ```
  git add app/Http/Controllers/Staff/WilayahController.php database/seeders/BontangGeographySeeder.php routes/api.php tests/Feature/Staff/WilayahApiTest.php
  git commit -m "feat(staff): add wilayah reference read endpoints for kecamatan and kelurahan"
  ```

---

### Task 5: Households CRUD (Staff\HouseholdController)

**Files:**
- Create: `backend/app/Http/Controllers/Staff/HouseholdController.php`
- Create: `backend/app/Http/Requests/Staff/StoreHouseholdRequest.php`
- Create: `backend/app/Http/Requests/Staff/UpdateHouseholdRequest.php`
- Create: `backend/app/Http/Resources/Staff/StaffHouseholdResource.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/Staff/HouseholdControllerTest.php`

**Interfaces:**
- Consumes from Plan 1: `App\Models\Household` (encrypted `no_kk`/`alamat`, `no_kk_hash` set via saving hook, cols `kelurahan_id`, `desil`, `source_import_id`; `belongsTo kelurahan`, `hasMany individuals`), `App\Models\Kelurahan`, `App\Support\Audit\AuditLogger::record(string $action, string $entity, ?int $entityId, array $before, array $after): AuditLog`.
- Consumes from Task 1 (Sanctum) + Task 2 (`auth:sanctum`) + Task 3 (`EnsureRole` middleware alias `role`) + Task 4 (`database/factories/UserFactory.php`, `HasFactory` on `User`).
- Produces for later tasks: `App\Http\Resources\Staff\StaffHouseholdResource` (staff-tier shape incl. decrypted PII), staff route names `staff.households.*`, `App\Http\Controllers\Staff\HouseholdController`.

- [ ] **Step 1: Write the failing feature test for Households CRUD.**
  Create `backend/tests/Feature/Staff/HouseholdControllerTest.php`:
  ```php
  <?php

  use App\Enums\UserRole;
  use App\Models\AuditLog;
  use App\Models\Household;
  use App\Models\Kelurahan;
  use App\Models\User;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  use function Pest\Laravel\actingAs;
  use function Pest\Laravel\deleteJson;
  use function Pest\Laravel\getJson;
  use function Pest\Laravel\postJson;
  use function Pest\Laravel\putJson;

  uses(RefreshDatabase::class);

  function makeKelurahan(): Kelurahan
  {
      $kecamatan = \App\Models\Kecamatan::create(['nama' => 'Bontang Utara']);

      return Kelurahan::create([
          'kecamatan_id' => $kecamatan->id,
          'nama' => 'Bontang Baru',
      ]);
  }

  it('lets an operator create a household and writes an audit row with encrypted no_kk', function () {
      $operator = User::factory()->create(['role' => UserRole::Operator]);
      $kelurahan = makeKelurahan();

      $payload = [
          'no_kk' => '6474010101010001',
          'alamat' => 'Jl. Mawar No. 1',
          'kelurahan_id' => $kelurahan->id,
          'desil' => 3,
      ];

      $response = actingAs($operator, 'sanctum')
          ->postJson('/api/staff/households', $payload);

      $response->assertCreated()
          ->assertJsonPath('data.no_kk', '6474010101010001')
          ->assertJsonPath('data.alamat', 'Jl. Mawar No. 1')
          ->assertJsonPath('data.desil', 3)
          ->assertJsonPath('data.kelurahan_id', $kelurahan->id);

      $id = $response->json('data.id');

      $household = Household::findOrFail($id);
      expect($household->no_kk)->toBe('6474010101010001');
      expect($household->no_kk_hash)->not->toBeNull();

      // Encrypted at rest: raw column is not the plaintext.
      $raw = \DB::table('households')->where('id', $id)->value('no_kk');
      expect($raw)->not->toBe('6474010101010001');

      $audit = AuditLog::where('action', 'household.create')
          ->where('entity', 'households')
          ->where('entity_id', $id)
          ->first();
      expect($audit)->not->toBeNull();
  });

  it('lists households paginated and filters by kelurahan_id', function () {
      $viewer = User::factory()->create(['role' => UserRole::Viewer]);
      $kelA = makeKelurahan();
      $kelB = makeKelurahan();

      Household::create(['no_kk' => '6474010101010002', 'alamat' => 'A', 'kelurahan_id' => $kelA->id, 'desil' => 1]);
      Household::create(['no_kk' => '6474010101010003', 'alamat' => 'B', 'kelurahan_id' => $kelB->id, 'desil' => 2]);

      actingAs($viewer, 'sanctum')
          ->getJson('/api/staff/households')
          ->assertOk()
          ->assertJsonCount(2, 'data')
          ->assertJsonStructure(['data', 'links', 'meta']);

      actingAs($viewer, 'sanctum')
          ->getJson('/api/staff/households?kelurahan_id=' . $kelA->id)
          ->assertOk()
          ->assertJsonCount(1, 'data')
          ->assertJsonPath('data.0.kelurahan_id', $kelA->id);
  });

  it('shows a single household with decrypted PII for staff', function () {
      $viewer = User::factory()->create(['role' => UserRole::Viewer]);
      $kelurahan = makeKelurahan();
      $household = Household::create([
          'no_kk' => '6474010101010004',
          'alamat' => 'Jl. Melati',
          'kelurahan_id' => $kelurahan->id,
          'desil' => 5,
      ]);

      actingAs($viewer, 'sanctum')
          ->getJson('/api/staff/households/' . $household->id)
          ->assertOk()
          ->assertJsonPath('data.no_kk', '6474010101010004')
          ->assertJsonPath('data.alamat', 'Jl. Melati');
  });

  it('lets an operator update a household desil and writes an audit row', function () {
      $operator = User::factory()->create(['role' => UserRole::Operator]);
      $kelurahan = makeKelurahan();
      $household = Household::create([
          'no_kk' => '6474010101010005',
          'alamat' => 'Jl. Anggrek',
          'kelurahan_id' => $kelurahan->id,
          'desil' => 4,
      ]);

      actingAs($operator, 'sanctum')
          ->putJson('/api/staff/households/' . $household->id, [
              'no_kk' => '6474010101010005',
              'alamat' => 'Jl. Anggrek',
              'kelurahan_id' => $kelurahan->id,
              'desil' => 8,
          ])
          ->assertOk()
          ->assertJsonPath('data.desil', 8);

      expect(Household::find($household->id)->desil)->toBe(8);
      expect(AuditLog::where('action', 'household.update')->where('entity_id', $household->id)->exists())->toBeTrue();
  });

  it('forbids a viewer from creating a household', function () {
      $viewer = User::factory()->create(['role' => UserRole::Viewer]);
      $kelurahan = makeKelurahan();

      actingAs($viewer, 'sanctum')
          ->postJson('/api/staff/households', [
              'no_kk' => '6474010101010006',
              'alamat' => 'Jl. Kenanga',
              'kelurahan_id' => $kelurahan->id,
              'desil' => 2,
          ])
          ->assertForbidden();
  });

  it('validates payload with Bahasa Indonesia messages', function () {
      $operator = User::factory()->create(['role' => UserRole::Operator]);

      actingAs($operator, 'sanctum')
          ->postJson('/api/staff/households', [
              'no_kk' => '123',
              'desil' => 99,
          ])
          ->assertStatus(422)
          ->assertJsonPath('errors.no_kk.0', 'No. KK harus terdiri dari 16 digit angka.')
          ->assertJsonPath('errors.alamat.0', 'Alamat wajib diisi.')
          ->assertJsonPath('errors.kelurahan_id.0', 'Kelurahan wajib dipilih.')
          ->assertJsonPath('errors.desil.0', 'Desil harus bernilai antara 1 sampai 10.');
  });

  it('lets an admin delete a household and writes an audit row', function () {
      $admin = User::factory()->create(['role' => UserRole::Admin]);
      $kelurahan = makeKelurahan();
      $household = Household::create([
          'no_kk' => '6474010101010007',
          'alamat' => 'Jl. Dahlia',
          'kelurahan_id' => $kelurahan->id,
          'desil' => 6,
      ]);

      actingAs($admin, 'sanctum')
          ->deleteJson('/api/staff/households/' . $household->id)
          ->assertNoContent();

      expect(Household::find($household->id))->toBeNull();
      expect(AuditLog::where('action', 'household.delete')->where('entity_id', $household->id)->exists())->toBeTrue();
  });

  it('rejects unauthenticated access', function () {
      getJson('/api/staff/households')->assertUnauthorized();
  });
  ```

- [ ] **Step 2: Run the test and confirm it fails (no route/controller yet).**
  Run from inside `backend/`:
  ```
  ./vendor/bin/pest tests/Feature/Staff/HouseholdControllerTest.php
  ```
  Expected failure: the suite fails because the route `/api/staff/households` is undefined and `App\Http\Controllers\Staff\HouseholdController` does not exist. Assertions like `assertCreated()` fail with received status `404` (Not Found), e.g. `Expected response status code [201] but received 404.`

- [ ] **Step 3: Create the StaffHouseholdResource (staff-tier, decrypted PII).**
  Create `backend/app/Http/Resources/Staff/StaffHouseholdResource.php`:
  ```php
  <?php

  namespace App\Http\Resources\Staff;

  use Illuminate\Http\Request;
  use Illuminate\Http\Resources\Json\JsonResource;

  /**
   * @mixin \App\Models\Household
   */
  class StaffHouseholdResource extends JsonResource
  {
      public function toArray(Request $request): array
      {
          return [
              'id' => $this->id,
              'no_kk' => $this->no_kk,
              'alamat' => $this->alamat,
              'kelurahan_id' => $this->kelurahan_id,
              'desil' => $this->desil,
              'source_import_id' => $this->source_import_id,
              'kelurahan' => $this->whenLoaded('kelurahan', fn () => [
                  'id' => $this->kelurahan->id,
                  'nama' => $this->kelurahan->nama,
              ]),
              'created_at' => $this->created_at?->toIso8601String(),
              'updated_at' => $this->updated_at?->toIso8601String(),
          ];
      }
  }
  ```

- [ ] **Step 4: Create the StoreHouseholdRequest with Bahasa validation messages.**
  Create `backend/app/Http/Requests/Staff/StoreHouseholdRequest.php`:
  ```php
  <?php

  namespace App\Http\Requests\Staff;

  use Illuminate\Foundation\Http\FormRequest;

  class StoreHouseholdRequest extends FormRequest
  {
      public function authorize(): bool
      {
          return true;
      }

      public function rules(): array
      {
          return [
              'no_kk' => ['required', 'string', 'regex:/^\d{16}$/'],
              'alamat' => ['required', 'string', 'max:500'],
              'kelurahan_id' => ['required', 'integer', 'exists:kelurahans,id'],
              'desil' => ['required', 'integer', 'between:1,10'],
          ];
      }

      public function messages(): array
      {
          return [
              'no_kk.required' => 'No. KK wajib diisi.',
              'no_kk.regex' => 'No. KK harus terdiri dari 16 digit angka.',
              'alamat.required' => 'Alamat wajib diisi.',
              'alamat.max' => 'Alamat maksimal 500 karakter.',
              'kelurahan_id.required' => 'Kelurahan wajib dipilih.',
              'kelurahan_id.exists' => 'Kelurahan yang dipilih tidak valid.',
              'desil.required' => 'Desil wajib diisi.',
              'desil.between' => 'Desil harus bernilai antara 1 sampai 10.',
          ];
      }
  }
  ```

- [ ] **Step 5: Create the UpdateHouseholdRequest with Bahasa validation messages.**
  Create `backend/app/Http/Requests/Staff/UpdateHouseholdRequest.php`:
  ```php
  <?php

  namespace App\Http\Requests\Staff;

  use Illuminate\Foundation\Http\FormRequest;

  class UpdateHouseholdRequest extends FormRequest
  {
      public function authorize(): bool
      {
          return true;
      }

      public function rules(): array
      {
          return [
              'no_kk' => ['required', 'string', 'regex:/^\d{16}$/'],
              'alamat' => ['required', 'string', 'max:500'],
              'kelurahan_id' => ['required', 'integer', 'exists:kelurahans,id'],
              'desil' => ['required', 'integer', 'between:1,10'],
          ];
      }

      public function messages(): array
      {
          return [
              'no_kk.required' => 'No. KK wajib diisi.',
              'no_kk.regex' => 'No. KK harus terdiri dari 16 digit angka.',
              'alamat.required' => 'Alamat wajib diisi.',
              'alamat.max' => 'Alamat maksimal 500 karakter.',
              'kelurahan_id.required' => 'Kelurahan wajib dipilih.',
              'kelurahan_id.exists' => 'Kelurahan yang dipilih tidak valid.',
              'desil.required' => 'Desil wajib diisi.',
              'desil.between' => 'Desil harus bernilai antara 1 sampai 10.',
          ];
      }
  }
  ```

- [ ] **Step 6: Create the HouseholdController.**
  Create `backend/app/Http/Controllers/Staff/HouseholdController.php`:
  ```php
  <?php

  namespace App\Http\Controllers\Staff;

  use App\Http\Controllers\Controller;
  use App\Http\Requests\Staff\StoreHouseholdRequest;
  use App\Http\Requests\Staff\UpdateHouseholdRequest;
  use App\Http\Resources\Staff\StaffHouseholdResource;
  use App\Models\Household;
  use App\Support\Audit\AuditLogger;
  use Illuminate\Http\JsonResponse;
  use Illuminate\Http\Request;
  use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

  class HouseholdController extends Controller
  {
      public function index(Request $request): AnonymousResourceCollection
      {
          $query = Household::query()->with('kelurahan');

          if ($request->filled('kelurahan_id')) {
              $query->where('kelurahan_id', (int) $request->query('kelurahan_id'));
          }

          if ($request->filled('desil')) {
              $query->where('desil', (int) $request->query('desil'));
          }

          $households = $query->orderByDesc('id')->paginate(
              perPage: (int) $request->integer('per_page', 15)
          );

          return StaffHouseholdResource::collection($households);
      }

      public function show(Household $household): StaffHouseholdResource
      {
          $household->load('kelurahan');

          return new StaffHouseholdResource($household);
      }

      public function store(StoreHouseholdRequest $request): JsonResponse
      {
          $household = new Household();
          $household->no_kk = $request->validated('no_kk');
          $household->alamat = $request->validated('alamat');
          $household->kelurahan_id = $request->validated('kelurahan_id');
          $household->desil = $request->validated('desil');
          $household->save();

          AuditLogger::record(
              'household.create',
              'households',
              $household->id,
              [],
              [
                  'no_kk' => $household->no_kk,
                  'alamat' => $household->alamat,
                  'kelurahan_id' => $household->kelurahan_id,
                  'desil' => $household->desil,
              ],
          );

          $household->load('kelurahan');

          return (new StaffHouseholdResource($household))
              ->response()
              ->setStatusCode(201);
      }

      public function update(UpdateHouseholdRequest $request, Household $household): StaffHouseholdResource
      {
          $before = [
              'no_kk' => $household->no_kk,
              'alamat' => $household->alamat,
              'kelurahan_id' => $household->kelurahan_id,
              'desil' => $household->desil,
          ];

          $household->no_kk = $request->validated('no_kk');
          $household->alamat = $request->validated('alamat');
          $household->kelurahan_id = $request->validated('kelurahan_id');
          $household->desil = $request->validated('desil');
          $household->save();

          AuditLogger::record(
              'household.update',
              'households',
              $household->id,
              $before,
              [
                  'no_kk' => $household->no_kk,
                  'alamat' => $household->alamat,
                  'kelurahan_id' => $household->kelurahan_id,
                  'desil' => $household->desil,
              ],
          );

          $household->load('kelurahan');

          return new StaffHouseholdResource($household);
      }

      public function destroy(Household $household): JsonResponse
      {
          $before = [
              'no_kk' => $household->no_kk,
              'alamat' => $household->alamat,
              'kelurahan_id' => $household->kelurahan_id,
              'desil' => $household->desil,
          ];

          $id = $household->id;
          $household->delete();

          AuditLogger::record(
              'household.delete',
              'households',
              $id,
              $before,
              [],
          );

          return response()->json(null, 204);
      }
  }
  ```

- [ ] **Step 7: Register the staff Households routes in `routes/api.php`.**
  Append the following block to `backend/routes/api.php` (do NOT remove the existing public routes or imports):
  ```php
  use App\Http\Controllers\Staff\HouseholdController;
  use Illuminate\Support\Facades\Route;

  Route::prefix('staff')
      ->middleware(['auth:sanctum'])
      ->name('staff.')
      ->group(function () {
          // Read: any authenticated staff role.
          Route::get('households', [HouseholdController::class, 'index'])->name('households.index');
          Route::get('households/{household}', [HouseholdController::class, 'show'])->name('households.show');

          // Write: admin or operator only.
          Route::middleware('role:admin,operator')->group(function () {
              Route::post('households', [HouseholdController::class, 'store'])->name('households.store');
              Route::put('households/{household}', [HouseholdController::class, 'update'])->name('households.update');
              Route::delete('households/{household}', [HouseholdController::class, 'destroy'])->name('households.destroy');
          });
      });
  ```
  Note: if a top-level `use Illuminate\Support\Facades\Route;` already exists in the file, do not duplicate it — keep only the `HouseholdController` import.

- [ ] **Step 8: Run the test and confirm it passes.**
  Run from inside `backend/`:
  ```
  ./vendor/bin/pest tests/Feature/Staff/HouseholdControllerTest.php
  ```
  Expected output: all examples pass, e.g. `PASS  Tests\Feature\Staff\HouseholdControllerTest` with `Tests: 8 passed`.

- [ ] **Step 9: Run the full suite to confirm no regressions.**
  Run from inside `backend/`:
  ```
  ./vendor/bin/pest
  ```
  Expected output: the whole suite is green (`OK` / `Tests: N passed`), including Plan 1 public-endpoint and earlier Plan 2 tests.

- [ ] **Step 10: Commit the work.**
  Run from inside `backend/`:
  ```
  git add app/Http/Controllers/Staff/HouseholdController.php app/Http/Requests/Staff/StoreHouseholdRequest.php app/Http/Requests/Staff/UpdateHouseholdRequest.php app/Http/Resources/Staff/StaffHouseholdResource.php routes/api.php tests/Feature/Staff/HouseholdControllerTest.php
  git commit -m "feat(staff): add households CRUD endpoints with audit logging and role authorization"
  ```

---

### Task 6: Individuals CRUD + nested disabilities (Staff\IndividualController)

**Files:**
- Modify: `backend/routes/api.php` (add Individual routes inside the existing `staff` group)
- Create: `backend/app/Http/Controllers/Staff/IndividualController.php`
- Create: `backend/app/Http/Requests/Staff/StoreIndividualRequest.php`
- Create: `backend/app/Http/Requests/Staff/UpdateIndividualRequest.php`
- Create: `backend/app/Http/Resources/Staff/StaffIndividualResource.php`
- Create: `backend/app/Http/Resources/Staff/StaffDisabilityResource.php`
- Test: `backend/tests/Feature/Staff/IndividualControllerTest.php`

**Interfaces:**
- Consumes from Plan 1: `App\Models\Individual` (nik encrypted, nik_hash unique auto-set on saving, belongsTo household, hasMany disabilities), `App\Models\Disability` (individual_id, jenis->DisabilityType, tingkat->DisabilityLevel, keterangan), `App\Models\Household`, `App\Support\Pii\NikHasher::hash(string): string`, `App\Support\Audit\AuditLogger::record(string $action, string $entity, ?int $entityId, array $before, array $after): AuditLog`, enums `App\Enums\DisabilityType`, `App\Enums\DisabilityLevel`.
- Consumes from earlier Plan 2 tasks: `auth:sanctum` + `role` middleware (Tasks 1–2), `UserFactory` with `HasFactory` on User (Task 1), staff route group prefix `staff` (Task 3+).
- Produces for later tasks: `App\Http\Resources\Staff\StaffIndividualResource` (reused by HouseholdController show), `App\Http\Resources\Staff\StaffDisabilityResource`. Endpoints: `GET/POST /api/staff/individuals`, `GET/PUT/DELETE /api/staff/individuals/{individual}`.

**Steps:**

- [ ] **Step 1: Write the failing feature test file.**
  Create `backend/tests/Feature/Staff/IndividualControllerTest.php` with the full suite.

```php
<?php

use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use App\Enums\UserRole;
use App\Models\Disability;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

function makeHousehold(): Household
{
    $kec = Kecamatan::create(['nama' => 'Bontang Selatan']);
    $kel = Kelurahan::create(['kecamatan_id' => $kec->id, 'nama' => 'Tanjung Laut']);

    return Household::create([
        'no_kk' => '6474010101010001',
        'alamat' => 'Jl. Mawar No. 1',
        'kelurahan_id' => $kel->id,
    ]);
}

function admin(): User
{
    return User::factory()->create(['role' => UserRole::Admin]);
}

function operator(): User
{
    return User::factory()->create(['role' => UserRole::Operator]);
}

function viewer(): User
{
    return User::factory()->create(['role' => UserRole::Viewer]);
}

it('creates an individual with one disability and encrypts nik at rest', function () {
    $hh = makeHousehold();

    actingAs(admin(), 'sanctum');

    $payload = [
        'nik' => '6474010101010001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-05-17',
        'jenis_kelamin' => 'L',
        'household_id' => $hh->id,
        'hubungan_keluarga' => 'Kepala Keluarga',
        'is_difabel' => true,
        'disabilities' => [
            [
                'jenis' => DisabilityType::Fisik->value,
                'tingkat' => DisabilityLevel::Sedang->value,
                'keterangan' => 'Kaki kanan',
            ],
        ],
    ];

    $res = postJson('/api/staff/individuals', $payload);

    $res->assertCreated()
        ->assertJsonPath('data.nama', 'Budi Santoso')
        ->assertJsonPath('data.nik', '6474010101010001')
        ->assertJsonPath('data.disabilities.0.jenis', DisabilityType::Fisik->value);

    $id = $res->json('data.id');

    // nik encrypted at rest: raw column is not the plaintext
    $raw = \DB::table('individuals')->where('id', $id)->value('nik');
    expect($raw)->not->toBe('6474010101010001');

    // nik_hash auto-set
    $this->assertDatabaseHas('individuals', [
        'id' => $id,
        'nik_hash' => NikHasher::hash('6474010101010001'),
    ]);

    // disability persisted
    $this->assertDatabaseHas('disabilities', [
        'individual_id' => $id,
        'jenis' => DisabilityType::Fisik->value,
        'tingkat' => DisabilityLevel::Sedang->value,
    ]);

    // audit recorded
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'individual.create',
        'entity' => 'Individual',
        'entity_id' => $id,
    ]);
});

it('rejects a duplicate nik with a 422 and not a 500', function () {
    $hh = makeHousehold();

    Individual::create([
        'nik' => '6474010101010001',
        'nama' => 'Existing',
        'tgl_lahir' => '1985-01-01',
        'jenis_kelamin' => 'L',
        'household_id' => $hh->id,
    ]);

    actingAs(admin(), 'sanctum');

    $res = postJson('/api/staff/individuals', [
        'nik' => '6474010101010001',
        'nama' => 'Budi Baru',
        'tgl_lahir' => '1990-05-17',
        'jenis_kelamin' => 'L',
        'household_id' => $hh->id,
    ]);

    $res->assertStatus(422)
        ->assertJsonPath('errors.nik.0', 'NIK sudah terdaftar.');
});

it('updates an individual and syncs disabilities', function () {
    $hh = makeHousehold();

    $ind = Individual::create([
        'nik' => '6474010101010002',
        'nama' => 'Lama',
        'tgl_lahir' => '1980-02-02',
        'jenis_kelamin' => 'P',
        'household_id' => $hh->id,
    ]);
    Disability::create([
        'individual_id' => $ind->id,
        'jenis' => DisabilityType::Netra->value,
        'tingkat' => DisabilityLevel::Ringan->value,
    ]);

    actingAs(operator(), 'sanctum');

    $res = putJson("/api/staff/individuals/{$ind->id}", [
        'nik' => '6474010101010002',
        'nama' => 'Baru',
        'tgl_lahir' => '1980-02-02',
        'jenis_kelamin' => 'P',
        'household_id' => $hh->id,
        'is_difabel' => true,
        'disabilities' => [
            [
                'jenis' => DisabilityType::Rungu->value,
                'tingkat' => DisabilityLevel::Berat->value,
            ],
        ],
    ]);

    $res->assertOk()->assertJsonPath('data.nama', 'Baru');

    expect(Disability::where('individual_id', $ind->id)->count())->toBe(1);
    $this->assertDatabaseHas('disabilities', [
        'individual_id' => $ind->id,
        'jenis' => DisabilityType::Rungu->value,
        'tingkat' => DisabilityLevel::Berat->value,
    ]);
    $this->assertDatabaseMissing('disabilities', [
        'individual_id' => $ind->id,
        'jenis' => DisabilityType::Netra->value,
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'individual.update',
        'entity_id' => $ind->id,
    ]);
});

it('filters the index by is_difabel', function () {
    $hh = makeHousehold();

    $difabel = Individual::create([
        'nik' => '6474010101010010',
        'nama' => 'Difabel',
        'tgl_lahir' => '1991-03-03',
        'jenis_kelamin' => 'L',
        'household_id' => $hh->id,
        'is_difabel' => true,
    ]);
    Individual::create([
        'nik' => '6474010101010011',
        'nama' => 'Non Difabel',
        'tgl_lahir' => '1992-04-04',
        'jenis_kelamin' => 'P',
        'household_id' => $hh->id,
        'is_difabel' => false,
    ]);

    actingAs(viewer(), 'sanctum');

    $res = getJson('/api/staff/individuals?is_difabel=1');

    $res->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $difabel->id);
});

it('forbids a viewer from creating an individual', function () {
    $hh = makeHousehold();

    actingAs(viewer(), 'sanctum');

    $res = postJson('/api/staff/individuals', [
        'nik' => '6474010101010099',
        'nama' => 'X',
        'tgl_lahir' => '1990-01-01',
        'jenis_kelamin' => 'L',
        'household_id' => $hh->id,
    ]);

    $res->assertForbidden();
});

it('requires authentication', function () {
    $res = getJson('/api/staff/individuals');
    $res->assertUnauthorized();
});

it('deletes an individual and its disabilities', function () {
    $hh = makeHousehold();

    $ind = Individual::create([
        'nik' => '6474010101010020',
        'nama' => 'Hapus',
        'tgl_lahir' => '1979-06-06',
        'jenis_kelamin' => 'L',
        'household_id' => $hh->id,
    ]);
    Disability::create([
        'individual_id' => $ind->id,
        'jenis' => DisabilityType::Mental->value,
        'tingkat' => DisabilityLevel::Sedang->value,
    ]);

    actingAs(admin(), 'sanctum');

    deleteJson("/api/staff/individuals/{$ind->id}")->assertOk();

    $this->assertDatabaseMissing('individuals', ['id' => $ind->id]);
    $this->assertDatabaseMissing('disabilities', ['individual_id' => $ind->id]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'individual.delete',
        'entity_id' => $ind->id,
    ]);
});
```

- [ ] **Step 2: Run the test and watch it fail.**
  Run (from `backend/`): `./vendor/bin/pest tests/Feature/Staff/IndividualControllerTest.php`
  Expected failure: errors resolving the route / class, e.g. `Expected response status code [201] but received 404.` and `Target class [App\Http\Controllers\Staff\IndividualController] does not exist.` — because the controller, requests, resources and routes do not exist yet.

- [ ] **Step 3: Create the disability resource.**
  Create `backend/app/Http/Resources/Staff/StaffDisabilityResource.php`.

```php
<?php

namespace App\Http\Resources\Staff;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffDisabilityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'jenis' => $this->jenis instanceof \BackedEnum ? $this->jenis->value : $this->jenis,
            'tingkat' => $this->tingkat instanceof \BackedEnum ? $this->tingkat->value : $this->tingkat,
            'keterangan' => $this->keterangan,
        ];
    }
}
```

- [ ] **Step 4: Create the individual resource (includes decrypted PII for authorized staff).**
  Create `backend/app/Http/Resources/Staff/StaffIndividualResource.php`.

```php
<?php

namespace App\Http\Resources\Staff;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffIndividualResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nik' => $this->nik,
            'nama' => $this->nama,
            'tgl_lahir' => optional($this->tgl_lahir)->toDateString() ?? $this->tgl_lahir,
            'jenis_kelamin' => $this->jenis_kelamin,
            'household_id' => $this->household_id,
            'hubungan_keluarga' => $this->hubungan_keluarga,
            'is_difabel' => (bool) $this->is_difabel,
            'household' => $this->whenLoaded('household', function () {
                return [
                    'id' => $this->household->id,
                    'no_kk' => $this->household->no_kk,
                    'alamat' => $this->household->alamat,
                    'kelurahan_id' => $this->household->kelurahan_id,
                ];
            }),
            'disabilities' => StaffDisabilityResource::collection(
                $this->whenLoaded('disabilities')
            ),
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
```

- [ ] **Step 5: Create the store form request with Bahasa messages.**
  Create `backend/app/Http/Requests/Staff/StoreIndividualRequest.php`.

```php
<?php

namespace App\Http\Requests\Staff;

use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIndividualRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nik' => ['required', 'string', 'regex:/^\d{16}$/'],
            'nama' => ['required', 'string', 'max:255'],
            'tgl_lahir' => ['required', 'date'],
            'jenis_kelamin' => ['required', Rule::in(['L', 'P'])],
            'household_id' => ['required', 'integer', 'exists:households,id'],
            'hubungan_keluarga' => ['nullable', 'string', 'max:100'],
            'is_difabel' => ['sometimes', 'boolean'],
            'disabilities' => ['sometimes', 'array'],
            'disabilities.*.jenis' => ['required_with:disabilities', Rule::in(array_column(DisabilityType::cases(), 'value'))],
            'disabilities.*.tingkat' => ['required_with:disabilities', Rule::in(array_column(DisabilityLevel::cases(), 'value'))],
            'disabilities.*.keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nik.required' => 'NIK wajib diisi.',
            'nik.regex' => 'NIK harus terdiri dari 16 digit angka.',
            'nama.required' => 'Nama wajib diisi.',
            'tgl_lahir.required' => 'Tanggal lahir wajib diisi.',
            'tgl_lahir.date' => 'Tanggal lahir tidak valid.',
            'jenis_kelamin.required' => 'Jenis kelamin wajib diisi.',
            'jenis_kelamin.in' => 'Jenis kelamin harus L atau P.',
            'household_id.required' => 'Kartu keluarga wajib dipilih.',
            'household_id.exists' => 'Kartu keluarga tidak ditemukan.',
            'disabilities.array' => 'Data disabilitas tidak valid.',
            'disabilities.*.jenis.required_with' => 'Jenis disabilitas wajib diisi.',
            'disabilities.*.jenis.in' => 'Jenis disabilitas tidak valid.',
            'disabilities.*.tingkat.required_with' => 'Tingkat disabilitas wajib diisi.',
            'disabilities.*.tingkat.in' => 'Tingkat disabilitas tidak valid.',
        ];
    }
}
```

- [ ] **Step 6: Create the update form request with Bahasa messages.**
  Create `backend/app/Http/Requests/Staff/UpdateIndividualRequest.php`.

```php
<?php

namespace App\Http\Requests\Staff;

use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateIndividualRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nik' => ['required', 'string', 'regex:/^\d{16}$/'],
            'nama' => ['required', 'string', 'max:255'],
            'tgl_lahir' => ['required', 'date'],
            'jenis_kelamin' => ['required', Rule::in(['L', 'P'])],
            'household_id' => ['required', 'integer', 'exists:households,id'],
            'hubungan_keluarga' => ['nullable', 'string', 'max:100'],
            'is_difabel' => ['sometimes', 'boolean'],
            'disabilities' => ['sometimes', 'array'],
            'disabilities.*.jenis' => ['required_with:disabilities', Rule::in(array_column(DisabilityType::cases(), 'value'))],
            'disabilities.*.tingkat' => ['required_with:disabilities', Rule::in(array_column(DisabilityLevel::cases(), 'value'))],
            'disabilities.*.keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nik.required' => 'NIK wajib diisi.',
            'nik.regex' => 'NIK harus terdiri dari 16 digit angka.',
            'nama.required' => 'Nama wajib diisi.',
            'tgl_lahir.required' => 'Tanggal lahir wajib diisi.',
            'tgl_lahir.date' => 'Tanggal lahir tidak valid.',
            'jenis_kelamin.required' => 'Jenis kelamin wajib diisi.',
            'jenis_kelamin.in' => 'Jenis kelamin harus L atau P.',
            'household_id.required' => 'Kartu keluarga wajib dipilih.',
            'household_id.exists' => 'Kartu keluarga tidak ditemukan.',
            'disabilities.array' => 'Data disabilitas tidak valid.',
            'disabilities.*.jenis.required_with' => 'Jenis disabilitas wajib diisi.',
            'disabilities.*.jenis.in' => 'Jenis disabilitas tidak valid.',
            'disabilities.*.tingkat.required_with' => 'Tingkat disabilitas wajib diisi.',
            'disabilities.*.tingkat.in' => 'Tingkat disabilitas tidak valid.',
        ];
    }
}
```

- [ ] **Step 7: Create the controller with CRUD, nested disability sync, duplicate-nik handling and audit.**
  Create `backend/app/Http/Controllers/Staff/IndividualController.php`.

```php
<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreIndividualRequest;
use App\Http\Requests\Staff\UpdateIndividualRequest;
use App\Http\Resources\Staff\StaffIndividualResource;
use App\Models\Individual;
use App\Support\Audit\AuditLogger;
use App\Support\Pii\NikHasher;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IndividualController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Individual::query()->with(['household', 'disabilities']);

        if ($request->filled('household_id')) {
            $query->where('household_id', $request->integer('household_id'));
        }

        if ($request->has('is_difabel')) {
            $query->where('is_difabel', $request->boolean('is_difabel'));
        }

        if ($request->filled('kelurahan')) {
            $kelurahanId = $request->integer('kelurahan');
            $query->whereHas('household', function ($q) use ($kelurahanId) {
                $q->where('kelurahan_id', $kelurahanId);
            });
        }

        $individuals = $query->orderByDesc('id')->paginate(
            perPage: (int) $request->integer('per_page', 15)
        );

        return StaffIndividualResource::collection($individuals);
    }

    public function show(Individual $individual): StaffIndividualResource
    {
        $individual->load(['household', 'disabilities']);

        return new StaffIndividualResource($individual);
    }

    public function store(StoreIndividualRequest $request): JsonResponse
    {
        $data = $request->validated();

        $this->assertNikUnique($data['nik']);

        $individual = DB::transaction(function () use ($data) {
            $individual = Individual::create([
                'nik' => $data['nik'],
                'nama' => $data['nama'],
                'tgl_lahir' => $data['tgl_lahir'],
                'jenis_kelamin' => $data['jenis_kelamin'],
                'household_id' => $data['household_id'],
                'hubungan_keluarga' => $data['hubungan_keluarga'] ?? null,
                'is_difabel' => $data['is_difabel'] ?? false,
            ]);

            $this->syncDisabilities($individual, $data['disabilities'] ?? []);

            return $individual;
        });

        $individual->load(['household', 'disabilities']);

        AuditLogger::record('individual.create', 'Individual', $individual->id, [], [
            'nama' => $individual->nama,
            'household_id' => $individual->household_id,
            'is_difabel' => $individual->is_difabel,
            'nik_hash' => $individual->nik_hash,
        ]);

        return (new StaffIndividualResource($individual))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateIndividualRequest $request, Individual $individual): StaffIndividualResource
    {
        $data = $request->validated();

        $this->assertNikUnique($data['nik'], $individual->id);

        $before = [
            'nama' => $individual->nama,
            'household_id' => $individual->household_id,
            'is_difabel' => $individual->is_difabel,
            'nik_hash' => $individual->nik_hash,
        ];

        DB::transaction(function () use ($individual, $data) {
            $individual->update([
                'nik' => $data['nik'],
                'nama' => $data['nama'],
                'tgl_lahir' => $data['tgl_lahir'],
                'jenis_kelamin' => $data['jenis_kelamin'],
                'household_id' => $data['household_id'],
                'hubungan_keluarga' => $data['hubungan_keluarga'] ?? null,
                'is_difabel' => $data['is_difabel'] ?? false,
            ]);

            if (array_key_exists('disabilities', $data)) {
                $individual->disabilities()->delete();
                $this->syncDisabilities($individual, $data['disabilities']);
            }
        });

        $individual->refresh()->load(['household', 'disabilities']);

        AuditLogger::record('individual.update', 'Individual', $individual->id, $before, [
            'nama' => $individual->nama,
            'household_id' => $individual->household_id,
            'is_difabel' => $individual->is_difabel,
            'nik_hash' => $individual->nik_hash,
        ]);

        return new StaffIndividualResource($individual);
    }

    public function destroy(Individual $individual): JsonResponse
    {
        $before = [
            'nama' => $individual->nama,
            'household_id' => $individual->household_id,
            'nik_hash' => $individual->nik_hash,
        ];
        $id = $individual->id;

        DB::transaction(function () use ($individual) {
            $individual->disabilities()->delete();
            $individual->delete();
        });

        AuditLogger::record('individual.delete', 'Individual', $id, $before, []);

        return response()->json(['message' => 'Data individu berhasil dihapus.']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $disabilities
     */
    private function syncDisabilities(Individual $individual, array $disabilities): void
    {
        foreach ($disabilities as $disability) {
            $individual->disabilities()->create([
                'jenis' => $disability['jenis'],
                'tingkat' => $disability['tingkat'],
                'keterangan' => $disability['keterangan'] ?? null,
            ]);
        }
    }

    /**
     * Reject a duplicate NIK with a clean 422 (never a 500 unique-violation).
     */
    private function assertNikUnique(string $nik, ?int $ignoreId = null): void
    {
        $hash = NikHasher::hash($nik);

        $query = Individual::query()->where('nik_hash', $hash);
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'nik' => ['NIK sudah terdaftar.'],
            ]);
        }
    }
}
```

- [ ] **Step 8: Register the routes inside the existing staff group.**
  Edit `backend/routes/api.php` and add the Individual routes within the `Route::prefix('staff')->middleware(['auth:sanctum'])->group(...)` block. Read routes allow any authenticated staff; write routes require `role:admin,operator`.

```php
    // Individuals (read = any staff; write = admin/operator)
    Route::get('individuals', [\App\Http\Controllers\Staff\IndividualController::class, 'index']);
    Route::get('individuals/{individual}', [\App\Http\Controllers\Staff\IndividualController::class, 'show']);
    Route::middleware('role:admin,operator')->group(function () {
        Route::post('individuals', [\App\Http\Controllers\Staff\IndividualController::class, 'store']);
        Route::put('individuals/{individual}', [\App\Http\Controllers\Staff\IndividualController::class, 'update']);
        Route::delete('individuals/{individual}', [\App\Http\Controllers\Staff\IndividualController::class, 'destroy']);
    });
```

- [ ] **Step 9: Run the test suite and watch it pass.**
  Run (from `backend/`): `./vendor/bin/pest tests/Feature/Staff/IndividualControllerTest.php`
  Expected output: all 7 tests green, e.g. `Tests: 7 passed` with assertions covering create+encryption+disability, duplicate 422, update sync, is_difabel filter, viewer 403, unauthenticated 401, delete cascade+audit.

- [ ] **Step 10: Commit.**
  Run (from `backend/`):
  `git add app/Http/Controllers/Staff/IndividualController.php app/Http/Requests/Staff/StoreIndividualRequest.php app/Http/Requests/Staff/UpdateIndividualRequest.php app/Http/Resources/Staff/StaffIndividualResource.php app/Http/Resources/Staff/StaffDisabilityResource.php routes/api.php tests/Feature/Staff/IndividualControllerTest.php`
  then `git commit -m "feat(staff): individuals CRUD with nested disabilities and audit"`

---

### Task 7: Bansos programs CRUD (Staff\BansosProgramController)

**Files:**
- Create: `backend/app/Http/Controllers/Staff/BansosProgramController.php`
- Create: `backend/app/Http/Requests/Staff/StoreBansosProgramRequest.php`
- Create: `backend/app/Http/Requests/Staff/UpdateBansosProgramRequest.php`
- Create: `backend/app/Http/Resources/Staff/StaffProgramResource.php`
- Create: `backend/database/factories/BansosProgramFactory.php`
- Modify: `backend/app/Models/BansosProgram.php` (ensure `HasFactory`)
- Modify: `backend/routes/api.php` (add staff bansos-program routes)
- Test: `backend/tests/Feature/Staff/BansosProgramControllerTest.php`

**Interfaces:**
- Consumes from earlier tasks / Plan 1:
  - `App\Models\BansosProgram` (cols: `nama`, `jenis`->`BansosJenis`, `sumber_dana`->`SumberDana`, `periode_mulai`, `aktif`).
  - `App\Enums\BansosJenis`, `App\Enums\SumberDana`.
  - `App\Support\Audit\AuditLogger::record(string $action, string $entity, ?int $entityId, array $before, array $after): AuditLog`.
  - `App\Http\Middleware\EnsureRole` (alias `role`) from Task 2; `auth:sanctum` + staff route group from Task 1/3.
  - `database/factories/UserFactory.php` (Task 1) with `role` overridable via `UserRole`.
- Produces for later tasks:
  - `App\Http\Controllers\Staff\BansosProgramController { index(Request): AnonymousResourceCollection; show(BansosProgram): StaffProgramResource; store(StoreBansosProgramRequest): JsonResponse; update(UpdateBansosProgramRequest, BansosProgram): StaffProgramResource; destroy(BansosProgram): JsonResponse }`.
  - `App\Http\Resources\Staff\StaffProgramResource` (shape: `id, nama, jenis, sumber_dana, periode_mulai, aktif, created_at, updated_at`).
  - `database/factories/BansosProgramFactory.php`.
  - Routes: `GET/POST /api/staff/bansos-programs`, `GET/PUT/DELETE /api/staff/bansos-programs/{bansos_program}`.

**Steps:**

- [ ] **Step 1: Ensure BansosProgram has HasFactory trait.**
  Open `backend/app/Models/BansosProgram.php` and confirm/add the trait so the factory resolves. Edit the class header to:
  ```php
  <?php

  namespace App\Models;

  use App\Enums\BansosJenis;
  use App\Enums\SumberDana;
  use Illuminate\Database\Eloquent\Factories\HasFactory;
  use Illuminate\Database\Eloquent\Model;
  use Illuminate\Database\Eloquent\Relations\HasMany;

  class BansosProgram extends Model
  {
      use HasFactory;
  ```
  (Keep the existing `$fillable`, `$casts` mapping `jenis`/`sumber_dana` to their enums and `periode_mulai`/`aktif`, and the `disbursements()` relation exactly as defined in Plan 1. Do not duplicate `use` lines that already exist.)

- [ ] **Step 2: Create the BansosProgramFactory.**
  Create `backend/database/factories/BansosProgramFactory.php`:
  ```php
  <?php

  namespace Database\Factories;

  use App\Enums\BansosJenis;
  use App\Enums\SumberDana;
  use App\Models\BansosProgram;
  use Illuminate\Database\Eloquent\Factories\Factory;

  /**
   * @extends Factory<BansosProgram>
   */
  class BansosProgramFactory extends Factory
  {
      protected $model = BansosProgram::class;

      public function definition(): array
      {
          return [
              'nama' => 'Program '.$this->faker->unique()->numerify('###'),
              'jenis' => BansosJenis::Pkh,
              'sumber_dana' => SumberDana::Apbn,
              'periode_mulai' => $this->faker->date(),
              'aktif' => true,
          ];
      }
  }
  ```

- [ ] **Step 3: Write the failing feature test.**
  Create `backend/tests/Feature/Staff/BansosProgramControllerTest.php`:
  ```php
  <?php

  use App\Enums\BansosJenis;
  use App\Enums\SumberDana;
  use App\Enums\UserRole;
  use App\Models\AuditLog;
  use App\Models\BansosProgram;
  use App\Models\User;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  use function Pest\Laravel\actingAs;
  use function Pest\Laravel\deleteJson;
  use function Pest\Laravel\getJson;
  use function Pest\Laravel\postJson;
  use function Pest\Laravel\putJson;

  uses(RefreshDatabase::class);

  it('lets an operator create a PKH program', function () {
      $operator = User::factory()->create(['role' => UserRole::Operator]);

      $response = actingAs($operator, 'sanctum')->postJson('/api/staff/bansos-programs', [
          'nama' => 'PKH 2026',
          'jenis' => 'pkh',
          'sumber_dana' => 'apbn',
          'periode_mulai' => '2026-01-01',
          'aktif' => true,
      ]);

      $response->assertCreated()
          ->assertJsonPath('data.nama', 'PKH 2026')
          ->assertJsonPath('data.jenis', 'pkh')
          ->assertJsonPath('data.sumber_dana', 'apbn')
          ->assertJsonPath('data.aktif', true);

      $program = BansosProgram::firstOrFail();
      expect($program->jenis)->toBe(BansosJenis::Pkh);
      expect($program->sumber_dana)->toBe(SumberDana::Apbn);

      $this->assertDatabaseHas('audit_logs', [
          'action' => 'program.create',
          'entity' => 'BansosProgram',
          'entity_id' => $program->id,
      ]);
  });

  it('rejects invalid jenis with Bahasa Indonesia message', function () {
      $operator = User::factory()->create(['role' => UserRole::Operator]);

      $response = actingAs($operator, 'sanctum')->postJson('/api/staff/bansos-programs', [
          'nama' => 'Program X',
          'jenis' => 'tidak-valid',
          'sumber_dana' => 'apbn',
          'periode_mulai' => '2026-01-01',
          'aktif' => true,
      ]);

      $response->assertStatus(422)
          ->assertJsonValidationErrors(['jenis']);
      expect($response->json('errors.jenis.0'))->toBe('Jenis bansos tidak valid.');
  });

  it('lists programs for any authenticated staff', function () {
      $viewer = User::factory()->create(['role' => UserRole::Viewer]);
      BansosProgram::factory()->create(['nama' => 'BPNT 2026', 'jenis' => BansosJenis::Bpnt]);

      $response = actingAs($viewer, 'sanctum')->getJson('/api/staff/bansos-programs');

      $response->assertOk()
          ->assertJsonPath('data.0.nama', 'BPNT 2026')
          ->assertJsonPath('data.0.jenis', 'bpnt');
  });

  it('shows a single program', function () {
      $admin = User::factory()->create(['role' => UserRole::Admin]);
      $program = BansosProgram::factory()->create(['nama' => 'BLT 2026']);

      $response = actingAs($admin, 'sanctum')->getJson("/api/staff/bansos-programs/{$program->id}");

      $response->assertOk()->assertJsonPath('data.nama', 'BLT 2026');
  });

  it('lets an operator update a program to toggle aktif', function () {
      $operator = User::factory()->create(['role' => UserRole::Operator]);
      $program = BansosProgram::factory()->create(['aktif' => true]);

      $response = actingAs($operator, 'sanctum')->putJson("/api/staff/bansos-programs/{$program->id}", [
          'nama' => $program->nama,
          'jenis' => $program->jenis->value,
          'sumber_dana' => $program->sumber_dana->value,
          'periode_mulai' => $program->periode_mulai->format('Y-m-d'),
          'aktif' => false,
      ]);

      $response->assertOk()->assertJsonPath('data.aktif', false);
      expect($program->fresh()->aktif)->toBeFalse();

      $this->assertDatabaseHas('audit_logs', [
          'action' => 'program.update',
          'entity' => 'BansosProgram',
          'entity_id' => $program->id,
      ]);
  });

  it('forbids a viewer from creating a program', function () {
      $viewer = User::factory()->create(['role' => UserRole::Viewer]);

      $response = actingAs($viewer, 'sanctum')->postJson('/api/staff/bansos-programs', [
          'nama' => 'Program X',
          'jenis' => 'pkh',
          'sumber_dana' => 'apbn',
          'periode_mulai' => '2026-01-01',
          'aktif' => true,
      ]);

      $response->assertStatus(403);
      expect(BansosProgram::count())->toBe(0);
  });

  it('lets an admin delete a program', function () {
      $admin = User::factory()->create(['role' => UserRole::Admin]);
      $program = BansosProgram::factory()->create();

      $response = actingAs($admin, 'sanctum')->deleteJson("/api/staff/bansos-programs/{$program->id}");

      $response->assertOk()->assertJsonPath('message', 'Program bansos berhasil dihapus.');
      expect(BansosProgram::find($program->id))->toBeNull();

      $this->assertDatabaseHas('audit_logs', [
          'action' => 'program.delete',
          'entity' => 'BansosProgram',
          'entity_id' => $program->id,
      ]);
  });

  it('blocks unauthenticated access to the program index', function () {
      getJson('/api/staff/bansos-programs')->assertStatus(401);
  });
  ```

- [ ] **Step 4: Run the test and SEE IT FAIL.**
  From `backend/`, run:
  ```bash
  ./vendor/bin/pest tests/Feature/Staff/BansosProgramControllerTest.php
  ```
  Expected failure: the suite errors/fails because the route does not exist yet — e.g. `Expected response status code [201] but received 404.` and `Symfony\Component\Routing\Exception\RouteNotFoundException` / `404 Not Found` for `/api/staff/bansos-programs`. No tests pass.

- [ ] **Step 5: Create the StaffProgramResource.**
  Create `backend/app/Http/Resources/Staff/StaffProgramResource.php`:
  ```php
  <?php

  namespace App\Http\Resources\Staff;

  use App\Models\BansosProgram;
  use Illuminate\Http\Request;
  use Illuminate\Http\Resources\Json\JsonResource;

  /**
   * @mixin BansosProgram
   */
  class StaffProgramResource extends JsonResource
  {
      public function toArray(Request $request): array
      {
          return [
              'id' => $this->id,
              'nama' => $this->nama,
              'jenis' => $this->jenis->value,
              'sumber_dana' => $this->sumber_dana->value,
              'periode_mulai' => optional($this->periode_mulai)->format('Y-m-d'),
              'aktif' => (bool) $this->aktif,
              'created_at' => optional($this->created_at)->toIso8601String(),
              'updated_at' => optional($this->updated_at)->toIso8601String(),
          ];
      }
  }
  ```

- [ ] **Step 6: Create the StoreBansosProgramRequest.**
  Create `backend/app/Http/Requests/Staff/StoreBansosProgramRequest.php`:
  ```php
  <?php

  namespace App\Http\Requests\Staff;

  use App\Enums\BansosJenis;
  use App\Enums\SumberDana;
  use Illuminate\Foundation\Http\FormRequest;
  use Illuminate\Validation\Rule;
  use Illuminate\Validation\Rules\Enum;

  class StoreBansosProgramRequest extends FormRequest
  {
      public function authorize(): bool
      {
          return true;
      }

      public function rules(): array
      {
          return [
              'nama' => ['required', 'string', 'max:255'],
              'jenis' => ['required', new Enum(BansosJenis::class)],
              'sumber_dana' => ['required', new Enum(SumberDana::class)],
              'periode_mulai' => ['required', 'date'],
              'aktif' => ['required', 'boolean'],
          ];
      }

      public function messages(): array
      {
          return [
              'nama.required' => 'Nama program wajib diisi.',
              'nama.string' => 'Nama program harus berupa teks.',
              'nama.max' => 'Nama program maksimal 255 karakter.',
              'jenis.required' => 'Jenis bansos wajib diisi.',
              'jenis.Illuminate\\Validation\\Rules\\Enum' => 'Jenis bansos tidak valid.',
              'sumber_dana.required' => 'Sumber dana wajib diisi.',
              'sumber_dana.Illuminate\\Validation\\Rules\\Enum' => 'Sumber dana tidak valid.',
              'periode_mulai.required' => 'Periode mulai wajib diisi.',
              'periode_mulai.date' => 'Periode mulai harus berupa tanggal yang valid.',
              'aktif.required' => 'Status aktif wajib diisi.',
              'aktif.boolean' => 'Status aktif harus berupa nilai benar atau salah.',
          ];
      }
  }
  ```
  Note: the `Enum` rule message key is the fully-qualified rule class name; the entries above map the enum failures to `'Jenis bansos tidak valid.'` / `'Sumber dana tidak valid.'`.

- [ ] **Step 7: Create the UpdateBansosProgramRequest.**
  Create `backend/app/Http/Requests/Staff/UpdateBansosProgramRequest.php`:
  ```php
  <?php

  namespace App\Http\Requests\Staff;

  use App\Enums\BansosJenis;
  use App\Enums\SumberDana;
  use Illuminate\Foundation\Http\FormRequest;
  use Illuminate\Validation\Rules\Enum;

  class UpdateBansosProgramRequest extends FormRequest
  {
      public function authorize(): bool
      {
          return true;
      }

      public function rules(): array
      {
          return [
              'nama' => ['required', 'string', 'max:255'],
              'jenis' => ['required', new Enum(BansosJenis::class)],
              'sumber_dana' => ['required', new Enum(SumberDana::class)],
              'periode_mulai' => ['required', 'date'],
              'aktif' => ['required', 'boolean'],
          ];
      }

      public function messages(): array
      {
          return [
              'nama.required' => 'Nama program wajib diisi.',
              'nama.string' => 'Nama program harus berupa teks.',
              'nama.max' => 'Nama program maksimal 255 karakter.',
              'jenis.required' => 'Jenis bansos wajib diisi.',
              'jenis.Illuminate\\Validation\\Rules\\Enum' => 'Jenis bansos tidak valid.',
              'sumber_dana.required' => 'Sumber dana wajib diisi.',
              'sumber_dana.Illuminate\\Validation\\Rules\\Enum' => 'Sumber dana tidak valid.',
              'periode_mulai.required' => 'Periode mulai wajib diisi.',
              'periode_mulai.date' => 'Periode mulai harus berupa tanggal yang valid.',
              'aktif.required' => 'Status aktif wajib diisi.',
              'aktif.boolean' => 'Status aktif harus berupa nilai benar atau salah.',
          ];
      }
  }
  ```

- [ ] **Step 8: Create the BansosProgramController.**
  Create `backend/app/Http/Controllers/Staff/BansosProgramController.php`:
  ```php
  <?php

  namespace App\Http\Controllers\Staff;

  use App\Http\Controllers\Controller;
  use App\Http\Requests\Staff\StoreBansosProgramRequest;
  use App\Http\Requests\Staff\UpdateBansosProgramRequest;
  use App\Http\Resources\Staff\StaffProgramResource;
  use App\Models\BansosProgram;
  use App\Support\Audit\AuditLogger;
  use Illuminate\Http\JsonResponse;
  use Illuminate\Http\Request;
  use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

  class BansosProgramController extends Controller
  {
      public function index(Request $request): AnonymousResourceCollection
      {
          $programs = BansosProgram::query()
              ->orderByDesc('id')
              ->paginate((int) $request->integer('per_page', 25));

          return StaffProgramResource::collection($programs);
      }

      public function show(BansosProgram $bansosProgram): StaffProgramResource
      {
          return new StaffProgramResource($bansosProgram);
      }

      public function store(StoreBansosProgramRequest $request): JsonResponse
      {
          $program = BansosProgram::create($request->validated());

          AuditLogger::record(
              'program.create',
              'BansosProgram',
              $program->id,
              [],
              $program->toArray(),
          );

          return (new StaffProgramResource($program))
              ->response()
              ->setStatusCode(201);
      }

      public function update(UpdateBansosProgramRequest $request, BansosProgram $bansosProgram): StaffProgramResource
      {
          $before = $bansosProgram->toArray();

          $bansosProgram->update($request->validated());

          AuditLogger::record(
              'program.update',
              'BansosProgram',
              $bansosProgram->id,
              $before,
              $bansosProgram->fresh()->toArray(),
          );

          return new StaffProgramResource($bansosProgram->fresh());
      }

      public function destroy(BansosProgram $bansosProgram): JsonResponse
      {
          $before = $bansosProgram->toArray();
          $id = $bansosProgram->id;

          $bansosProgram->delete();

          AuditLogger::record(
              'program.delete',
              'BansosProgram',
              $id,
              $before,
              [],
          );

          return response()->json(['message' => 'Program bansos berhasil dihapus.']);
      }
  }
  ```

- [ ] **Step 9: Register the staff bansos-program routes.**
  Open `backend/routes/api.php` and add the following inside the existing staff group (`Route::prefix('staff')->middleware(['auth:sanctum'])->group(...)` from Task 3). Append these route registrations (do NOT modify the public routes):
  ```php
  use App\Http\Controllers\Staff\BansosProgramController;

  // ... inside Route::prefix('staff')->middleware(['auth:sanctum'])->group(function () {
      Route::get('bansos-programs', [BansosProgramController::class, 'index']);
      Route::get('bansos-programs/{bansosProgram}', [BansosProgramController::class, 'show']);

      Route::middleware('role:admin,operator')->group(function () {
          Route::post('bansos-programs', [BansosProgramController::class, 'store']);
          Route::put('bansos-programs/{bansosProgram}', [BansosProgramController::class, 'update']);
          Route::delete('bansos-programs/{bansosProgram}', [BansosProgramController::class, 'destroy']);
      });
  // });
  ```
  Ensure the `use App\Http\Controllers\Staff\BansosProgramController;` import is at the top of `routes/api.php` (alongside existing imports) and that the route-model-binding parameter name `{bansosProgram}` matches the controller's `BansosProgram $bansosProgram` argument.

- [ ] **Step 10: Run the test and SEE IT PASS.**
  From `backend/`, run:
  ```bash
  ./vendor/bin/pest tests/Feature/Staff/BansosProgramControllerTest.php
  ```
  Expected output: all assertions pass — `Tests: 9 passed` (the 8 `it(...)` cases plus the unauthenticated guard), `0 failed`. Confirm the audit, enum-cast, 403, and 401 cases are all green.

- [ ] **Step 11: Run the full suite to check for regressions.**
  From `backend/`, run:
  ```bash
  ./vendor/bin/pest
  ```
  Expected output: the entire suite is green (`0 failed`), confirming the new routes did not break Plan 1 public endpoints or earlier Plan 2 tasks.

- [ ] **Step 12: Commit.**
  From `backend/`, stage and commit:
  ```bash
  git add app/Http/Controllers/Staff/BansosProgramController.php \
          app/Http/Requests/Staff/StoreBansosProgramRequest.php \
          app/Http/Requests/Staff/UpdateBansosProgramRequest.php \
          app/Http/Resources/Staff/StaffProgramResource.php \
          app/Models/BansosProgram.php \
          database/factories/BansosProgramFactory.php \
          routes/api.php \
          tests/Feature/Staff/BansosProgramControllerTest.php
  git commit -m "feat(staff): add bansos program CRUD with role authz and audit logging"
  ```

---

### Task 8: Bansos disbursements CRUD (Staff\BansosDisbursementController)

**Files:**
- Create: `backend/app/Http/Controllers/Staff/BansosDisbursementController.php`
- Create: `backend/app/Http/Requests/Staff/StoreBansosDisbursementRequest.php`
- Create: `backend/app/Http/Requests/Staff/UpdateBansosDisbursementRequest.php`
- Create: `backend/app/Http/Resources/Staff/StaffDisbursementResource.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/Staff/BansosDisbursementControllerTest.php`

**Interfaces:**
- Consumes from earlier tasks / Plan 1:
  - `App\Models\BansosDisbursement` (program_id, individual_id[nullable], household_id[nullable], periode, nominal[int], status->DisbursementStatus, tanggal_salur, metode, source_import_id; casts status to `DisbursementStatus`, nominal to int).
  - `App\Models\BansosProgram`, `App\Models\Individual`, `App\Models\Household`.
  - `App\Enums\DisbursementStatus{Disalurkan,Pending,Gagal,Dibatalkan}` (backed lowercase).
  - `App\Support\Audit\AuditLogger::record(string $action, string $entity, ?int $entityId, array $before, array $after): AuditLog`.
  - `App\Http\Middleware\EnsureRole` (alias `role`), `auth:sanctum`.
  - `database/factories/UserFactory.php` (Task 1), factories for BansosProgram/Individual/Household/Kelurahan (Plan 1).
- Produces for later tasks:
  - `App\Http\Controllers\Staff\BansosDisbursementController { index(Request): AnonymousResourceCollection; show(BansosDisbursement): StaffDisbursementResource; store(StoreBansosDisbursementRequest): JsonResponse; update(UpdateBansosDisbursementRequest, BansosDisbursement): StaffDisbursementResource; destroy(BansosDisbursement): JsonResponse }`.
  - `App\Http\Resources\Staff\StaffDisbursementResource`.
  - Routes: `GET/POST /api/staff/disbursements`, `GET/PUT/DELETE /api/staff/disbursements/{disbursement}`.

- [ ] **Step 1: Write the failing feature test.**

Create `backend/tests/Feature/Staff/BansosDisbursementControllerTest.php`:

```php
<?php

use App\Enums\DisbursementStatus;
use App\Enums\UserRole;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

function makeIndividual(): Individual
{
    $kecamatan = Kecamatan::factory()->create();
    $kelurahan = Kelurahan::factory()->create(['kecamatan_id' => $kecamatan->id]);
    $household = Household::factory()->create(['kelurahan_id' => $kelurahan->id]);

    return Individual::factory()->create(['household_id' => $household->id]);
}

it('creates a disbursement linked to a program and individual', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $program = BansosProgram::factory()->create();
    $individual = makeIndividual();

    $response = actingAs($admin, 'sanctum')->postJson('/api/staff/disbursements', [
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'periode' => '2026-06',
        'nominal' => 5000000000, // > 2^31, must survive as int
        'status' => 'disalurkan',
        'tanggal_salur' => '2026-06-10',
        'metode' => 'transfer',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.program_id', $program->id)
        ->assertJsonPath('data.individual_id', $individual->id)
        ->assertJsonPath('data.nominal', 5000000000)
        ->assertJsonPath('data.status', 'disalurkan');

    $row = BansosDisbursement::first();
    expect($row->nominal)->toBe(5000000000)
        ->and($row->status)->toBe(DisbursementStatus::Disalurkan);
});

it('rejects when neither individual_id nor household_id is provided', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $program = BansosProgram::factory()->create();

    $response = actingAs($admin, 'sanctum')->postJson('/api/staff/disbursements', [
        'program_id' => $program->id,
        'periode' => '2026-06',
        'nominal' => 100000,
        'status' => 'pending',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['individual_id']);
});

it('validates program_id exists, status enum, and nominal >= 0', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $individual = makeIndividual();

    $response = actingAs($admin, 'sanctum')->postJson('/api/staff/disbursements', [
        'program_id' => 999999,
        'individual_id' => $individual->id,
        'periode' => '2026-06',
        'nominal' => -5,
        'status' => 'tidak_valid',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['program_id', 'nominal', 'status']);
});

it('filters index by status=disalurkan', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $program = BansosProgram::factory()->create();
    $individual = makeIndividual();

    BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'status' => DisbursementStatus::Disalurkan,
    ]);
    BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'status' => DisbursementStatus::Pending,
    ]);

    $response = actingAs($admin, 'sanctum')->getJson('/api/staff/disbursements?status=disalurkan');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'disalurkan');
});

it('filters index by program_id and individual_id', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $programA = BansosProgram::factory()->create();
    $programB = BansosProgram::factory()->create();
    $individual = makeIndividual();

    BansosDisbursement::factory()->create([
        'program_id' => $programA->id,
        'individual_id' => $individual->id,
    ]);
    BansosDisbursement::factory()->create([
        'program_id' => $programB->id,
        'individual_id' => $individual->id,
    ]);

    actingAs($admin, 'sanctum')
        ->getJson('/api/staff/disbursements?program_id=' . $programA->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.program_id', $programA->id);

    actingAs($admin, 'sanctum')
        ->getJson('/api/staff/disbursements?individual_id=' . $individual->id)
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('updates a disbursement status', function () {
    $operator = User::factory()->create(['role' => UserRole::Operator]);
    $program = BansosProgram::factory()->create();
    $individual = makeIndividual();
    $disbursement = BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'status' => DisbursementStatus::Pending,
    ]);

    $response = actingAs($operator, 'sanctum')->putJson(
        '/api/staff/disbursements/' . $disbursement->id,
        ['status' => 'disalurkan']
    );

    $response->assertOk()
        ->assertJsonPath('data.status', 'disalurkan');

    expect($disbursement->fresh()->status)->toBe(DisbursementStatus::Disalurkan);
});

it('deletes a disbursement and writes an audit log', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $program = BansosProgram::factory()->create();
    $individual = makeIndividual();
    $disbursement = BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
    ]);

    $response = actingAs($admin, 'sanctum')->deleteJson('/api/staff/disbursements/' . $disbursement->id);

    $response->assertOk();
    expect(BansosDisbursement::find($disbursement->id))->toBeNull();
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'disbursement.delete',
        'entity' => 'BansosDisbursement',
        'entity_id' => $disbursement->id,
    ]);
});

it('forbids a viewer from creating a disbursement', function () {
    $viewer = User::factory()->create(['role' => UserRole::Viewer]);
    $program = BansosProgram::factory()->create();
    $individual = makeIndividual();

    actingAs($viewer, 'sanctum')->postJson('/api/staff/disbursements', [
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'periode' => '2026-06',
        'nominal' => 100000,
        'status' => 'pending',
    ])->assertStatus(403);
});

it('forbids a viewer from updating or deleting a disbursement', function () {
    $viewer = User::factory()->create(['role' => UserRole::Viewer]);
    $program = BansosProgram::factory()->create();
    $individual = makeIndividual();
    $disbursement = BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
    ]);

    actingAs($viewer, 'sanctum')
        ->putJson('/api/staff/disbursements/' . $disbursement->id, ['status' => 'gagal'])
        ->assertStatus(403);

    actingAs($viewer, 'sanctum')
        ->deleteJson('/api/staff/disbursements/' . $disbursement->id)
        ->assertStatus(403);
});

it('requires authentication for the disbursements index', function () {
    getJson('/api/staff/disbursements')->assertStatus(401);
});
```

- [ ] **Step 2: Run the test and confirm it fails.**

Run from inside `backend/`:

```bash
./vendor/bin/pest tests/Feature/Staff/BansosDisbursementControllerTest.php
```

Expected: failure. Routes `/api/staff/disbursements` do not exist yet, so requests return `404` instead of the asserted `201/422/200/403/401`. Pest reports `FAILED` for the test file (e.g. `Expected response status code [201] but received 404.`). The `BansosDisbursementFactory` may also need to exist — if a "Class ... not found" error appears for `Database\Factories\BansosDisbursementFactory`, that is part of Plan 1; assume the factory exists per Plan 1 and proceed.

- [ ] **Step 3: Create the StaffDisbursementResource.**

Create `backend/app/Http/Resources/Staff/StaffDisbursementResource.php`:

```php
<?php

namespace App\Http\Resources\Staff;

use App\Models\BansosDisbursement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BansosDisbursement
 */
class StaffDisbursementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'program_id' => $this->program_id,
            'individual_id' => $this->individual_id,
            'household_id' => $this->household_id,
            'periode' => $this->periode,
            'nominal' => (int) $this->nominal,
            'status' => $this->status->value,
            'tanggal_salur' => optional($this->tanggal_salur)->toDateString(),
            'metode' => $this->metode,
            'source_import_id' => $this->source_import_id,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
```

- [ ] **Step 4: Create the StoreBansosDisbursementRequest.**

Create `backend/app/Http/Requests/Staff/StoreBansosDisbursementRequest.php`:

```php
<?php

namespace App\Http\Requests\Staff;

use App\Enums\DisbursementStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreBansosDisbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'program_id' => ['required', 'integer', Rule::exists('bansos_programs', 'id')],
            'individual_id' => ['nullable', 'required_without:household_id', 'integer', Rule::exists('individuals', 'id')],
            'household_id' => ['nullable', 'required_without:individual_id', 'integer', Rule::exists('households', 'id')],
            'periode' => ['required', 'string', 'max:20'],
            'nominal' => ['required', 'integer', 'min:0'],
            'status' => ['required', new Enum(DisbursementStatus::class)],
            'tanggal_salur' => ['nullable', 'date'],
            'metode' => ['nullable', 'string', 'max:50'],
            'source_import_id' => ['nullable', 'integer', Rule::exists('imports', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'program_id.required' => 'Program bansos wajib dipilih.',
            'program_id.exists' => 'Program bansos tidak ditemukan.',
            'individual_id.required_without' => 'Penerima individu wajib diisi jika keluarga penerima kosong.',
            'individual_id.exists' => 'Data individu penerima tidak ditemukan.',
            'household_id.required_without' => 'Keluarga penerima wajib diisi jika individu penerima kosong.',
            'household_id.exists' => 'Data keluarga penerima tidak ditemukan.',
            'periode.required' => 'Periode penyaluran wajib diisi.',
            'nominal.required' => 'Nominal penyaluran wajib diisi.',
            'nominal.integer' => 'Nominal penyaluran harus berupa angka.',
            'nominal.min' => 'Nominal penyaluran tidak boleh kurang dari nol.',
            'status.required' => 'Status penyaluran wajib diisi.',
            'status.Illuminate\\Validation\\Rules\\Enum' => 'Status penyaluran tidak valid.',
            'tanggal_salur.date' => 'Tanggal salur harus berupa tanggal yang valid.',
        ];
    }
}
```

- [ ] **Step 5: Create the UpdateBansosDisbursementRequest.**

Create `backend/app/Http/Requests/Staff/UpdateBansosDisbursementRequest.php`:

```php
<?php

namespace App\Http\Requests\Staff;

use App\Enums\DisbursementStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateBansosDisbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'program_id' => ['sometimes', 'integer', Rule::exists('bansos_programs', 'id')],
            'individual_id' => ['sometimes', 'nullable', 'integer', Rule::exists('individuals', 'id')],
            'household_id' => ['sometimes', 'nullable', 'integer', Rule::exists('households', 'id')],
            'periode' => ['sometimes', 'string', 'max:20'],
            'nominal' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', new Enum(DisbursementStatus::class)],
            'tanggal_salur' => ['sometimes', 'nullable', 'date'],
            'metode' => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'program_id.exists' => 'Program bansos tidak ditemukan.',
            'individual_id.exists' => 'Data individu penerima tidak ditemukan.',
            'household_id.exists' => 'Data keluarga penerima tidak ditemukan.',
            'nominal.integer' => 'Nominal penyaluran harus berupa angka.',
            'nominal.min' => 'Nominal penyaluran tidak boleh kurang dari nol.',
            'status.Illuminate\\Validation\\Rules\\Enum' => 'Status penyaluran tidak valid.',
            'tanggal_salur.date' => 'Tanggal salur harus berupa tanggal yang valid.',
        ];
    }
}
```

- [ ] **Step 6: Create the BansosDisbursementController.**

Create `backend/app/Http/Controllers/Staff/BansosDisbursementController.php`:

```php
<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreBansosDisbursementRequest;
use App\Http\Requests\Staff\UpdateBansosDisbursementRequest;
use App\Http\Resources\Staff\StaffDisbursementResource;
use App\Models\BansosDisbursement;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BansosDisbursementController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = BansosDisbursement::query();

        if ($request->filled('program_id')) {
            $query->where('program_id', $request->integer('program_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('periode')) {
            $query->where('periode', $request->string('periode'));
        }

        if ($request->filled('individual_id')) {
            $query->where('individual_id', $request->integer('individual_id'));
        }

        $disbursements = $query->orderByDesc('id')->paginate(25);

        return StaffDisbursementResource::collection($disbursements);
    }

    public function show(BansosDisbursement $disbursement): StaffDisbursementResource
    {
        return new StaffDisbursementResource($disbursement);
    }

    public function store(StoreBansosDisbursementRequest $request): JsonResponse
    {
        $disbursement = BansosDisbursement::create($request->validated());

        AuditLogger::record(
            'disbursement.create',
            'BansosDisbursement',
            $disbursement->id,
            [],
            $disbursement->toArray(),
        );

        return (new StaffDisbursementResource($disbursement))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateBansosDisbursementRequest $request, BansosDisbursement $disbursement): StaffDisbursementResource
    {
        $before = $disbursement->toArray();

        $disbursement->update($request->validated());

        AuditLogger::record(
            'disbursement.update',
            'BansosDisbursement',
            $disbursement->id,
            $before,
            $disbursement->fresh()->toArray(),
        );

        return new StaffDisbursementResource($disbursement);
    }

    public function destroy(BansosDisbursement $disbursement): JsonResponse
    {
        $before = $disbursement->toArray();
        $id = $disbursement->id;

        $disbursement->delete();

        AuditLogger::record(
            'disbursement.delete',
            'BansosDisbursement',
            $id,
            $before,
            [],
        );

        return response()->json(['message' => 'Data penyaluran berhasil dihapus.']);
    }
}
```

- [ ] **Step 7: Register the routes.**

In `backend/routes/api.php`, add the import at the top with the other `use` statements:

```php
use App\Http\Controllers\Staff\BansosDisbursementController;
```

Then, inside the existing staff route group (`Route::prefix('staff')->middleware(['auth:sanctum'])->group(function () { ... })`), add:

```php
    // Bansos disbursements (penyaluran)
    Route::get('disbursements', [BansosDisbursementController::class, 'index']);
    Route::get('disbursements/{disbursement}', [BansosDisbursementController::class, 'show']);
    Route::post('disbursements', [BansosDisbursementController::class, 'store'])
        ->middleware('role:admin,operator');
    Route::put('disbursements/{disbursement}', [BansosDisbursementController::class, 'update'])
        ->middleware('role:admin,operator');
    Route::delete('disbursements/{disbursement}', [BansosDisbursementController::class, 'destroy'])
        ->middleware('role:admin,operator');
```

If the staff route group does not yet exist in `routes/api.php`, create it (without removing the existing `/api/public/*` routes):

```php
Route::prefix('staff')->middleware(['auth:sanctum'])->group(function () {
    // Bansos disbursements (penyaluran)
    Route::get('disbursements', [BansosDisbursementController::class, 'index']);
    Route::get('disbursements/{disbursement}', [BansosDisbursementController::class, 'show']);
    Route::post('disbursements', [BansosDisbursementController::class, 'store'])
        ->middleware('role:admin,operator');
    Route::put('disbursements/{disbursement}', [BansosDisbursementController::class, 'update'])
        ->middleware('role:admin,operator');
    Route::delete('disbursements/{disbursement}', [BansosDisbursementController::class, 'destroy'])
        ->middleware('role:admin,operator');
});
```

- [ ] **Step 8: Run the test and confirm it passes.**

Run from inside `backend/`:

```bash
./vendor/bin/pest tests/Feature/Staff/BansosDisbursementControllerTest.php
```

Expected: all examples pass. Pest reports `PASS Tests\Feature\Staff\BansosDisbursementControllerTest` with green checks for all 11 examples (creates, rejects-neither-link, validation, filter-by-status, filter-by-program/individual, update, delete+audit, viewer-403-create, viewer-403-update/delete, requires-auth), ending with `Tests: 11 passed`.

- [ ] **Step 9: Run the full staff feature suite to confirm no regressions.**

Run from inside `backend/`:

```bash
./vendor/bin/pest tests/Feature/Staff
```

Expected: all staff feature tests pass (`PASS`), no failures, exit code 0.

- [ ] **Step 10: Commit.**

```bash
git add app/Http/Controllers/Staff/BansosDisbursementController.php \
  app/Http/Requests/Staff/StoreBansosDisbursementRequest.php \
  app/Http/Requests/Staff/UpdateBansosDisbursementRequest.php \
  app/Http/Resources/Staff/StaffDisbursementResource.php \
  routes/api.php \
  tests/Feature/Staff/BansosDisbursementControllerTest.php
git commit -m "feat(staff): add bansos disbursement CRUD endpoints with audit logging"
```

---

### Task 9: Users management CRUD (Staff\UserController, admin only)

**Files:**
- Create: `backend/app/Http/Controllers/Staff/UserController.php`
- Create: `backend/app/Http/Requests/Staff/StoreUserRequest.php`
- Create: `backend/app/Http/Requests/Staff/UpdateUserRequest.php`
- Create: `backend/app/Http/Resources/Staff/StaffUserResource.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/Staff/UserControllerTest.php`

**Interfaces:**
- Consumes from Plan 1 / earlier tasks:
  - `App\Models\User` (cols: nama, email, password[nullable], role->UserRole, sso_sub, kelurahan_scope_id, is_break_glass, aktif; HasFactory restored + `database/factories/UserFactory.php` from Task 1 registry).
  - `App\Enums\UserRole { Admin='admin', Operator='operator', Viewer='viewer' }`.
  - `App\Support\Audit\AuditLogger::record(string $action, string $entity, ?int $entityId, array $before, array $after): AuditLog`.
  - `App\Http\Middleware\EnsureRole` (alias `role`), usage `role:admin` (Task 2).
  - Sanctum installed; `auth:sanctum` guard (Task 1); staff route group prefix `staff` middleware `['auth:sanctum']` (Task 3).
  - `App\Models\Kelurahan` (for `kelurahan_scope_id` exists rule).
- Produces for later tasks:
  - `App\Http\Controllers\Staff\UserController { index(Request): AnonymousResourceCollection; show(User): StaffUserResource; store(StoreUserRequest): JsonResponse; update(UpdateUserRequest, User): StaffUserResource; destroy(Request, User): JsonResponse }`.
  - `App\Http\Resources\Staff\StaffUserResource` (omits `password`; never serializes it).
  - Routes: `GET/POST /api/staff/users`, `GET/PUT/DELETE /api/staff/users/{user}` — all `role:admin`.

**Steps:**

- [ ] **Step 1: Write failing feature test for the full Users CRUD + authorization.**
  Create `backend/tests/Feature/Staff/UserControllerTest.php`:

```php
<?php

use App\Enums\UserRole;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

it('lets admin list users', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    User::factory()->count(3)->create(['role' => UserRole::Operator]);

    actingAs($admin, 'sanctum');

    $response = getJson('/api/staff/users');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(4);
    expect($response->json('data.0'))->not->toHaveKey('password');
});

it('lets admin create an operator user with a hashed password', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    actingAs($admin, 'sanctum');

    $response = postJson('/api/staff/users', [
        'nama' => 'Operator Baru',
        'email' => 'operator.baru@dinsos.test',
        'role' => 'operator',
        'password' => 'rahasia123',
        'aktif' => true,
    ]);

    $response->assertCreated();
    $response->assertJsonPath('data.nama', 'Operator Baru');
    $response->assertJsonPath('data.email', 'operator.baru@dinsos.test');
    $response->assertJsonPath('data.role', 'operator');
    $response->assertJsonMissingPath('data.password');

    $created = User::where('email', 'operator.baru@dinsos.test')->first();
    expect($created)->not->toBeNull();
    expect($created->password)->not->toBe('rahasia123');
    expect(Hash::check('rahasia123', $created->password))->toBeTrue();
});

it('records an audit entry on create without logging the password', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    actingAs($admin, 'sanctum');

    postJson('/api/staff/users', [
        'nama' => 'Operator Audit',
        'email' => 'operator.audit@dinsos.test',
        'role' => 'operator',
        'password' => 'rahasia123',
        'aktif' => true,
    ])->assertCreated();

    $log = \App\Models\AuditLog::where('action', 'user.create')->latest('id')->first();
    expect($log)->not->toBeNull();
    expect(json_encode($log->after))->not->toContain('rahasia123');
    expect(json_encode($log->after))->not->toContain('password');
});

it('forbids operators from the entire users resource', function () {
    $operator = User::factory()->create(['role' => UserRole::Operator]);
    $target = User::factory()->create(['role' => UserRole::Viewer]);

    actingAs($operator, 'sanctum');

    getJson('/api/staff/users')->assertForbidden();
    getJson("/api/staff/users/{$target->id}")->assertForbidden();
    postJson('/api/staff/users', [
        'nama' => 'X',
        'email' => 'x@dinsos.test',
        'role' => 'viewer',
    ])->assertForbidden();
    putJson("/api/staff/users/{$target->id}", ['nama' => 'Y'])->assertForbidden();
    deleteJson("/api/staff/users/{$target->id}")->assertForbidden();
});

it('rejects unauthenticated access to users', function () {
    getJson('/api/staff/users')->assertUnauthorized();
});

it('validates store payload in Bahasa Indonesia', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    actingAs($admin, 'sanctum');

    $response = postJson('/api/staff/users', [
        'nama' => '',
        'email' => 'bukan-email',
        'role' => 'superadmin',
        'password' => '123',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['nama', 'email', 'role', 'password']);
    expect($response->json('errors.nama.0'))->toBe('Nama wajib diisi.');
    expect($response->json('errors.email.0'))->toBe('Format email tidak valid.');
    expect($response->json('errors.role.0'))->toBe('Peran yang dipilih tidak valid.');
    expect($response->json('errors.password.0'))->toBe('Kata sandi minimal 8 karakter.');
});

it('rejects a duplicate email on create', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    User::factory()->create(['email' => 'dipakai@dinsos.test']);

    actingAs($admin, 'sanctum');

    $response = postJson('/api/staff/users', [
        'nama' => 'Duplikat',
        'email' => 'dipakai@dinsos.test',
        'role' => 'operator',
        'password' => 'rahasia123',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['email']);
    expect($response->json('errors.email.0'))->toBe('Email sudah digunakan.');
});

it('lets admin update role and aktif and records an audit entry', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $target = User::factory()->create([
        'role' => UserRole::Viewer,
        'aktif' => true,
    ]);

    actingAs($admin, 'sanctum');

    $response = putJson("/api/staff/users/{$target->id}", [
        'role' => 'operator',
        'aktif' => false,
    ]);

    $response->assertOk();
    $response->assertJsonPath('data.role', 'operator');
    $response->assertJsonPath('data.aktif', false);

    $target->refresh();
    expect($target->role)->toBe(UserRole::Operator);
    expect($target->aktif)->toBeFalse();

    $log = \App\Models\AuditLog::where('action', 'user.update')
        ->where('entity_id', $target->id)
        ->latest('id')->first();
    expect($log)->not->toBeNull();
});

it('keeps the existing password when update omits it', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $target = User::factory()->create([
        'role' => UserRole::Viewer,
        'password' => Hash::make('lamasandi'),
    ]);

    actingAs($admin, 'sanctum');

    putJson("/api/staff/users/{$target->id}", ['nama' => 'Nama Baru'])->assertOk();

    $target->refresh();
    expect(Hash::check('lamasandi', $target->password))->toBeTrue();
});

it('hashes a new password on update when provided', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $target = User::factory()->create(['role' => UserRole::Viewer]);

    actingAs($admin, 'sanctum');

    putJson("/api/staff/users/{$target->id}", ['password' => 'sandibaru1'])->assertOk();

    $target->refresh();
    expect(Hash::check('sandibaru1', $target->password))->toBeTrue();
});

it('lets admin delete another user and records an audit entry', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $target = User::factory()->create(['role' => UserRole::Operator]);

    actingAs($admin, 'sanctum');

    deleteJson("/api/staff/users/{$target->id}")->assertNoContent();

    expect(User::find($target->id))->toBeNull();

    $log = \App\Models\AuditLog::where('action', 'user.delete')
        ->where('entity_id', $target->id)
        ->latest('id')->first();
    expect($log)->not->toBeNull();
});

it('forbids an admin from deleting their own account with a Bahasa message', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    actingAs($admin, 'sanctum');

    $response = deleteJson("/api/staff/users/{$admin->id}");

    $response->assertUnprocessable();
    expect($response->json('message'))->toBe('Anda tidak dapat menghapus akun Anda sendiri.');
    expect(User::find($admin->id))->not->toBeNull();
});
```

- [ ] **Step 2: Run the test and confirm it fails (no controller/routes yet).**
  Run from inside `backend/`:
  ```
  php artisan test tests/Feature/Staff/UserControllerTest.php
  ```
  Expected: the suite fails. The first failures are HTTP 404 (routes `/api/staff/users` not defined → `assertOk`/`assertCreated` get `404`), e.g. `Expected response status code [200] but received 404.` No PHP fatal — classes are only referenced via HTTP routing.

- [ ] **Step 3: Create the `StaffUserResource` that never serializes the password.**
  Create `backend/app/Http/Resources/Staff/StaffUserResource.php`:

```php
<?php

namespace App\Http\Resources\Staff;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class StaffUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'email' => $this->email,
            'role' => $this->role->value,
            'kelurahan_scope_id' => $this->kelurahan_scope_id,
            'is_break_glass' => (bool) $this->is_break_glass,
            'aktif' => (bool) $this->aktif,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
```

- [ ] **Step 4: Create the `StoreUserRequest` with Bahasa validation messages.**
  Create `backend/app/Http/Requests/Staff/StoreUserRequest.php`:

```php
<?php

namespace App\Http\Requests\Staff;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', new Enum(UserRole::class)],
            'password' => ['nullable', 'string', 'min:8'],
            'aktif' => ['sometimes', 'boolean'],
            'kelurahan_scope_id' => ['nullable', 'integer', Rule::exists('kelurahans', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama wajib diisi.',
            'nama.max' => 'Nama maksimal 255 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah digunakan.',
            'role.required' => 'Peran wajib diisi.',
            'role.Illuminate\\Validation\\Rules\\Enum' => 'Peran yang dipilih tidak valid.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'aktif.boolean' => 'Status aktif tidak valid.',
            'kelurahan_scope_id.exists' => 'Kelurahan yang dipilih tidak ditemukan.',
        ];
    }
}
```

- [ ] **Step 5: Create the `UpdateUserRequest` (all fields optional, email-unique ignores self).**
  Create `backend/app/Http/Requests/Staff/UpdateUserRequest.php`:

```php
<?php

namespace App\Http\Requests\Staff;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $userId = $this->route('user')?->id;

        return [
            'nama' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'role' => ['sometimes', 'required', new Enum(UserRole::class)],
            'password' => ['sometimes', 'nullable', 'string', 'min:8'],
            'aktif' => ['sometimes', 'boolean'],
            'kelurahan_scope_id' => ['sometimes', 'nullable', 'integer', Rule::exists('kelurahans', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama wajib diisi.',
            'nama.max' => 'Nama maksimal 255 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah digunakan.',
            'role.required' => 'Peran wajib diisi.',
            'role.Illuminate\\Validation\\Rules\\Enum' => 'Peran yang dipilih tidak valid.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'aktif.boolean' => 'Status aktif tidak valid.',
            'kelurahan_scope_id.exists' => 'Kelurahan yang dipilih tidak ditemukan.',
        ];
    }
}
```

- [ ] **Step 6: Create the `UserController` with audit logging that never includes the password.**
  Create `backend/app/Http/Controllers/Staff/UserController.php`:

```php
<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreUserRequest;
use App\Http\Requests\Staff\UpdateUserRequest;
use App\Http\Resources\Staff\StaffUserResource;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return StaffUserResource::collection(
            User::query()->orderBy('id')->get()
        );
    }

    public function show(User $user): StaffUserResource
    {
        return new StaffUserResource($user);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = new User();
        $user->nama = $data['nama'];
        $user->email = $data['email'];
        $user->role = $data['role'];
        $user->aktif = $data['aktif'] ?? true;
        $user->kelurahan_scope_id = $data['kelurahan_scope_id'] ?? null;

        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        AuditLogger::record('user.create', 'user', $user->id, [], $this->auditSnapshot($user));

        return (new StaffUserResource($user))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateUserRequest $request, User $user): StaffUserResource
    {
        $data = $request->validated();
        $before = $this->auditSnapshot($user);

        if (array_key_exists('nama', $data)) {
            $user->nama = $data['nama'];
        }
        if (array_key_exists('email', $data)) {
            $user->email = $data['email'];
        }
        if (array_key_exists('role', $data)) {
            $user->role = $data['role'];
        }
        if (array_key_exists('aktif', $data)) {
            $user->aktif = $data['aktif'];
        }
        if (array_key_exists('kelurahan_scope_id', $data)) {
            $user->kelurahan_scope_id = $data['kelurahan_scope_id'];
        }
        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        AuditLogger::record('user.update', 'user', $user->id, $before, $this->auditSnapshot($user));

        return new StaffUserResource($user);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()->id === $user->id) {
            return response()->json([
                'message' => 'Anda tidak dapat menghapus akun Anda sendiri.',
                'errors' => [],
            ], 422);
        }

        $before = $this->auditSnapshot($user);
        $id = $user->id;
        $user->delete();

        AuditLogger::record('user.delete', 'user', $id, $before, []);

        return response()->json(null, 204);
    }

    /**
     * Audit snapshot that NEVER includes the password hash or plaintext.
     *
     * @return array<string, mixed>
     */
    private function auditSnapshot(User $user): array
    {
        return [
            'id' => $user->id,
            'nama' => $user->nama,
            'email' => $user->email,
            'role' => $user->role->value,
            'kelurahan_scope_id' => $user->kelurahan_scope_id,
            'is_break_glass' => (bool) $user->is_break_glass,
            'aktif' => (bool) $user->aktif,
        ];
    }
}
```

- [ ] **Step 7: Register the admin-only Users routes inside the staff group.**
  In `backend/routes/api.php`, add the Users resource routes inside the existing `Route::prefix('staff')->middleware(['auth:sanctum'])->group(...)`. Add the import near the other Staff controller imports:

```php
use App\Http\Controllers\Staff\UserController;
```

  And inside the staff group body, add:

```php
    Route::middleware('role:admin')->group(function () {
        Route::get('users', [UserController::class, 'index']);
        Route::post('users', [UserController::class, 'store']);
        Route::get('users/{user}', [UserController::class, 'show']);
        Route::put('users/{user}', [UserController::class, 'update']);
        Route::delete('users/{user}', [UserController::class, 'destroy']);
    });
```

- [ ] **Step 8: Run the test and confirm everything passes.**
  Run from inside `backend/`:
  ```
  php artisan test tests/Feature/Staff/UserControllerTest.php
  ```
  Expected: all examples pass, e.g. `Tests:  13 passed` with `PASS  Tests\Feature\Staff\UserControllerTest` (includes list, create-hashed, audit-no-password, operator-403 on whole resource, unauthenticated-401, Bahasa validation, duplicate email, update role+aktif, password-kept-on-omit, password-hashed-on-update, delete, self-delete-422).

- [ ] **Step 9: Run the full suite to confirm no regressions.**
  Run from inside `backend/`:
  ```
  php artisan test
  ```
  Expected: green suite, `Tests:  ... passed`, including Plan 1 public-endpoint tests and earlier Plan 2 tasks; no failures introduced by the new routes/middleware.

- [ ] **Step 10: Commit the task.**
  Run from inside `backend/`:
  ```
  git add app/Http/Controllers/Staff/UserController.php app/Http/Requests/Staff/StoreUserRequest.php app/Http/Requests/Staff/UpdateUserRequest.php app/Http/Resources/Staff/StaffUserResource.php routes/api.php tests/Feature/Staff/UserControllerTest.php
  git commit -m "feat(staff): admin-only user management CRUD with audit logging

Add Staff\UserController (index/show/store/update/destroy) behind role:admin,
StaffUserResource that never serializes the password, Store/UpdateUserRequest
with Bahasa validation, self-delete guard (422), and audit logging on writes
(user.create/update/delete) that excludes the password.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
  ```

---

### Task 10: Import HTTP endpoints (Staff\ImportController)

**Files:**
- Create: `backend/app/Http/Controllers/Staff/ImportController.php`
- Create: `backend/app/Http/Requests/Staff/StoreImportRequest.php`
- Create: `backend/app/Http/Requests/Staff/StageImportRequest.php`
- Create: `backend/app/Http/Resources/Staff/StaffImportBatchResource.php`
- Create: `backend/app/Http/Resources/Staff/StaffImportRowResource.php`
- Modify: `backend/routes/api.php` (add staff import routes under the existing `auth:sanctum` staff group)
- Test: `backend/tests/Feature/Staff/ImportControllerTest.php`

**Interfaces:**
- Consumes from Plan 1 (verified real signatures):
  - `App\Actions\Import\StageImport::handle(App\Models\ImportBatch $batch, App\Services\Import\DataSourceAdapter $adapter): App\Models\ImportBatch` (sets `total_rows/ok_rows/error_rows`, status `Preview`, creates `ImportRow` rows).
  - `App\Services\Import\ExcelImportAdapter::__construct(string $path, App\Enums\ImportJenis $jenis, array $mapping)` (mapping = field => CSV header).
  - `App\Services\Import\ImportCommitter::commit(App\Models\ImportBatch $batch): void` (sets status `Committed`, writes error report, logs `import.commit`).
  - `App\Jobs\CommitImportJob::__construct(App\Models\ImportBatch $batch)` (dispatchable, `ShouldQueue`).
  - `App\Models\ImportBatch` (table `imports`; fillable `file,jenis,uploader_id,status,total_rows,ok_rows,error_rows,error_report`; casts `jenis`→`ImportJenis`, `status`→`ImportStatus`; `rows()` hasMany on `import_id`).
  - `App\Models\ImportRow` (table `import_rows`; `import_id,row_no,raw_json[array],errors[array],is_valid[bool]`).
  - `App\Enums\ImportJenis{Bansos,Desil,Difabel}`, `App\Enums\ImportStatus{Uploaded,Validating,Preview,Committed,Failed}`.
  - `App\Support\Audit\AuditLogger::record(string $action, string $entity, ?int $entityId, array $before, array $after): App\Models\AuditLog`.
- Consumes from earlier Plan 2 tasks: Sanctum (`HasApiTokens` on `User`, Task 1); `EnsureRole` middleware alias `role` (Task 2); staff route group `prefix('staff')->middleware('auth:sanctum')` (Task 3); `UserFactory` with `nama/role/aktif` (Task 9); `actingAs($user, 'sanctum')` pattern.
- Produces for later tasks / clients:
  - `POST /api/staff/imports` → 201 `{data: StaffImportBatchResource}` (file stored, status `Uploaded`).
  - `POST /api/staff/imports/{batch}/stage` → 200 `{data: StaffImportBatchResource}` with counts, status `Preview`.
  - `GET /api/staff/imports/{batch}` → 200 `{data: batch, rows: paginated StaffImportRowResource}`.
  - `GET /api/staff/imports` → 200 paginated `StaffImportBatchResource` collection.
  - `POST /api/staff/imports/{batch}/commit` → 202 `{message, data: StaffImportBatchResource}`.

---

- [ ] **Step 1: Write the failing feature test for the import HTTP endpoints.**
  Create `backend/tests/Feature/Staff/ImportControllerTest.php`:
  ```php
  <?php

  use App\Enums\ImportJenis;
  use App\Enums\ImportStatus;
  use App\Enums\UserRole;
  use App\Jobs\CommitImportJob;
  use App\Models\ImportBatch;
  use App\Models\ImportRow;
  use App\Models\Kecamatan;
  use App\Models\Kelurahan;
  use App\Models\User;
  use Illuminate\Foundation\Testing\RefreshDatabase;
  use Illuminate\Http\UploadedFile;
  use Illuminate\Support\Facades\Queue;
  use Illuminate\Support\Facades\Storage;

  use function Pest\Laravel\actingAs;
  use function Pest\Laravel\getJson;
  use function Pest\Laravel\postJson;

  uses(RefreshDatabase::class);

  function bansosCsvFile(): UploadedFile
  {
      $csv = "nik,nama,tgl_lahir,desil,kelurahan\n"
          . "1234567890123456,Budi Santoso,1990-01-01,3,Bontang Kuala\n"
          . "2234567890123456,Siti Aminah,1985-05-12,7,Bontang Kuala\n"
          . "999,Data Salah,1990-01-01,3,Bontang Kuala\n";

      return UploadedFile::fake()->createWithContent('bansos.csv', $csv);
  }

  function importMapping(): array
  {
      return [
          'nik' => 'nik',
          'nama' => 'nama',
          'tgl_lahir' => 'tgl_lahir',
          'desil' => 'desil',
          'kelurahan' => 'kelurahan',
      ];
  }

  function seedKelurahan(): void
  {
      $kec = Kecamatan::create(['nama' => 'Bontang Utara']);
      Kelurahan::create(['kecamatan_id' => $kec->id, 'nama' => 'Bontang Kuala']);
  }

  it('mengunggah file membuat ImportBatch status Uploaded dan menyimpan file', function () {
      Storage::fake('local');
      $operator = User::factory()->create(['role' => UserRole::Operator]);

      $response = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
          'file' => bansosCsvFile(),
          'jenis' => 'bansos',
          'mapping' => importMapping(),
      ]);

      $response->assertCreated()
          ->assertJsonPath('data.jenis', 'bansos')
          ->assertJsonPath('data.status', 'uploaded')
          ->assertJsonPath('data.uploader_id', $operator->id);

      $batch = ImportBatch::firstOrFail();
      expect($batch->status)->toBe(ImportStatus::Uploaded)
          ->and($batch->jenis)->toBe(ImportJenis::Bansos);
      Storage::disk('local')->assertExists($batch->file);
  });

  it('menolak unggah file tanpa jenis dengan pesan Bahasa Indonesia', function () {
      Storage::fake('local');
      $operator = User::factory()->create(['role' => UserRole::Operator]);

      $response = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
          'file' => bansosCsvFile(),
      ]);

      $response->assertStatus(422)
          ->assertJsonPath('errors.jenis.0', 'Jenis impor wajib diisi.');
  });

  it('stage menghasilkan preview dengan hitungan 2 ok / 1 error', function () {
      Storage::fake('local');
      seedKelurahan();
      $operator = User::factory()->create(['role' => UserRole::Operator]);

      $upload = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
          'file' => bansosCsvFile(),
          'jenis' => 'bansos',
          'mapping' => importMapping(),
      ])->assertCreated();

      $batchId = $upload->json('data.id');

      $response = actingAs($operator, 'sanctum')
          ->postJson("/api/staff/imports/{$batchId}/stage");

      $response->assertOk()
          ->assertJsonPath('data.status', 'preview')
          ->assertJsonPath('data.total_rows', 3)
          ->assertJsonPath('data.ok_rows', 2)
          ->assertJsonPath('data.error_rows', 1);

      expect(ImportRow::where('import_id', $batchId)->count())->toBe(3);
  });

  it('endpoint preview mengembalikan baris beserta error', function () {
      Storage::fake('local');
      seedKelurahan();
      $operator = User::factory()->create(['role' => UserRole::Operator]);

      $batchId = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
          'file' => bansosCsvFile(),
          'jenis' => 'bansos',
          'mapping' => importMapping(),
      ])->json('data.id');

      actingAs($operator, 'sanctum')->postJson("/api/staff/imports/{$batchId}/stage")->assertOk();

      $response = actingAs($operator, 'sanctum')->getJson("/api/staff/imports/{$batchId}");

      $response->assertOk()
          ->assertJsonPath('data.id', $batchId)
          ->assertJsonPath('data.error_rows', 1)
          ->assertJsonCount(3, 'rows.data');

      $errors = collect($response->json('rows.data'))->pluck('errors')->flatten()->all();
      expect($errors)->toContain('NIK harus 16 digit angka.');
  });

  it('list mengembalikan koleksi batch terpaginasi', function () {
      $viewer = User::factory()->create(['role' => UserRole::Viewer]);
      ImportBatch::create([
          'file' => 'imports/a.csv', 'jenis' => ImportJenis::Bansos,
          'status' => ImportStatus::Uploaded, 'total_rows' => 0, 'ok_rows' => 0, 'error_rows' => 0,
      ]);
      ImportBatch::create([
          'file' => 'imports/b.csv', 'jenis' => ImportJenis::Desil,
          'status' => ImportStatus::Committed, 'total_rows' => 5, 'ok_rows' => 5, 'error_rows' => 0,
      ]);

      $response = actingAs($viewer, 'sanctum')->getJson('/api/staff/imports');

      $response->assertOk()
          ->assertJsonCount(2, 'data')
          ->assertJsonStructure(['data', 'links', 'meta']);
  });

  it('commit mengirim CommitImportJob ke antrian dan mengembalikan 202', function () {
      Queue::fake();
      seedKelurahan();
      $operator = User::factory()->create(['role' => UserRole::Operator]);

      $batch = ImportBatch::create([
          'file' => 'imports/c.csv', 'jenis' => ImportJenis::Bansos,
          'status' => ImportStatus::Preview, 'total_rows' => 3, 'ok_rows' => 2, 'error_rows' => 1,
      ]);

      $response = actingAs($operator, 'sanctum')
          ->postJson("/api/staff/imports/{$batch->id}/commit");

      $response->assertAccepted()
          ->assertJsonPath('message', 'Commit impor sedang diproses.')
          ->assertJsonPath('data.id', $batch->id);

      Queue::assertPushed(CommitImportJob::class, function (CommitImportJob $job) use ($batch) {
          return $job->batch->id === $batch->id;
      });
  });

  it('mencatat audit import.upload saat unggah file', function () {
      Storage::fake('local');
      $operator = User::factory()->create(['role' => UserRole::Operator]);

      actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
          'file' => bansosCsvFile(),
          'jenis' => 'bansos',
          'mapping' => importMapping(),
      ])->assertCreated();

      $this->assertDatabaseHas('audit_logs', [
          'action' => 'import.upload',
          'entity' => 'imports',
      ]);
  });

  it('mencatat audit import.stage saat stage', function () {
      Storage::fake('local');
      seedKelurahan();
      $operator = User::factory()->create(['role' => UserRole::Operator]);

      $batchId = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
          'file' => bansosCsvFile(),
          'jenis' => 'bansos',
          'mapping' => importMapping(),
      ])->json('data.id');

      actingAs($operator, 'sanctum')->postJson("/api/staff/imports/{$batchId}/stage")->assertOk();

      $this->assertDatabaseHas('audit_logs', [
          'action' => 'import.stage',
          'entity' => 'imports',
          'entity_id' => $batchId,
      ]);
  });

  it('viewer mendapat 403 saat mencoba mengunggah file', function () {
      Storage::fake('local');
      $viewer = User::factory()->create(['role' => UserRole::Viewer]);

      actingAs($viewer, 'sanctum')->postJson('/api/staff/imports', [
          'file' => bansosCsvFile(),
          'jenis' => 'bansos',
          'mapping' => importMapping(),
      ])->assertForbidden();
  });

  it('viewer mendapat 403 saat mencoba commit', function () {
      $viewer = User::factory()->create(['role' => UserRole::Viewer]);
      $batch = ImportBatch::create([
          'file' => 'imports/d.csv', 'jenis' => ImportJenis::Bansos,
          'status' => ImportStatus::Preview, 'total_rows' => 1, 'ok_rows' => 1, 'error_rows' => 0,
      ]);

      actingAs($viewer, 'sanctum')->postJson("/api/staff/imports/{$batch->id}/commit")
          ->assertForbidden();
  });

  it('menolak akses anonim ke daftar impor', function () {
      getJson('/api/staff/imports')->assertUnauthorized();
  });
  ```

- [ ] **Step 2: Run the test and confirm it fails (controller/routes do not exist yet).**
  Run from inside `backend/`:
  ```
  ./vendor/bin/pest tests/Feature/Staff/ImportControllerTest.php
  ```
  Expected failure: the suite errors / fails with HTTP 404 (route `/api/staff/imports` not defined) producing assertion mismatches like `Failed asserting that 404 is identical to 201`, because `App\Http\Controllers\Staff\ImportController` and the routes do not exist yet.

- [ ] **Step 3: Create the `StoreImportRequest` form request with Bahasa validation messages.**
  Create `backend/app/Http/Requests/Staff/StoreImportRequest.php`:
  ```php
  <?php

  namespace App\Http\Requests\Staff;

  use App\Enums\ImportJenis;
  use Illuminate\Foundation\Http\FormRequest;
  use Illuminate\Validation\Rule;
  use Illuminate\Validation\Rules\Enum;

  class StoreImportRequest extends FormRequest
  {
      public function authorize(): bool
      {
          return true;
      }

      /**
       * @return array<string, mixed>
       */
      public function rules(): array
      {
          return [
              'file' => ['required', 'file', 'mimes:csv,txt', 'max:20480'],
              'jenis' => ['required', new Enum(ImportJenis::class)],
              'mapping' => ['nullable', 'array'],
              'mapping.*' => ['string'],
          ];
      }

      /**
       * @return array<string, string>
       */
      public function messages(): array
      {
          return [
              'file.required' => 'Berkas impor wajib diunggah.',
              'file.file' => 'Berkas impor tidak valid.',
              'file.mimes' => 'Berkas impor harus berformat CSV.',
              'file.max' => 'Ukuran berkas impor maksimal 20 MB.',
              'jenis.required' => 'Jenis impor wajib diisi.',
              'jenis.Illuminate\\Validation\\Rules\\Enum' => 'Jenis impor tidak valid.',
              'mapping.array' => 'Pemetaan kolom harus berupa objek.',
          ];
      }

      public function jenis(): ImportJenis
      {
          return ImportJenis::from((string) $this->input('jenis'));
      }

      /**
       * @return array<string, string>
       */
      public function mapping(): array
      {
          /** @var array<string, string> $mapping */
          $mapping = $this->input('mapping', []);

          return $mapping;
      }
  }
  ```

- [ ] **Step 4: Create the `StageImportRequest` form request.**
  Create `backend/app/Http/Requests/Staff/StageImportRequest.php`:
  ```php
  <?php

  namespace App\Http\Requests\Staff;

  use Illuminate\Foundation\Http\FormRequest;

  class StageImportRequest extends FormRequest
  {
      public function authorize(): bool
      {
          return true;
      }

      /**
       * @return array<string, mixed>
       */
      public function rules(): array
      {
          return [
              'mapping' => ['nullable', 'array'],
              'mapping.*' => ['string'],
          ];
      }

      /**
       * @return array<string, string>
       */
      public function messages(): array
      {
          return [
              'mapping.array' => 'Pemetaan kolom harus berupa objek.',
          ];
      }

      /**
       * @return array<string, string>
       */
      public function mapping(): array
      {
          /** @var array<string, string> $mapping */
          $mapping = $this->input('mapping', []);

          return $mapping;
      }
  }
  ```

- [ ] **Step 5: Create the `StaffImportBatchResource`.**
  Create `backend/app/Http/Resources/Staff/StaffImportBatchResource.php`:
  ```php
  <?php

  namespace App\Http\Resources\Staff;

  use App\Models\ImportBatch;
  use Illuminate\Http\Request;
  use Illuminate\Http\Resources\Json\JsonResource;

  /**
   * @mixin ImportBatch
   */
  class StaffImportBatchResource extends JsonResource
  {
      /**
       * @return array<string, mixed>
       */
      public function toArray(Request $request): array
      {
          return [
              'id' => $this->id,
              'file' => $this->file,
              'jenis' => $this->jenis->value,
              'status' => $this->status->value,
              'uploader_id' => $this->uploader_id,
              'total_rows' => $this->total_rows,
              'ok_rows' => $this->ok_rows,
              'error_rows' => $this->error_rows,
              'error_report' => $this->error_report,
              'created_at' => $this->created_at?->toIso8601String(),
              'updated_at' => $this->updated_at?->toIso8601String(),
          ];
      }
  }
  ```

- [ ] **Step 6: Create the `StaffImportRowResource`.**
  Create `backend/app/Http/Resources/Staff/StaffImportRowResource.php`:
  ```php
  <?php

  namespace App\Http\Resources\Staff;

  use App\Models\ImportRow;
  use Illuminate\Http\Request;
  use Illuminate\Http\Resources\Json\JsonResource;

  /**
   * @mixin ImportRow
   */
  class StaffImportRowResource extends JsonResource
  {
      /**
       * @return array<string, mixed>
       */
      public function toArray(Request $request): array
      {
          return [
              'id' => $this->id,
              'import_id' => $this->import_id,
              'row_no' => $this->row_no,
              'raw_json' => $this->raw_json,
              'errors' => $this->errors ?? [],
              'is_valid' => $this->is_valid,
          ];
      }
  }
  ```

- [ ] **Step 7: Create the `ImportController` wiring StageImport + CommitImportJob + AuditLogger.**
  Create `backend/app/Http/Controllers/Staff/ImportController.php`:
  ```php
  <?php

  namespace App\Http\Controllers\Staff;

  use App\Actions\Import\StageImport;
  use App\Http\Controllers\Controller;
  use App\Http\Requests\Staff\StageImportRequest;
  use App\Http\Requests\Staff\StoreImportRequest;
  use App\Http\Resources\Staff\StaffImportBatchResource;
  use App\Http\Resources\Staff\StaffImportRowResource;
  use App\Jobs\CommitImportJob;
  use App\Models\ImportBatch;
  use App\Services\Import\ExcelImportAdapter;
  use App\Support\Audit\AuditLogger;
  use Illuminate\Http\JsonResponse;
  use Illuminate\Http\Request;
  use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
  use Illuminate\Support\Facades\Storage;

  class ImportController extends Controller
  {
      public function index(Request $request): AnonymousResourceCollection
      {
          $batches = ImportBatch::query()
              ->orderByDesc('id')
              ->paginate((int) $request->integer('per_page', 15));

          return StaffImportBatchResource::collection($batches);
      }

      public function show(Request $request, ImportBatch $batch): JsonResponse
      {
          $rows = $batch->rows()
              ->orderBy('row_no')
              ->paginate((int) $request->integer('per_page', 25));

          return response()->json([
              'data' => (new StaffImportBatchResource($batch))->resolve($request),
              'rows' => StaffImportRowResource::collection($rows)->response()->getData(true),
          ]);
      }

      public function store(StoreImportRequest $request): JsonResponse
      {
          $path = $request->file('file')->store('imports', 'local');

          $batch = ImportBatch::create([
              'file' => $path,
              'jenis' => $request->jenis(),
              'uploader_id' => $request->user()?->id,
              'status' => \App\Enums\ImportStatus::Uploaded,
              'total_rows' => 0,
              'ok_rows' => 0,
              'error_rows' => 0,
          ]);

          if ($request->mapping() !== []) {
              Storage::disk('local')->put(
                  'imports/mappings/batch-'.$batch->id.'.json',
                  json_encode($request->mapping(), JSON_UNESCAPED_UNICODE),
              );
          }

          AuditLogger::record(
              'import.upload',
              'imports',
              $batch->id,
              [],
              [
                  'file' => $path,
                  'jenis' => $batch->jenis->value,
                  'uploader_id' => $batch->uploader_id,
              ],
          );

          return (new StaffImportBatchResource($batch))
              ->response()
              ->setStatusCode(201);
      }

      public function stage(StageImportRequest $request, ImportBatch $batch, StageImport $stageImport): JsonResponse
      {
          $batch->rows()->delete();

          $mapping = $request->mapping() !== []
              ? $request->mapping()
              : $this->storedMapping($batch);

          $absolutePath = Storage::disk('local')->path($batch->file);
          $adapter = new ExcelImportAdapter($absolutePath, $batch->jenis, $mapping);

          $batch = $stageImport->handle($batch, $adapter);

          AuditLogger::record(
              'import.stage',
              'imports',
              $batch->id,
              [],
              [
                  'total_rows' => $batch->total_rows,
                  'ok_rows' => $batch->ok_rows,
                  'error_rows' => $batch->error_rows,
              ],
          );

          return (new StaffImportBatchResource($batch))->response();
      }

      public function commit(Request $request, ImportBatch $batch): JsonResponse
      {
          CommitImportJob::dispatch($batch);

          return response()->json([
              'message' => 'Commit impor sedang diproses.',
              'data' => (new StaffImportBatchResource($batch))->resolve($request),
          ], 202);
      }

      /**
       * @return array<string, string>
       */
      private function storedMapping(ImportBatch $batch): array
      {
          $mappingPath = 'imports/mappings/batch-'.$batch->id.'.json';

          if (! Storage::disk('local')->exists($mappingPath)) {
              return [];
          }

          /** @var array<string, string> $decoded */
          $decoded = json_decode((string) Storage::disk('local')->get($mappingPath), true) ?? [];

          return $decoded;
      }
  }
  ```

- [ ] **Step 8: Register the staff import routes in `routes/api.php`.**
  Add the import controller import and a staff route group. In `backend/routes/api.php`, add below the existing `use App\Http\Controllers\Public\PublicController;` line:
  ```php
  use App\Http\Controllers\Staff\ImportController;
  ```
  and append after the existing `public` route group:
  ```php
  Route::prefix('staff')->middleware('auth:sanctum')->group(function () {
      Route::get('/imports', [ImportController::class, 'index']);
      Route::get('/imports/{batch}', [ImportController::class, 'show']);

      Route::middleware('role:admin,operator')->group(function () {
          Route::post('/imports', [ImportController::class, 'store']);
          Route::post('/imports/{batch}/stage', [ImportController::class, 'stage']);
          Route::post('/imports/{batch}/commit', [ImportController::class, 'commit']);
      });
  });
  ```

- [ ] **Step 9: Run the test and confirm all cases pass.**
  Run from inside `backend/`:
  ```
  ./vendor/bin/pest tests/Feature/Staff/ImportControllerTest.php
  ```
  Expected output: green run, e.g. `Tests: 12 passed` with `PASS Tests\Feature\Staff\ImportControllerTest` covering upload→Uploaded, validation 422 (`jenis` Bahasa message), stage 2 ok / 1 error, preview rows+errors, list pagination, commit 202 + `Queue::assertPushed(CommitImportJob)`, `import.upload`/`import.stage` audit rows, viewer 403 on upload and commit, and 401 anonymous.

- [ ] **Step 10: Run the full suite to confirm no regressions to public/import services.**
  Run from inside `backend/`:
  ```
  ./vendor/bin/pest
  ```
  Expected output: all tests pass (including Plan 1 `tests/Feature/Import/*` and `tests/Feature/Public/*` untouched), e.g. `Tests: N passed`.

- [ ] **Step 11: Commit the work.**
  Run from inside `backend/`:
  ```
  git add app/Http/Controllers/Staff/ImportController.php app/Http/Requests/Staff/StoreImportRequest.php app/Http/Requests/Staff/StageImportRequest.php app/Http/Resources/Staff/StaffImportBatchResource.php app/Http/Resources/Staff/StaffImportRowResource.php routes/api.php tests/Feature/Staff/ImportControllerTest.php
  git commit -m "feat(staff): add import HTTP endpoints (upload, stage, preview, commit)"
  ```

---

### Task 11: Staff dashboard endpoint (Staff\DashboardController)

**Files:**
- Create: `backend/app/Http/Controllers/Staff/DashboardController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/Staff/DashboardTest.php`

**Interfaces:**
- Consumes from Plan 1: `App\Services\AggregationService { summary():array; penerimaPerKelurahan():array; distribusiDesil():array; difabelPerJenis():array; totalDana():int }`.
- Consumes from earlier Plan 2 tasks: `auth:sanctum` guard + `staff` route group (Task 2/3), `database/factories/UserFactory.php` with `HasFactory` on `App\Models\User` (Task 1).
- Consumes Plan 1 models/enums: `App\Models\{Kecamatan,Kelurahan,Household,Individual,Disability,BansosProgram,BansosDisbursement}`, `App\Enums\{DisabilityType,DisabilityLevel,BansosJenis,SumberDana,DisbursementStatus}`.
- Produces for later tasks / clients: route `GET /api/staff/dashboard` returning JSON envelope `{ summary, penerima_per_kelurahan, distribusi_desil, difabel_per_jenis, total_dana }`. No row-level PII.

**Steps:**

- [ ] **Step 1: Write the failing feature test.**
  Create `backend/tests/Feature/Staff/DashboardTest.php` with the full content below.

```php
<?php

use App\Enums\BansosJenis;
use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use App\Enums\DisbursementStatus;
use App\Enums\SumberDana;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Disability;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

function seedDashboardDataset(): Kelurahan
{
    $kecamatan = Kecamatan::create(['nama' => 'Bontang Utara']);
    $kelurahan = Kelurahan::create([
        'kecamatan_id' => $kecamatan->id,
        'nama' => 'Guntung',
    ]);

    $household = Household::create([
        'no_kk' => '6474010101010001',
        'alamat' => 'Jl. Mawar No. 1',
        'kelurahan_id' => $kelurahan->id,
        'desil' => 1,
    ]);

    $individual = Individual::create([
        'nik' => '6474010101010001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
        'jenis_kelamin' => 'L',
        'household_id' => $household->id,
        'hubungan_keluarga' => 'kepala',
        'is_difabel' => true,
    ]);

    Disability::create([
        'individual_id' => $individual->id,
        'jenis' => DisabilityType::Fisik,
        'tingkat' => DisabilityLevel::Sedang,
        'keterangan' => 'sintetis',
    ]);

    $program = BansosProgram::create([
        'nama' => 'PKH 2026',
        'jenis' => BansosJenis::Pkh,
        'sumber_dana' => SumberDana::Apbn,
        'periode_mulai' => '2026-01-01',
        'aktif' => true,
    ]);

    BansosDisbursement::create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'household_id' => $household->id,
        'periode' => '2026-01',
        'nominal' => 750000,
        'status' => DisbursementStatus::Disalurkan,
        'tanggal_salur' => '2026-01-15',
        'metode' => 'transfer',
    ]);

    return $kelurahan;
}

it('returns the full aggregate dashboard for authenticated staff', function () {
    seedDashboardDataset();
    $staff = User::factory()->create();

    $response = actingAs($staff, 'sanctum')->getJson('/api/staff/dashboard');

    $response->assertOk()
        ->assertJsonStructure([
            'summary',
            'penerima_per_kelurahan',
            'distribusi_desil',
            'difabel_per_jenis',
            'total_dana',
        ]);

    expect($response->json('total_dana'))->toBe(750000);
    expect($response->json('summary'))->toBeArray()->not->toBeEmpty();
    expect($response->json('penerima_per_kelurahan'))->toBeArray()->not->toBeEmpty();
    expect($response->json('distribusi_desil'))->toBeArray()->not->toBeEmpty();
    expect($response->json('difabel_per_jenis'))->toBeArray()->not->toBeEmpty();
});

it('does not expose row-level PII in the dashboard payload', function () {
    seedDashboardDataset();
    $staff = User::factory()->create();

    $response = actingAs($staff, 'sanctum')->getJson('/api/staff/dashboard');

    $response->assertOk();
    $body = $response->getContent();

    expect($body)->not->toContain('6474010101010001');
    expect($body)->not->toContain('Jl. Mawar No. 1');
});

it('rejects unauthenticated access with 401', function () {
    seedDashboardDataset();

    getJson('/api/staff/dashboard')
        ->assertUnauthorized();
});
```

- [ ] **Step 2: Run the test and see it fail.**
  Run: `cd backend && ./vendor/bin/pest tests/Feature/Staff/DashboardTest.php`
  Expected: all three tests FAIL. The authenticated test fails with a 404 ("Not Found") because route `/api/staff/dashboard` does not exist yet, and the unauthenticated test fails because there is no route to reject (404 instead of 401). Output ends with `Tests: 3 failed`.

- [ ] **Step 3: Implement the controller.**
  Create `backend/app/Http/Controllers/Staff/DashboardController.php`:

```php
<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\AggregationService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(private readonly AggregationService $aggregation)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'summary' => $this->aggregation->summary(),
            'penerima_per_kelurahan' => $this->aggregation->penerimaPerKelurahan(),
            'distribusi_desil' => $this->aggregation->distribusiDesil(),
            'difabel_per_jenis' => $this->aggregation->difabelPerJenis(),
            'total_dana' => $this->aggregation->totalDana(),
        ]);
    }
}
```

- [ ] **Step 4: Register the route inside the staff group.**
  Open `backend/routes/api.php`. Add the import near the other `use` statements at the top of the file:

```php
use App\Http\Controllers\Staff\DashboardController;
```

  Then inside the existing staff route group (the group with `->prefix('staff')` and `->middleware(['auth:sanctum'])`), add this route as the first route in the group body:

```php
Route::get('/dashboard', [DashboardController::class, 'index'])->name('staff.dashboard');
```

  The resulting group must look like:

```php
Route::prefix('staff')->middleware(['auth:sanctum'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('staff.dashboard');
    // ... other staff routes added in earlier/later tasks
});
```

- [ ] **Step 5: Run the test and see it pass.**
  Run: `cd backend && ./vendor/bin/pest tests/Feature/Staff/DashboardTest.php`
  Expected: all three tests PASS. Output ends with `Tests: 3 passed` (assertions cover `assertOk`, JSON structure, `total_dana === 750000`, non-empty aggregate arrays, absence of NIK/alamat in the body, and `assertUnauthorized` for the guest).

- [ ] **Step 6: Run the full suite to confirm no regressions.**
  Run: `cd backend && ./vendor/bin/pest`
  Expected: the entire suite is green, including the public dashboard tests from Plan 1 (untouched). Output ends with `Tests: ... passed`.

- [ ] **Step 7: Commit.**
  Run: `cd backend && git add app/Http/Controllers/Staff/DashboardController.php routes/api.php tests/Feature/Staff/DashboardTest.php && git commit -m "feat(staff): add full-detail staff dashboard endpoint"`

---

### Task 12: Audit log viewer endpoint (Staff\AuditController, admin)

**Files:**
- Create: `backend/app/Http/Controllers/Staff/AuditController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/Staff/AuditViewerTest.php`

**Interfaces:**
- Consumes from Plan 1: `App\Models\AuditLog` (table `audit_logs`, columns: `actor_sub`, `actor_nik`, `action`, `entity`, `entity_id`, `before_json`, `after_json`, `ip`, `created_at`); `App\Support\Audit\AuditLogger::record(string $action, string $entity, ?int $entityId, array $before, array $after): AuditLog`.
- Consumes from Task 1: Sanctum (`auth:sanctum`), `createToken`/`actingAs`.
- Consumes from Task 2: `App\Http\Middleware\EnsureRole` (alias `role`), used as `role:admin`.
- Consumes from registry: `App\Models\User` with `HasFactory` + `database/factories/UserFactory.php` (restored in Task 1).
- Produces for later tasks: `GET /api/staff/audit` admin-only paginated audit log viewer (no further consumers within Plan 2).

**Steps:**

- [ ] **Step 1: Write the failing feature test for the audit viewer.**
  Create `backend/tests/Feature/Staff/AuditViewerTest.php` with the full content below.

```php
<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

function seedAuditLogs(): void
{
    AuditLog::create([
        'actor_sub' => 'sub-001',
        'actor_nik' => '6474010101010001',
        'action' => 'create',
        'entity' => 'household',
        'entity_id' => 10,
        'before_json' => [],
        'after_json' => ['no_kk_hash' => 'abc'],
        'ip' => '10.0.0.1',
        'created_at' => now()->subMinutes(30),
        'updated_at' => now()->subMinutes(30),
    ]);

    AuditLog::create([
        'actor_sub' => 'sub-002',
        'actor_nik' => '6474010101010002',
        'action' => 'update',
        'entity' => 'individual',
        'entity_id' => 20,
        'before_json' => ['nama' => 'A'],
        'after_json' => ['nama' => 'B'],
        'ip' => '10.0.0.2',
        'created_at' => now()->subMinutes(10),
        'updated_at' => now()->subMinutes(10),
    ]);

    AuditLog::create([
        'actor_sub' => 'sub-001',
        'actor_nik' => '6474010101010001',
        'action' => 'delete',
        'entity' => 'household',
        'entity_id' => 30,
        'before_json' => ['no_kk_hash' => 'xyz'],
        'after_json' => [],
        'ip' => '10.0.0.3',
        'created_at' => now()->subMinutes(1),
        'updated_at' => now()->subMinutes(1),
    ]);
}

it('returns paginated audit logs newest first for admin', function () {
    seedAuditLogs();
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $response = getJson('/api/staff/audit', [
        'Authorization' => 'Bearer '.$admin->createToken('test')->plainTextToken,
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id', 'actor_sub', 'actor_nik', 'action',
                    'entity', 'entity_id', 'before_json', 'after_json',
                    'ip', 'created_at',
                ],
            ],
            'links',
            'meta',
        ])
        ->assertJsonPath('data.0.entity', 'household')
        ->assertJsonPath('data.0.action', 'delete')
        ->assertJsonPath('data.1.action', 'update')
        ->assertJsonPath('data.2.action', 'create')
        ->assertJsonPath('meta.total', 3);
});

it('filters audit logs by entity', function () {
    seedAuditLogs();
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $response = getJson('/api/staff/audit?entity=household', [
        'Authorization' => 'Bearer '.$admin->createToken('test')->plainTextToken,
    ]);

    $response->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonCount(2, 'data');
});

it('filters audit logs by action', function () {
    seedAuditLogs();
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $response = getJson('/api/staff/audit?action=update', [
        'Authorization' => 'Bearer '.$admin->createToken('test')->plainTextToken,
    ]);

    $response->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.action', 'update');
});

it('filters audit logs by actor_sub', function () {
    seedAuditLogs();
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $response = getJson('/api/staff/audit?actor_sub=sub-001', [
        'Authorization' => 'Bearer '.$admin->createToken('test')->plainTextToken,
    ]);

    $response->assertOk()
        ->assertJsonPath('meta.total', 2);
});

it('forbids operator from viewing audit logs', function () {
    seedAuditLogs();
    $operator = User::factory()->create(['role' => UserRole::Operator]);

    getJson('/api/staff/audit', [
        'Authorization' => 'Bearer '.$operator->createToken('test')->plainTextToken,
    ])->assertForbidden();
});

it('forbids viewer from viewing audit logs', function () {
    seedAuditLogs();
    $viewer = User::factory()->create(['role' => UserRole::Viewer]);

    getJson('/api/staff/audit', [
        'Authorization' => 'Bearer '.$viewer->createToken('test')->plainTextToken,
    ])->assertForbidden();
});

it('rejects unauthenticated access to audit logs', function () {
    seedAuditLogs();

    getJson('/api/staff/audit')->assertUnauthorized();
});
```

- [ ] **Step 2: Run the test and see it fail.**
  Run from inside `backend/`:
  ```
  ./vendor/bin/pest tests/Feature/Staff/AuditViewerTest.php
  ```
  Expected failure: the route `GET /api/staff/audit` does not exist yet, so every test fails with a 404 (`Expected response status code [200] but received 404.`) and the unauthenticated/forbidden cases also fail because the route is absent.

- [ ] **Step 3: Create the AuditController with an index method.**
  Create `backend/app/Http/Controllers/Staff/AuditController.php`.

```php
<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'entity' => ['sometimes', 'string', 'max:100'],
            'action' => ['sometimes', 'string', 'max:100'],
            'actor_sub' => ['sometimes', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ], [
            'entity.string' => 'Filter entity harus berupa teks.',
            'action.string' => 'Filter action harus berupa teks.',
            'actor_sub.string' => 'Filter actor_sub harus berupa teks.',
            'per_page.integer' => 'Jumlah per halaman harus berupa angka.',
            'per_page.min' => 'Jumlah per halaman minimal 1.',
            'per_page.max' => 'Jumlah per halaman maksimal 100.',
        ]);

        $query = AuditLog::query()
            ->when(
                isset($validated['entity']),
                fn ($q) => $q->where('entity', $validated['entity'])
            )
            ->when(
                isset($validated['action']),
                fn ($q) => $q->where('action', $validated['action'])
            )
            ->when(
                isset($validated['actor_sub']),
                fn ($q) => $q->where('actor_sub', $validated['actor_sub'])
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $perPage = $validated['per_page'] ?? 20;

        $logs = $query->paginate($perPage)->through(fn (AuditLog $log) => [
            'id' => $log->id,
            'actor_sub' => $log->actor_sub,
            'actor_nik' => $log->actor_nik,
            'action' => $log->action,
            'entity' => $log->entity,
            'entity_id' => $log->entity_id,
            'before_json' => $log->before_json,
            'after_json' => $log->after_json,
            'ip' => $log->ip,
            'created_at' => optional($log->created_at)->toISOString(),
        ]);

        return response()->json($logs);
    }
}
```

- [ ] **Step 4: Register the audit route under the staff group.**
  In `backend/routes/api.php`, add the `use` import for the controller at the top with the other controller imports:

```php
use App\Http\Controllers\Staff\AuditController;
```

  Then, inside the existing staff route group (`Route::prefix('staff')->middleware(['auth:sanctum'])->group(...)`), add the admin-only audit route:

```php
    Route::get('audit', [AuditController::class, 'index'])
        ->middleware('role:admin');
```

- [ ] **Step 5: Run the test and see it pass.**
  Run from inside `backend/`:
  ```
  ./vendor/bin/pest tests/Feature/Staff/AuditViewerTest.php
  ```
  Expected output: all 7 tests pass — `Tests: 7 passed`. The admin case returns 200 with `data`/`links`/`meta`, ordering newest-first (`delete`, `update`, `create`), `meta.total` is 3; entity/action/actor_sub filters narrow correctly; operator and viewer get 403; unauthenticated gets 401.

- [ ] **Step 6: Run the full Pest suite to confirm no regressions.**
  Run from inside `backend/`:
  ```
  ./vendor/bin/pest
  ```
  Expected output: the entire suite passes (`Tests: N passed`) with the 7 new audit viewer assertions included and no failures in previously passing tasks.

- [ ] **Step 7: Commit the work.**
  Run from inside `backend/`:
  ```
  git add app/Http/Controllers/Staff/AuditController.php routes/api.php tests/Feature/Staff/AuditViewerTest.php
  git commit -m "feat(staff): add admin-only audit log viewer endpoint"
  ```
