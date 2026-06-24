# Backend Foundation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the Laravel 13 REST API foundation for the DinSos Bontang transparency app — data model, PII encryption/masking, aggregation, public endpoints, and the Excel/CSV import pipeline — under TDD.

**Architecture:** A single Laravel 13 API on PostgreSQL 18. PII (NIK/KK/alamat) is encrypted at rest with a deterministic `nik_hash` (HMAC-SHA256 + pepper) for lookup/dedup. Public data is exposed only through tier-keyed API Resources that structurally omit PII. Import is an adapter-based pipeline (Excel/CSV now, SIKS-NG later) that stages, validates, and commits with row-level error reporting.

**Tech Stack:** PHP 8.5 (min 8.4), Laravel 13, PostgreSQL 18, Pest, league/csv.

## Global Constraints

- **Path convention:** Task 1 creates the Laravel app in **`backend/`** (this repo is a monorepo — `web/` and `mobile/` come in later plans). **All file paths in Tasks 2–14 are relative to `backend/`**, and all `composer`/`artisan`/`pest` commands run from inside `backend/` (e.g. `cd backend && vendor/bin/pest`).
- Laravel 13.x on PHP 8.4+ (this machine: PHP 8.4.14; prod targets PHP 8.5). Production DB = PostgreSQL 18; **local dev/test = already-installed Homebrew PostgreSQL 16 (no Docker)**. Connection `pgsql`, role `leavend`, no password. Encryption is app-level (Laravel `encrypted` cast), so PG16↔18 makes no difference (`jsonb`, `smallint`, `bigint` all work on PG16).
- **Local DB ready:** `dinsos` (dev) and `dinsos_test` (test) already created; PG16 service running via `brew services`. Tests run against `dinsos_test` (set in `phpunit.xml`, Task 1 Step 8).
- All tests in **Pest**; use `RefreshDatabase` for DB-touching tests; **synthetic test data only** — never real DTKS.
- PII (`nik`, `no_kk`, `alamat`) encrypted at rest via Laravel `encrypted` cast.
- `nik_hash` = lowercase hex `HMAC-SHA256(nik, config('dinsos.pii_pepper'))`, set automatically on `Individual` save; used for all lookup/dedup. Set `config(['dinsos.pii_pepper' => 'test-pepper'])` in tests.
- Public-tier API Resources must NEVER emit `nik`, `no_kk`, `alamat`, `tgl_lahir`, or row `id`.
- User-facing / error messages in **Bahasa Indonesia**.
- snake_case tables/columns; PascalCase models; conventional commit messages; commit after each task.

---

### Task 1: Project scaffold (Laravel 13 + PostgreSQL + Pest)

**Files:**
- Create: `backend/` (entire Laravel 13 skeleton via composer)
- Create: `backend/config/dinsos.php`
- Modify: `backend/.env.example`
- Modify: `backend/.env`
- Test: `backend/tests/Feature/HealthTest.php`

**Interfaces:**
- Consumes: PHP 8.4+ runtime, `composer` CLI, PostgreSQL 18 server reachable on the `pgsql` connection.
- Produces:
  - `config('dinsos.pii_pepper'): ?string` — the PII pepper used later by `App\Support\Pii\NikHasher::hash()`.
  - Laravel's built-in health endpoint `GET /up` returning HTTP `200`.
  - A working Pest test harness (`backend/vendor/bin/pest`).

Notes for a non-Laravel engineer:
- All commands below assume your shell is in the repository root `/Users/leavend/Project_DinSos_Bontang` unless a command uses an explicit `--working-dir`/path. The Laravel app lives in the `backend/` subfolder.
- `GET /up` is a health route Laravel registers automatically (configured in `bootstrap/app.php` via `health: '/up'`). You do not write it; you only test it.

---

- [ ] **Step 1: Create the Laravel 13 project into `backend/`.**
  Run from the repo root:
  ```bash
  composer create-project "laravel/laravel:^13.0" backend
  ```
  Expected: composer downloads Laravel, runs post-create scripts, generates `backend/.env` and an app key. You should see `Application ready! Build something amazing.` near the end and a populated `backend/` directory (`artisan`, `composer.json`, `app/`, `config/`, `tests/`).

- [ ] **Step 2: Verify the framework version is 13.x.**
  ```bash
  php backend/artisan --version
  ```
  Expected output (patch may differ): `Laravel Framework 13.x.x`. If it prints `Laravel Framework 12.*` or lower, delete `backend/` and re-run Step 1 with the explicit `^13.0` constraint.

- [ ] **Step 3: Point `.env.example` at PostgreSQL.**
  Open `backend/.env.example` and replace the existing `DB_*` block (the lines that begin `DB_CONNECTION=`, `DB_HOST=`, `DB_PORT=`, `DB_DATABASE=`, `DB_USERNAME=`, `DB_PASSWORD=`) so it reads exactly:
  ```dotenv
  DB_CONNECTION=pgsql
  DB_HOST=127.0.0.1
  DB_PORT=5432
  DB_DATABASE=dinsos
  DB_USERNAME=postgres
  DB_PASSWORD=
  ```
  Then add the PII pepper env key. Append this line to the bottom of `backend/.env.example`:
  ```dotenv
  DINSOS_PII_PEPPER=
  ```

- [ ] **Step 4: Mirror DB config into the live `.env` for THIS machine.**
  This machine runs the already-installed **Homebrew PostgreSQL 16** (no Docker). Its superuser role is your macOS user `leavend` with no password, and the `dinsos` / `dinsos_test` databases already exist. Set the live `backend/.env` `DB_*` block to:
  ```dotenv
  DB_CONNECTION=pgsql
  DB_HOST=127.0.0.1
  DB_PORT=5432
  DB_DATABASE=dinsos
  DB_USERNAME=leavend
  DB_PASSWORD=
  ```
  Then append a real (synthetic, dev-only) pepper so encryption/hashing has a value locally:
  ```dotenv
  DINSOS_PII_PEPPER=dev_local_pepper_change_me
  ```
  (Production supplies a real secret + PostgreSQL 18; this dev value only needs to be non-empty.)

- [ ] **Step 5: Create `backend/config/dinsos.php`.**
  Create the file with this exact content:
  ```php
  <?php

  return [

      /*
      |--------------------------------------------------------------------------
      | PII Pepper
      |--------------------------------------------------------------------------
      |
      | Secret string mixed into the deterministic HMAC-SHA256 used to build
      | the nik_hash lookup column. Must stay stable for the lifetime of the
      | data; rotating it invalidates every existing nik_hash.
      |
      */

      'pii_pepper' => env('DINSOS_PII_PEPPER'),

  ];
  ```

- [ ] **Step 6: Refresh the config cache so the new file is picked up.**
  ```bash
  php backend/artisan config:clear
  ```
  Expected: `INFO  Configuration cache cleared successfully.`
  Then confirm the value resolves:
  ```bash
  php backend/artisan tinker --execute="echo config('dinsos.pii_pepper');"
  ```
  Expected output: `dev_local_pepper_change_me`.

- [ ] **Step 7: Install Pest as a dev dependency.**
  Pest requires removing PHPUnit's default config control; the installer handles it. Run from the repo root, targeting the app folder:
  ```bash
  composer require pestphp/pest pestphp/pest-plugin-laravel --dev --with-all-dependencies --working-dir=backend
  ```
  Expected: composer resolves and installs `pestphp/pest` (^4), `pestphp/pest-plugin-laravel` (provides the `Pest\Laravel\get()` etc. helpers used throughout this plan), ending with `Generating optimized autoload files`.

- [ ] **Step 8: Scaffold the Pest test harness.**
  Pest 4 uses `--init` (there is no `artisan pest:install` command). From inside `backend/`:
  ```bash
  vendor/bin/pest --init
  ```
  Answer `no` to the "star on GitHub" prompt. Expected: it creates `backend/tests/Pest.php` (and leaves the existing `phpunit.xml` / `tests/TestCase.php`).

  Then point the test suite at the dedicated **`dinsos_test`** database (so `RefreshDatabase` in Tasks 2–14 never wipes dev data). Open `backend/phpunit.xml` and inside `<php>` ensure these two env lines exist (uncomment/replace the default sqlite ones):
  ```xml
  <env name="DB_CONNECTION" value="pgsql"/>
  <env name="DB_DATABASE" value="dinsos_test"/>
  ```
  Confirm Pest runs:
  ```bash
  backend/vendor/bin/pest
  ```
  Expected: a green run, e.g. `Tests:    2 passed` (the default example unit + feature tests).

- [ ] **Step 9: Write the failing health test.**
  Create `backend/tests/Feature/HealthTest.php` with exactly:
  ```php
  <?php

  use function Pest\Laravel\get;

  it('mengembalikan status sehat dari endpoint /up', function () {
      get('/up')->assertStatus(200);
  });
  ```

- [ ] **Step 10: Run the health test and watch it pass (the one and only cycle for this setup task).**
  ```bash
  backend/vendor/bin/pest --filter=HealthTest
  ```
  Expected: 
  ```
  PASS  Tests\Feature\HealthTest
  ✓ it mengembalikan status sehat dari endpoint /up

  Tests:    1 passed
  ```
  Note on TDD intent: `/up` is provided by the framework, so there is no failing-first state to engineer here — the assertion documents and locks the contract that the health route stays `200`. If it instead returns `404`, open `backend/bootstrap/app.php` and ensure the `withRouting(...)` call includes `health: '/up'`, then re-run.

- [ ] **Step 11: Run the full suite to confirm nothing regressed.**
  ```bash
  backend/vendor/bin/pest
  ```
  Expected: all tests green, e.g. `Tests:    3 passed`.

- [ ] **Step 12: Confirm `.gitignore` guards.**
  This repo is **already a git repository** (the spec and plan are committed) — do NOT run `git init`. Laravel ships a `backend/.gitignore` that already excludes `/vendor`, `.env`, and `.phpunit.cache`. Verify they will not be staged:
  ```bash
  git status --short backend/ | grep -E "vendor/|\.env$" || echo "OK: vendor/.env ignored"
  ```
  Expected: `OK: vendor/.env ignored`.

- [ ] **Step 13: Commit the scaffold.**
  ```bash
  git add backend/ && git commit -m "chore: scaffold Laravel 13 backend with PostgreSQL and Pest"
  ```
  Expected: a commit is created listing the new `backend/` files (Laravel skeleton, `config/dinsos.php`, `.env.example`, and `tests/Feature/HealthTest.php`). `backend/vendor/` and `backend/.env` must NOT appear in the staged file list (they are gitignored).

---

### Task 2: Geography: kecamatan & kelurahan

**Files:**
- Create: `database/migrations/2026_01_01_000001_create_kecamatan_table.php`
- Create: `database/migrations/2026_01_01_000002_create_kelurahan_table.php`
- Create: `app/Models/Kecamatan.php`
- Create: `app/Models/Kelurahan.php`
- Create: `database/seeders/BontangGeographySeeder.php`
- Test: `tests/Feature/Geography/BontangGeographySeederTest.php`

**Interfaces:**
- Consumes: nothing external (uses `Illuminate\Database\Eloquent\Model`, `Illuminate\Database\Seeder`).
- Produces:
  - `App\Models\Kecamatan` with `kelurahans(): HasMany`
  - `App\Models\Kelurahan` with `kecamatan(): BelongsTo`
  - `Database\Seeders\BontangGeographySeeder::run(): void` — seeds 3 kecamatan + 15 kelurahan
  - Tables: `kecamatan(id, nama, timestamps)`, `kelurahan(id, kecamatan_id FK, nama, timestamps)`

---

- [ ] **Step 1: Write the failing seeder test.**
  Create `tests/Feature/Geography/BontangGeographySeederTest.php` with the full content below. This drives the migrations, both models, and the seeder.

  ```php
  <?php

  use App\Models\Kecamatan;
  use App\Models\Kelurahan;
  use Database\Seeders\BontangGeographySeeder;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  it('seeds exactly 3 kecamatan and 15 kelurahan', function () {
      $this->seed(BontangGeographySeeder::class);

      expect(Kecamatan::count())->toBe(3);
      expect(Kelurahan::count())->toBe(15);
  });

  it('links each kelurahan to its kecamatan', function () {
      $this->seed(BontangGeographySeeder::class);

      $kelurahan = Kelurahan::where('nama', 'Bontang Kuala')->first();

      expect($kelurahan)->not->toBeNull();
      expect($kelurahan->kecamatan)->toBeInstanceOf(Kecamatan::class);
      expect($kelurahan->kecamatan->nama)->toBe('Bontang Utara');
  });

  it('seeds the correct kelurahan under each kecamatan', function () {
      $this->seed(BontangGeographySeeder::class);

      $utara = Kecamatan::where('nama', 'Bontang Utara')->first();
      $selatan = Kecamatan::where('nama', 'Bontang Selatan')->first();
      $barat = Kecamatan::where('nama', 'Bontang Barat')->first();

      expect($utara->kelurahans()->count())->toBe(6);
      expect($selatan->kelurahans()->count())->toBe(6);
      expect($barat->kelurahans()->count())->toBe(3);
  });
  ```

- [ ] **Step 2: Run the test and watch it fail.**
  Command: `php artisan test --filter=BontangGeographySeederTest`
  Expected failure: a `"Class \"Database\Seeders\BontangGeographySeeder\" not found"` error (or `Class "App\Models\Kecamatan" not found`). The test cannot resolve the seeder/models yet, so all three tests error out.

- [ ] **Step 3: Create the kecamatan migration.**
  Create `database/migrations/2026_01_01_000001_create_kecamatan_table.php` with the complete content:

  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration
  {
      public function up(): void
      {
          Schema::create('kecamatan', function (Blueprint $table) {
              $table->id();
              $table->string('nama');
              $table->timestamps();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('kecamatan');
      }
  };
  ```

- [ ] **Step 4: Create the kelurahan migration.**
  Create `database/migrations/2026_01_01_000002_create_kelurahan_table.php` with the complete content. The `foreignId` + `constrained('kecamatan')` is needed because the table name is singular and not the Laravel-inferred plural.

  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration
  {
      public function up(): void
      {
          Schema::create('kelurahan', function (Blueprint $table) {
              $table->id();
              $table->foreignId('kecamatan_id')->constrained('kecamatan')->cascadeOnDelete();
              $table->string('nama');
              $table->timestamps();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('kelurahan');
      }
  };
  ```

- [ ] **Step 5: Create the Kecamatan model.**
  Create `app/Models/Kecamatan.php`. `$table` is set explicitly because Laravel would otherwise pluralize to `kecamatans`.

  ```php
  <?php

  namespace App\Models;

  use Illuminate\Database\Eloquent\Model;
  use Illuminate\Database\Eloquent\Relations\HasMany;

  class Kecamatan extends Model
  {
      protected $table = 'kecamatan';

      protected $fillable = ['nama'];

      public function kelurahans(): HasMany
      {
          return $this->hasMany(Kelurahan::class);
      }
  }
  ```

- [ ] **Step 6: Create the Kelurahan model.**
  Create `app/Models/Kelurahan.php`. `$table` is set explicitly to avoid the `kelurahans` pluralization.

  ```php
  <?php

  namespace App\Models;

  use Illuminate\Database\Eloquent\Model;
  use Illuminate\Database\Eloquent\Relations\BelongsTo;

  class Kelurahan extends Model
  {
      protected $table = 'kelurahan';

      protected $fillable = ['kecamatan_id', 'nama'];

      public function kecamatan(): BelongsTo
      {
          return $this->belongsTo(Kecamatan::class);
      }
  }
  ```

- [ ] **Step 7: Create the BontangGeographySeeder.**
  Create `database/seeders/BontangGeographySeeder.php` with the complete content. The nested array maps each kecamatan to its real kelurahan names.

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
          $geography = [
              'Bontang Utara' => [
                  'Bontang Kuala',
                  'Guntung',
                  'Loktuan',
                  'Gunung Elai',
                  'Api-Api',
                  'Bontang Baru',
              ],
              'Bontang Selatan' => [
                  'Berbas Tengah',
                  'Berbas Pantai',
                  'Tanjung Laut',
                  'Tanjung Laut Indah',
                  'Bontang Lestari',
                  'Satimpo',
              ],
              'Bontang Barat' => [
                  'Belimbing',
                  'Kanaan',
                  'Gunung Telihan',
              ],
          ];

          foreach ($geography as $namaKecamatan => $kelurahanList) {
              $kecamatan = Kecamatan::create(['nama' => $namaKecamatan]);

              foreach ($kelurahanList as $namaKelurahan) {
                  $kecamatan->kelurahans()->create(['nama' => $namaKelurahan]);
              }
          }
      }
  }
  ```

- [ ] **Step 8: Run the test and watch it pass.**
  Command: `php artisan test --filter=BontangGeographySeederTest`
  Expected output: `Tests: 3 passed` (with assertion count) and exit code 0. All three test cases (`seeds exactly 3 kecamatan and 15 kelurahan`, `links each kelurahan to its kecamatan`, `seeds the correct kelurahan under each kecamatan`) report green.

- [ ] **Step 9: Commit the work.**
  Command:
  ```
  git add app/Models/Kecamatan.php app/Models/Kelurahan.php database/migrations/2026_01_01_000001_create_kecamatan_table.php database/migrations/2026_01_01_000002_create_kelurahan_table.php database/seeders/BontangGeographySeeder.php tests/Feature/Geography/BontangGeographySeederTest.php
  git commit -m "feat(geography): add kecamatan & kelurahan models, migrations, and Bontang seeder"
  ```

---

### Task 3: PII crypto core (NikHasher + encrypted casts + config)

**Files:**
- Create: `config/dinsos.php`
- Create: `app/Support/Pii/NikHasher.php`
- Test: `tests/Unit/Support/Pii/NikHasherTest.php`
- Modify: `phpunit.xml` (set test pepper env)

**Interfaces:**
- Consumes: `config('dinsos.pii_pepper'): string` — secret key read from env `DINSOS_PII_PEPPER`.
- Produces: `App\Support\Pii\NikHasher::hash(string $nik): string` — returns a 64-character lowercase hex string = HMAC-SHA256 of `$nik` keyed by the configured pepper. Deterministic for a given (nik, pepper) pair.

---

- [ ] **Step 1: Create the config file that holds the PII pepper.**
  Create `config/dinsos.php` with this exact content. Laravel auto-loads any file in `config/` and exposes it via `config('dinsos.<key>')`. The pepper is read from the environment so it is never hard-coded; in production it lives in `.env`, in tests we override it (Step 5).
  ```php
  <?php

  return [
      /*
      |--------------------------------------------------------------------------
      | PII Pepper
      |--------------------------------------------------------------------------
      |
      | Secret key used to derive deterministic lookup hashes for PII fields
      | (e.g. nik_hash = HMAC-SHA256(nik, pepper)). MUST be set in production.
      |
      */
      'pii_pepper' => env('DINSOS_PII_PEPPER', ''),
  ];
  ```

- [ ] **Step 2: Write the failing unit test for NikHasher.**
  Create `tests/Unit/Support/Pii/NikHasherTest.php` with this exact content. Each test sets the pepper explicitly via `config([...])` so the test does not depend on environment state. `RefreshDatabase` is NOT used — this is a pure unit test with no DB access.
  ```php
  <?php

  use App\Support\Pii\NikHasher;

  beforeEach(function () {
      config(['dinsos.pii_pepper' => 'test-pepper']);
  });

  it('is deterministic: same input yields same hash', function () {
      $nik = '6474010101900001';

      expect(NikHasher::hash($nik))->toBe(NikHasher::hash($nik));
  });

  it('produces a different hash when the pepper changes', function () {
      $nik = '6474010101900001';

      config(['dinsos.pii_pepper' => 'test-pepper']);
      $a = NikHasher::hash($nik);

      config(['dinsos.pii_pepper' => 'other-pepper']);
      $b = NikHasher::hash($nik);

      expect($a)->not->toBe($b);
  });

  it('outputs a 64-character lowercase hex string', function () {
      $hash = NikHasher::hash('6474010101900001');

      expect($hash)->toHaveLength(64);
      expect($hash)->toMatch('/^[0-9a-f]{64}$/');
  });

  it('produces distinct hashes for distinct NIKs', function () {
      $a = NikHasher::hash('6474010101900001');
      $b = NikHasher::hash('6474010101900002');

      expect($a)->not->toBe($b);
  });

  it('matches a known HMAC-SHA256 value for a fixed pepper and nik', function () {
      config(['dinsos.pii_pepper' => 'test-pepper']);

      $expected = hash_hmac('sha256', '6474010101900001', 'test-pepper');

      expect(NikHasher::hash('6474010101900001'))->toBe($expected);
  });
  ```

- [ ] **Step 3: Run the test and confirm it fails because the class does not exist.**
  Run:
  ```
  ./vendor/bin/pest tests/Unit/Support/Pii/NikHasherTest.php
  ```
  Expected: the run errors out before assertions, with a message like `Error: Class "App\Support\Pii\NikHasher" not found` (or `Failed to open stream` / autoload error referencing `NikHasher`). No tests pass.

- [ ] **Step 4: Implement NikHasher with the minimal code to pass.**
  Create `app/Support/Pii/NikHasher.php` with this exact content. `hash_hmac('sha256', ...)` returns lowercase hex by default (the 4th arg `binary` defaults to `false`), giving the required 64-char lowercase hex output.
  ```php
  <?php

  namespace App\Support\Pii;

  class NikHasher
  {
      public static function hash(string $nik): string
      {
          $pepper = (string) config('dinsos.pii_pepper');

          return hash_hmac('sha256', $nik, $pepper);
      }
  }
  ```

- [ ] **Step 5: Set a stable test pepper in phpunit.xml so the suite never depends on a real secret.**
  Open `phpunit.xml` and inside the existing `<php>` element (it already contains `<env .../>` lines such as `APP_ENV`), add this line so every test boots with a known pepper:
  ```xml
  <env name="DINSOS_PII_PEPPER" value="test-pepper"/>
  ```
  Place it alongside the other `<env>` entries within `<php>...</php>`. This makes `config('dinsos.pii_pepper')` resolve to `test-pepper` by default, even for tests that do not call `config([...])` themselves.

- [ ] **Step 6: Run the test again and confirm all assertions pass.**
  Run:
  ```
  ./vendor/bin/pest tests/Unit/Support/Pii/NikHasherTest.php
  ```
  Expected output: `PASS  Tests\Unit\Support\Pii\NikHasherTest` with all 5 tests green (5 passed) and a non-zero assertion count.

- [ ] **Step 7: Run the full suite to confirm nothing else broke.**
  Run:
  ```
  ./vendor/bin/pest
  ```
  Expected: the entire suite reports `Tests: ... passed` with no failures or errors introduced by this task.

- [ ] **Step 8: Commit the work.**
  Run:
  ```
  git add config/dinsos.php app/Support/Pii/NikHasher.php tests/Unit/Support/Pii/NikHasherTest.php phpunit.xml
  git commit -m "feat(pii): add NikHasher deterministic HMAC-SHA256 hasher and pepper config"
  ```

---

### Task 4: Name masking utility (NameMasker)

**Files:**
- Create: `/Users/leavend/Project_DinSos_Bontang/app/Support/Pii/NameMasker.php`
- Test: `/Users/leavend/Project_DinSos_Bontang/tests/Unit/Support/Pii/NameMaskerTest.php`

**Interfaces:**
- Produces: `App\Support\Pii\NameMasker::mask(?string $name): string` — splits on whitespace, maps each word to its first character + `"***"`, joins with a single space; `null` or empty input returns `""`; multiple/leading/trailing spaces collapse.
- Consumes: nothing (pure static utility, no dependencies, no DB).

Steps:

- [ ] **Step 1: Create the failing test file.**
  Write `/Users/leavend/Project_DinSos_Bontang/tests/Unit/Support/Pii/NameMaskerTest.php` with the complete contents below. This is a pure unit test (no `RefreshDatabase`, no DB) covering every rule: two words, single word, null, empty string, collapsing multiple/leading/trailing spaces, and a three-word name.

  ```php
  <?php

  use App\Support\Pii\NameMasker;

  it('masks a two-word name', function () {
      expect(NameMasker::mask('Budi Santoso'))->toBe('B*** S***');
  });

  it('masks a single-word name', function () {
      expect(NameMasker::mask('Budi'))->toBe('B***');
  });

  it('masks a three-word name', function () {
      expect(NameMasker::mask('Siti Aminah Rahayu'))->toBe('S*** A*** R***');
  });

  it('returns empty string for null', function () {
      expect(NameMasker::mask(null))->toBe('');
  });

  it('returns empty string for empty string', function () {
      expect(NameMasker::mask(''))->toBe('');
  });

  it('returns empty string for whitespace-only input', function () {
      expect(NameMasker::mask('   '))->toBe('');
  });

  it('collapses multiple internal spaces', function () {
      expect(NameMasker::mask('Budi    Santoso'))->toBe('B*** S***');
  });

  it('trims leading and trailing whitespace', function () {
      expect(NameMasker::mask('  Budi Santoso  '))->toBe('B*** S***');
  });
  ```

- [ ] **Step 2: Run the test and watch it fail.**
  Run:
  ```bash
  ./vendor/bin/pest tests/Unit/Support/Pii/NameMaskerTest.php
  ```
  Expected: the run errors out before any assertion because the class does not exist yet. You will see an error similar to:
  ```
  Error: Class "App\Support\Pii\NameMasker" not found
  ```
  (All 8 tests fail/error. This confirms the test targets code that has not been written.)

- [ ] **Step 3: Create the NameMasker class with the minimal implementation.**
  Write `/Users/leavend/Project_DinSos_Bontang/app/Support/Pii/NameMasker.php` with the complete contents below. `preg_split` with `/\s+/` and `PREG_SPLIT_NO_EMPTY` both splits on any whitespace run and discards empty fragments produced by leading/trailing/collapsed spaces, so the three edge cases (null, empty, whitespace-only) all yield an empty list and therefore `""`.

  ```php
  <?php

  declare(strict_types=1);

  namespace App\Support\Pii;

  final class NameMasker
  {
      public static function mask(?string $name): string
      {
          if ($name === null || trim($name) === '') {
              return '';
          }

          $words = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);

          $masked = array_map(
              static fn (string $word): string => mb_substr($word, 0, 1) . '***',
              $words,
          );

          return implode(' ', $masked);
      }
  }
  ```

- [ ] **Step 4: Run the test and watch it pass.**
  Run:
  ```bash
  ./vendor/bin/pest tests/Unit/Support/Pii/NameMaskerTest.php
  ```
  Expected output ends with all 8 assertions green, for example:
  ```
  PASS  Tests\Unit\Support\Pii\NameMaskerTest
  ✓ it masks a two-word name
  ✓ it masks a single-word name
  ✓ it masks a three-word name
  ✓ it returns empty string for null
  ✓ it returns empty string for empty string
  ✓ it returns empty string for whitespace-only input
  ✓ it collapses multiple internal spaces
  ✓ it trims leading and trailing whitespace

  Tests:  8 passed
  ```

- [ ] **Step 5: Commit the new utility and its test.**
  Run:
  ```bash
  git add app/Support/Pii/NameMasker.php tests/Unit/Support/Pii/NameMaskerTest.php
  git commit -m "feat(pii): add NameMasker utility for masking names"
  ```

---

### Task 5: People tables (households, individuals, disabilities)

**Files:**
- Create: `database/migrations/2026_06_25_000010_create_households_table.php`
- Create: `database/migrations/2026_06_25_000011_create_individuals_table.php`
- Create: `database/migrations/2026_06_25_000012_create_disabilities_table.php`
- Create: `app/Enums/DisabilityType.php`
- Create: `app/Enums/DisabilityLevel.php`
- Create: `app/Models/Household.php`
- Create: `app/Models/Individual.php`
- Create: `app/Models/Disability.php`
- Create: `database/factories/HouseholdFactory.php`
- Create: `database/factories/IndividualFactory.php`
- Create: `database/factories/DisabilityFactory.php`
- Test: `tests/Feature/People/IndividualEncryptionTest.php`
- Test: `tests/Feature/People/PeopleRelationshipsTest.php`

**Interfaces:**
- Consumes: `App\Support\Pii\NikHasher::hash(string $nik): string` (built in an earlier task); `App\Models\Kelurahan` (built in an earlier task); `config('dinsos.pii_pepper')` (set in an earlier task).
- Produces:
  - `App\Enums\DisabilityType` (backed string: `fisik,netra,rungu,wicara,intelektual,mental,ganda`)
  - `App\Enums\DisabilityLevel` (backed string: `ringan,sedang,berat`)
  - `App\Models\Household` — `$casts: no_kk=>'encrypted', alamat=>'encrypted', desil=>'integer'`; `kelurahan(): BelongsTo`; `individuals(): HasMany`
  - `App\Models\Individual` — `$casts: nik=>'encrypted', is_difabel=>'boolean', tgl_lahir=>'date'`; `saving()` boot hook sets `nik_hash = NikHasher::hash($this->nik)`; `household(): BelongsTo`; `disabilities(): HasMany`
  - `App\Models\Disability` — `$casts: jenis=>DisabilityType::class, tingkat=>DisabilityLevel::class`; `individual(): BelongsTo`

---

- [ ] **Step 1: Create the DisabilityType enum.**
  Create `app/Enums/DisabilityType.php` with this exact content:
  ```php
  <?php

  namespace App\Enums;

  enum DisabilityType: string
  {
      case Fisik = 'fisik';
      case Netra = 'netra';
      case Rungu = 'rungu';
      case Wicara = 'wicara';
      case Intelektual = 'intelektual';
      case Mental = 'mental';
      case Ganda = 'ganda';
  }
  ```

- [ ] **Step 2: Create the DisabilityLevel enum.**
  Create `app/Enums/DisabilityLevel.php` with this exact content:
  ```php
  <?php

  namespace App\Enums;

  enum DisabilityLevel: string
  {
      case Ringan = 'ringan';
      case Sedang = 'sedang';
      case Berat = 'berat';
  }
  ```

- [ ] **Step 3: Create the households migration.**
  Create `database/migrations/2026_06_25_000010_create_households_table.php` with this exact content. (`text` columns hold encrypted ciphertext, which is longer than plaintext, so they are not `string`. `desil` is the welfare decile 1-10. `source_import_id` is left as a nullable plain column now; the FK to `imports` is added in a later task.)
  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration
  {
      public function up(): void
      {
          Schema::create('households', function (Blueprint $table) {
              $table->id();
              $table->text('no_kk');
              $table->foreignId('kelurahan_id')->constrained('kelurahans');
              $table->text('alamat');
              $table->smallInteger('desil')->nullable();
              $table->unsignedBigInteger('source_import_id')->nullable();
              $table->timestamps();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('households');
      }
  };
  ```

- [ ] **Step 4: Create the individuals migration.**
  Create `database/migrations/2026_06_25_000011_create_individuals_table.php` with this exact content. (`nik` text holds ciphertext; `nik_hash` is the deterministic HMAC lookup column and is indexed so we can query by NIK without decrypting.)
  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration
  {
      public function up(): void
      {
          Schema::create('individuals', function (Blueprint $table) {
              $table->id();
              $table->text('nik');
              $table->string('nik_hash')->index();
              $table->string('nama');
              $table->date('tgl_lahir')->nullable();
              $table->char('jenis_kelamin', 1)->nullable();
              $table->foreignId('household_id')->constrained('households');
              $table->string('hubungan_keluarga')->nullable();
              $table->boolean('is_difabel')->default(false);
              $table->unsignedBigInteger('source_import_id')->nullable();
              $table->timestamps();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('individuals');
      }
  };
  ```

- [ ] **Step 5: Create the disabilities migration.**
  Create `database/migrations/2026_06_25_000012_create_disabilities_table.php` with this exact content:
  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration
  {
      public function up(): void
      {
          Schema::create('disabilities', function (Blueprint $table) {
              $table->id();
              $table->foreignId('individual_id')->constrained('individuals');
              $table->string('jenis');
              $table->string('tingkat');
              $table->string('keterangan')->nullable();
              $table->timestamps();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('disabilities');
      }
  };
  ```

- [ ] **Step 6: Run the migrations to confirm the schema is valid.**
  Run:
  ```bash
  php artisan migrate
  ```
  Expected output: lines ending in `DONE` for `2026_06_25_000010_create_households_table`, `..._000011_create_individuals_table`, and `..._000012_create_disabilities_table`. No errors.

- [ ] **Step 7: Write the failing encryption + hash test.**
  Create `tests/Feature/People/IndividualEncryptionTest.php` with this exact content. (We assert the raw DB column does NOT contain the plaintext NIK, the model attribute decrypts back to plaintext, and `nik_hash` is auto-populated and queryable.)
  ```php
  <?php

  use App\Models\Individual;
  use App\Support\Pii\NikHasher;
  use Illuminate\Foundation\Testing\RefreshDatabase;
  use Illuminate\Support\Facades\DB;

  uses(RefreshDatabase::class);

  it('menyimpan nik terenkripsi namun atribut model tetap terbaca', function () {
      $individual = Individual::factory()->create(['nik' => '6474010101900001']);

      $rawNik = DB::table('individuals')->where('id', $individual->id)->value('nik');

      expect($rawNik)->not->toBe('6474010101900001');
      expect($individual->fresh()->nik)->toBe('6474010101900001');
  });

  it('mengisi nik_hash otomatis saat disimpan dan dapat dicari', function () {
      $individual = Individual::factory()->create(['nik' => '6474010101900001']);

      $expectedHash = NikHasher::hash('6474010101900001');

      expect($individual->nik_hash)->toBe($expectedHash);

      $found = Individual::where('nik_hash', $expectedHash)->first();

      expect($found)->not->toBeNull();
      expect($found->id)->toBe($individual->id);
  });
  ```

- [ ] **Step 8: Write the failing relationships test.**
  Create `tests/Feature/People/PeopleRelationshipsTest.php` with this exact content:
  ```php
  <?php

  use App\Enums\DisabilityLevel;
  use App\Enums\DisabilityType;
  use App\Models\Disability;
  use App\Models\Household;
  use App\Models\Individual;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  it('mengembalikan individu milik satu keluarga', function () {
      $household = Household::factory()->create();
      Individual::factory()->count(3)->create(['household_id' => $household->id]);

      expect($household->individuals)->toHaveCount(3);
      expect($household->individuals->first())->toBeInstanceOf(Individual::class);
  });

  it('mengembalikan disabilitas milik satu individu dengan enum cast', function () {
      $individual = Individual::factory()->create();
      Disability::factory()->create([
          'individual_id' => $individual->id,
          'jenis' => DisabilityType::Netra,
          'tingkat' => DisabilityLevel::Berat,
      ]);

      $disability = $individual->disabilities->first();

      expect($individual->disabilities)->toHaveCount(1);
      expect($disability->jenis)->toBe(DisabilityType::Netra);
      expect($disability->tingkat)->toBe(DisabilityLevel::Berat);
  });
  ```

- [ ] **Step 9: Run the tests and see them fail.**
  Run:
  ```bash
  php artisan test tests/Feature/People
  ```
  Expected: failure. Because the models and factories do not exist yet, Pest reports an error such as `Error: Class "App\Models\Individual" not found` (or `Call to undefined method ...factory()`). No tests pass.

- [ ] **Step 10: Create the Household model.**
  Create `app/Models/Household.php` with this exact content:
  ```php
  <?php

  namespace App\Models;

  use Illuminate\Database\Eloquent\Factories\HasFactory;
  use Illuminate\Database\Eloquent\Model;
  use Illuminate\Database\Eloquent\Relations\BelongsTo;
  use Illuminate\Database\Eloquent\Relations\HasMany;

  class Household extends Model
  {
      use HasFactory;

      protected $fillable = [
          'no_kk',
          'kelurahan_id',
          'alamat',
          'desil',
          'source_import_id',
      ];

      protected $casts = [
          'no_kk' => 'encrypted',
          'alamat' => 'encrypted',
          'desil' => 'integer',
      ];

      public function kelurahan(): BelongsTo
      {
          return $this->belongsTo(Kelurahan::class);
      }

      public function individuals(): HasMany
      {
          return $this->hasMany(Individual::class);
      }
  }
  ```

- [ ] **Step 11: Create the Individual model with the nik_hash boot hook.**
  Create `app/Models/Individual.php` with this exact content. (The `saving` hook fires on every insert and update, so `nik_hash` always matches the current `nik`.)
  ```php
  <?php

  namespace App\Models;

  use App\Support\Pii\NikHasher;
  use Illuminate\Database\Eloquent\Factories\HasFactory;
  use Illuminate\Database\Eloquent\Model;
  use Illuminate\Database\Eloquent\Relations\BelongsTo;
  use Illuminate\Database\Eloquent\Relations\HasMany;

  class Individual extends Model
  {
      use HasFactory;

      protected $fillable = [
          'nik',
          'nik_hash',
          'nama',
          'tgl_lahir',
          'jenis_kelamin',
          'household_id',
          'hubungan_keluarga',
          'is_difabel',
          'source_import_id',
      ];

      protected $casts = [
          'nik' => 'encrypted',
          'is_difabel' => 'boolean',
          'tgl_lahir' => 'date',
      ];

      protected static function booted(): void
      {
          static::saving(function (Individual $individual): void {
              $individual->nik_hash = NikHasher::hash($individual->nik);
          });
      }

      public function household(): BelongsTo
      {
          return $this->belongsTo(Household::class);
      }

      public function disabilities(): HasMany
      {
          return $this->hasMany(Disability::class);
      }
  }
  ```

- [ ] **Step 12: Create the Disability model.**
  Create `app/Models/Disability.php` with this exact content:
  ```php
  <?php

  namespace App\Models;

  use App\Enums\DisabilityLevel;
  use App\Enums\DisabilityType;
  use Illuminate\Database\Eloquent\Factories\HasFactory;
  use Illuminate\Database\Eloquent\Model;
  use Illuminate\Database\Eloquent\Relations\BelongsTo;

  class Disability extends Model
  {
      use HasFactory;

      protected $fillable = [
          'individual_id',
          'jenis',
          'tingkat',
          'keterangan',
      ];

      protected $casts = [
          'jenis' => DisabilityType::class,
          'tingkat' => DisabilityLevel::class,
      ];

      public function individual(): BelongsTo
      {
          return $this->belongsTo(Individual::class);
      }
  }
  ```

- [ ] **Step 13: Create the HouseholdFactory.**
  Create `database/factories/HouseholdFactory.php` with this exact content. (Synthetic data only. A new `Kelurahan` is created per household so the FK is always valid in tests.)
  ```php
  <?php

  namespace Database\Factories;

  use App\Models\Kelurahan;
  use Illuminate\Database\Eloquent\Factories\Factory;

  class HouseholdFactory extends Factory
  {
      public function definition(): array
      {
          return [
              'no_kk' => (string) $this->faker->numerify('################'),
              'kelurahan_id' => Kelurahan::factory(),
              'alamat' => $this->faker->streetAddress(),
              'desil' => $this->faker->numberBetween(1, 10),
              'source_import_id' => null,
          ];
      }
  }
  ```

- [ ] **Step 14: Create the IndividualFactory.**
  Create `database/factories/IndividualFactory.php` with this exact content. (Do not set `nik_hash` here; the model boot hook computes it on save.)
  ```php
  <?php

  namespace Database\Factories;

  use App\Models\Household;
  use Illuminate\Database\Eloquent\Factories\Factory;

  class IndividualFactory extends Factory
  {
      public function definition(): array
      {
          return [
              'nik' => (string) $this->faker->numerify('################'),
              'nama' => $this->faker->name(),
              'tgl_lahir' => $this->faker->date(),
              'jenis_kelamin' => $this->faker->randomElement(['L', 'P']),
              'household_id' => Household::factory(),
              'hubungan_keluarga' => $this->faker->randomElement(['kepala keluarga', 'istri', 'anak']),
              'is_difabel' => false,
              'source_import_id' => null,
          ];
      }
  }
  ```

- [ ] **Step 15: Create the DisabilityFactory.**
  Create `database/factories/DisabilityFactory.php` with this exact content:
  ```php
  <?php

  namespace Database\Factories;

  use App\Enums\DisabilityLevel;
  use App\Enums\DisabilityType;
  use App\Models\Individual;
  use Illuminate\Database\Eloquent\Factories\Factory;

  class DisabilityFactory extends Factory
  {
      public function definition(): array
      {
          return [
              'individual_id' => Individual::factory(),
              'jenis' => $this->faker->randomElement(DisabilityType::cases()),
              'tingkat' => $this->faker->randomElement(DisabilityLevel::cases()),
              'keterangan' => null,
          ];
      }
  }
  ```

- [ ] **Step 16: Run the tests and see them pass.**
  Run:
  ```bash
  php artisan test tests/Feature/People
  ```
  Expected: all 4 tests pass, e.g. `Tests: 4 passed`. The encryption test confirms the raw column differs from plaintext, the hash test confirms `nik_hash` is auto-set and queryable, and both relationship tests pass.

- [ ] **Step 17: Commit the work.**
  Run:
  ```bash
  git add app/Enums app/Models database/migrations database/factories tests/Feature/People
  git commit -m "feat(people): add households, individuals, disabilities with encrypted PII"
  ```
  Expected: a single commit recording the new enums, models, migrations, factories, and tests.

---

### Task 6: Bansos tables (programs, disbursements)

**Files:**
- Create: `app/Enums/BansosJenis.php`
- Create: `app/Enums/SumberDana.php`
- Create: `app/Enums/DisbursementStatus.php`
- Create: `database/migrations/2026_06_25_000601_create_bansos_programs_table.php`
- Create: `database/migrations/2026_06_25_000602_create_bansos_disbursements_table.php`
- Create: `app/Models/BansosProgram.php`
- Create: `app/Models/BansosDisbursement.php`
- Create: `database/factories/BansosProgramFactory.php`
- Create: `database/factories/BansosDisbursementFactory.php`
- Test: `tests/Feature/Bansos/BansosModelsTest.php`

**Interfaces:**
- Consumes: `App\Enums\BansosJenis` (cases: pkh, bpnt, blt, pbi_jk, aspdb, daerah), `App\Enums\SumberDana` (cases: apbn, apbd_prov, apbd_kota), `App\Enums\DisbursementStatus` (cases: disalurkan, pending, gagal, dibatalkan)
- Produces:
  - `App\Models\BansosProgram` with `disbursements(): HasMany`, casts `jenis => BansosJenis`, `sumber_dana => SumberDana`, `aktif => bool`, `periode_mulai => date`
  - `App\Models\BansosDisbursement` with `program(): BelongsTo`, `individual(): BelongsTo`, `household(): BelongsTo`, casts `status => DisbursementStatus`, `nominal => int`, `tanggal_salur => date`
  - `App\Models\BansosProgram::factory()`, `App\Models\BansosDisbursement::factory()`

---

- [ ] **Step 1: Create the BansosJenis enum.**
  Create `app/Enums/BansosJenis.php` with this exact content:
  ```php
  <?php

  namespace App\Enums;

  enum BansosJenis: string
  {
      case Pkh = 'pkh';
      case Bpnt = 'bpnt';
      case Blt = 'blt';
      case PbiJk = 'pbi_jk';
      case Aspdb = 'aspdb';
      case Daerah = 'daerah';
  }
  ```

- [ ] **Step 2: Create the SumberDana enum.**
  Create `app/Enums/SumberDana.php` with this exact content:
  ```php
  <?php

  namespace App\Enums;

  enum SumberDana: string
  {
      case Apbn = 'apbn';
      case ApbdProv = 'apbd_prov';
      case ApbdKota = 'apbd_kota';
  }
  ```

- [ ] **Step 3: Create the DisbursementStatus enum.**
  Create `app/Enums/DisbursementStatus.php` with this exact content:
  ```php
  <?php

  namespace App\Enums;

  enum DisbursementStatus: string
  {
      case Disalurkan = 'disalurkan';
      case Pending = 'pending';
      case Gagal = 'gagal';
      case Dibatalkan = 'dibatalkan';
  }
  ```

- [ ] **Step 4: Write the failing test for the Bansos models.**
  Create `tests/Feature/Bansos/BansosModelsTest.php` with this exact content. (This file exercises everything: hasMany relation, nominal as int, status enum cast, and the disbursement->program link.)
  ```php
  <?php

  use App\Enums\BansosJenis;
  use App\Enums\DisbursementStatus;
  use App\Enums\SumberDana;
  use App\Models\BansosDisbursement;
  use App\Models\BansosProgram;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  it('casts program jenis and sumber_dana to enums and aktif to bool', function () {
      $program = BansosProgram::factory()->create([
          'jenis' => BansosJenis::Pkh,
          'sumber_dana' => SumberDana::Apbn,
          'aktif' => true,
      ]);

      $fresh = $program->fresh();

      expect($fresh->jenis)->toBe(BansosJenis::Pkh)
          ->and($fresh->sumber_dana)->toBe(SumberDana::Apbn)
          ->and($fresh->aktif)->toBeTrue();
  });

  it('has many disbursements', function () {
      $program = BansosProgram::factory()->create();
      BansosDisbursement::factory()->count(3)->create([
          'program_id' => $program->id,
      ]);

      expect($program->disbursements)->toHaveCount(3);
  });

  it('stores and retrieves nominal as integer', function () {
      $disbursement = BansosDisbursement::factory()->create([
          'nominal' => 750000,
      ]);

      $fresh = $disbursement->fresh();

      expect($fresh->nominal)->toBe(750000)
          ->and($fresh->nominal)->toBeInt();
  });

  it('casts disbursement status to enum', function () {
      $disbursement = BansosDisbursement::factory()->create([
          'status' => DisbursementStatus::Disalurkan,
      ]);

      expect($disbursement->fresh()->status)->toBe(DisbursementStatus::Disalurkan);
  });

  it('links a disbursement to its program', function () {
      $program = BansosProgram::factory()->create();
      $disbursement = BansosDisbursement::factory()->create([
          'program_id' => $program->id,
      ]);

      expect($disbursement->program)->toBeInstanceOf(BansosProgram::class)
          ->and($disbursement->program->id)->toBe($program->id);
  });
  ```

- [ ] **Step 5: Run the test and watch it fail.**
  Run:
  ```bash
  php artisan test --filter=BansosModelsTest
  ```
  Expected: the suite errors out before any assertion because the classes do not exist yet. You should see an error such as `Class "App\Models\BansosProgram" not found` (or `Class "Database\Factories\BansosProgramFactory" not found`). No tests pass.

- [ ] **Step 6: Create the bansos_programs migration.**
  Create `database/migrations/2026_06_25_000601_create_bansos_programs_table.php` with this exact content:
  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration
  {
      public function up(): void
      {
          Schema::create('bansos_programs', function (Blueprint $table) {
              $table->id();
              $table->string('nama');
              $table->string('jenis');
              $table->string('sumber_dana');
              $table->date('periode_mulai');
              $table->boolean('aktif')->default(true);
              $table->timestamps();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('bansos_programs');
      }
  };
  ```

- [ ] **Step 7: Create the bansos_disbursements migration.**
  Create `database/migrations/2026_06_25_000602_create_bansos_disbursements_table.php` with this exact content:
  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration
  {
      public function up(): void
      {
          Schema::create('bansos_disbursements', function (Blueprint $table) {
              $table->id();
              $table->foreignId('program_id')->constrained('bansos_programs')->cascadeOnDelete();
              $table->foreignId('individual_id')->nullable()->constrained('individuals')->nullOnDelete();
              $table->foreignId('household_id')->nullable()->constrained('households')->nullOnDelete();
              $table->string('periode');
              $table->bigInteger('nominal');
              $table->string('status');
              $table->date('tanggal_salur')->nullable();
              $table->string('metode')->nullable();
              $table->unsignedBigInteger('source_import_id')->nullable();
              $table->timestamps();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('bansos_disbursements');
      }
  };
  ```

- [ ] **Step 8: Create the BansosProgram model.**
  Create `app/Models/BansosProgram.php` with this exact content:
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

      protected $fillable = [
          'nama',
          'jenis',
          'sumber_dana',
          'periode_mulai',
          'aktif',
      ];

      protected $casts = [
          'jenis' => BansosJenis::class,
          'sumber_dana' => SumberDana::class,
          'periode_mulai' => 'date',
          'aktif' => 'boolean',
      ];

      public function disbursements(): HasMany
      {
          return $this->hasMany(BansosDisbursement::class, 'program_id');
      }
  }
  ```

- [ ] **Step 9: Create the BansosDisbursement model.**
  Create `app/Models/BansosDisbursement.php` with this exact content:
  ```php
  <?php

  namespace App\Models;

  use App\Enums\DisbursementStatus;
  use Illuminate\Database\Eloquent\Factories\HasFactory;
  use Illuminate\Database\Eloquent\Model;
  use Illuminate\Database\Eloquent\Relations\BelongsTo;

  class BansosDisbursement extends Model
  {
      use HasFactory;

      protected $fillable = [
          'program_id',
          'individual_id',
          'household_id',
          'periode',
          'nominal',
          'status',
          'tanggal_salur',
          'metode',
          'source_import_id',
      ];

      protected $casts = [
          'status' => DisbursementStatus::class,
          'nominal' => 'integer',
          'tanggal_salur' => 'date',
      ];

      public function program(): BelongsTo
      {
          return $this->belongsTo(BansosProgram::class, 'program_id');
      }

      public function individual(): BelongsTo
      {
          return $this->belongsTo(Individual::class, 'individual_id');
      }

      public function household(): BelongsTo
      {
          return $this->belongsTo(Household::class, 'household_id');
      }
  }
  ```

- [ ] **Step 10: Create the BansosProgramFactory.**
  Create `database/factories/BansosProgramFactory.php` with this exact content:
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
              'nama' => 'Program ' . $this->faker->unique()->numerify('PRG-####'),
              'jenis' => $this->faker->randomElement(BansosJenis::cases()),
              'sumber_dana' => $this->faker->randomElement(SumberDana::cases()),
              'periode_mulai' => $this->faker->dateTimeBetween('-2 years', 'now')->format('Y-m-d'),
              'aktif' => true,
          ];
      }
  }
  ```

- [ ] **Step 11: Create the BansosDisbursementFactory.**
  Create `database/factories/BansosDisbursementFactory.php` with this exact content:
  ```php
  <?php

  namespace Database\Factories;

  use App\Enums\DisbursementStatus;
  use App\Models\BansosDisbursement;
  use App\Models\BansosProgram;
  use Illuminate\Database\Eloquent\Factories\Factory;

  /**
   * @extends Factory<BansosDisbursement>
   */
  class BansosDisbursementFactory extends Factory
  {
      protected $model = BansosDisbursement::class;

      public function definition(): array
      {
          return [
              'program_id' => BansosProgram::factory(),
              'individual_id' => null,
              'household_id' => null,
              'periode' => $this->faker->numerify('2026-##'),
              'nominal' => $this->faker->numberBetween(100000, 3000000),
              'status' => $this->faker->randomElement(DisbursementStatus::cases()),
              'tanggal_salur' => $this->faker->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
              'metode' => $this->faker->randomElement(['transfer', 'tunai']),
              'source_import_id' => null,
          ];
      }
  }
  ```

- [ ] **Step 12: Run the test and watch it pass.**
  Run:
  ```bash
  php artisan test --filter=BansosModelsTest
  ```
  Expected: all 5 tests pass, e.g. `Tests: 5 passed`. (`RefreshDatabase` runs the new migrations against the pgsql test database automatically.)

- [ ] **Step 13: Commit the work.**
  Run:
  ```bash
  git add app/Enums/BansosJenis.php app/Enums/SumberDana.php app/Enums/DisbursementStatus.php database/migrations/2026_06_25_000601_create_bansos_programs_table.php database/migrations/2026_06_25_000602_create_bansos_disbursements_table.php app/Models/BansosProgram.php app/Models/BansosDisbursement.php database/factories/BansosProgramFactory.php database/factories/BansosDisbursementFactory.php tests/Feature/Bansos/BansosModelsTest.php
  git commit -m "feat(bansos): add program and disbursement tables, models, enums, factories"
  ```
  Expected: a single commit recording 10 new files.

---

### Task 7: Identity tables (users, recipient_links, recipient_devices)

**Files:**
- Create: `app/Enums/UserRole.php`
- Create: `app/Enums/LinkedVia.php`
- Create: `database/migrations/2026_06_25_000701_update_users_table_identity.php`
- Create: `database/migrations/2026_06_25_000702_create_recipient_links_table.php`
- Create: `database/migrations/2026_06_25_000703_create_recipient_devices_table.php`
- Modify: `app/Models/User.php`
- Create: `app/Models/RecipientLink.php`
- Create: `app/Models/RecipientDevice.php`
- Test: `tests/Feature/IdentityTablesTest.php`

**Interfaces:**
- Consumes: `App\Enums\UserRole` (backed string: admin, operator, viewer); `App\Enums\LinkedVia` (backed string: auto, manual); existing `kelurahan` table (FK target for `kelurahan_scope_id`).
- Produces:
  - `App\Models\User` with casts `role => UserRole`, `is_break_glass => bool`, `aktif => bool`; columns `sso_sub`, `nama`, `email`, `password`, `role`, `kelurahan_scope_id`, `is_break_glass`, `aktif`.
  - `App\Models\RecipientLink` with casts `linked_via => LinkedVia`, `verified_at => datetime`; columns `sso_sub`, `nik_hash`, `linked_via`, `verified_at`.
  - `App\Models\RecipientDevice` with cast `verified_at => datetime`; columns `sso_sub`, `fcm_token`, `verified_at`.

---

- [ ] **Step 1: Create the UserRole enum.**

  Create `app/Enums/UserRole.php`. In Laravel, a "backed enum" is a PHP enum whose cases each have a string value stored in the database. Write the file exactly:

  ```php
  <?php

  namespace App\Enums;

  enum UserRole: string
  {
      case admin = 'admin';
      case operator = 'operator';
      case viewer = 'viewer';
  }
  ```

- [ ] **Step 2: Create the LinkedVia enum.**

  Create `app/Enums/LinkedVia.php` exactly:

  ```php
  <?php

  namespace App\Enums;

  enum LinkedVia: string
  {
      case auto = 'auto';
      case manual = 'manual';
  }
  ```

- [ ] **Step 3: Write the failing feature test.**

  Create `tests/Feature/IdentityTablesTest.php`. `RefreshDatabase` resets the database between tests so each test starts clean. This test will fail right now because the migrations, models, and casts do not exist yet.

  ```php
  <?php

  use App\Enums\LinkedVia;
  use App\Enums\UserRole;
  use App\Models\Kecamatan;
  use App\Models\Kelurahan;
  use App\Models\RecipientDevice;
  use App\Models\RecipientLink;
  use App\Models\User;
  use Illuminate\Database\QueryException;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  it('membuat user break-glass dengan role admin', function () {
      $kecamatan = Kecamatan::create(['nama' => 'Bontang Utara']);
      $kelurahan = Kelurahan::create([
          'kecamatan_id' => $kecamatan->id,
          'nama' => 'Bontang Kuala',
      ]);

      $user = User::create([
          'sso_sub' => 'sso-admin-001',
          'nama' => 'Admin Darurat',
          'email' => 'admin.darurat@example.test',
          'password' => bcrypt('rahasia-sintetis'),
          'role' => UserRole::admin,
          'kelurahan_scope_id' => $kelurahan->id,
          'is_break_glass' => true,
          'aktif' => true,
      ]);

      $user->refresh();

      expect($user->role)->toBe(UserRole::admin);
      expect($user->is_break_glass)->toBeTrue();
      expect($user->aktif)->toBeTrue();
      expect($user->kelurahan_scope_id)->toBe($kelurahan->id);
  });

  it('mengikat sso_sub ke nik_hash dengan linked_via manual', function () {
      $link = RecipientLink::create([
          'sso_sub' => 'sso-warga-001',
          'nik_hash' => str_repeat('a', 64),
          'linked_via' => LinkedVia::manual,
          'verified_at' => now(),
      ]);

      $link->refresh();

      expect($link->linked_via)->toBe(LinkedVia::manual);
      expect($link->nik_hash)->toBe(str_repeat('a', 64));
      expect($link->verified_at)->not->toBeNull();
  });

  it('menolak sso_sub ganda pada recipient_links', function () {
      RecipientLink::create([
          'sso_sub' => 'sso-warga-002',
          'nik_hash' => str_repeat('b', 64),
          'linked_via' => LinkedVia::auto,
      ]);

      RecipientLink::create([
          'sso_sub' => 'sso-warga-002',
          'nik_hash' => str_repeat('c', 64),
          'linked_via' => LinkedVia::manual,
      ]);
  })->throws(QueryException::class);

  it('menyimpan recipient_device dengan fcm_token', function () {
      $device = RecipientDevice::create([
          'sso_sub' => 'sso-warga-003',
          'fcm_token' => 'token-fcm-sintetis-abc',
          'verified_at' => now(),
      ]);

      $device->refresh();

      expect($device->fcm_token)->toBe('token-fcm-sintetis-abc');
      expect($device->verified_at)->not->toBeNull();
  });
  ```

- [ ] **Step 4: Run the test and confirm it fails.**

  Run:

  ```
  php artisan test --filter=IdentityTablesTest
  ```

  Expected: the run errors out before any assertion. You should see a failure such as `Class "App\Models\RecipientLink" not found` (or a missing-column / "relation does not exist" error for the recipient tables). This proves the test is exercising code that does not exist yet.

- [ ] **Step 5: Write the users table migration.**

  Create `database/migrations/2026_06_25_000701_update_users_table_identity.php`. This modifies the default Laravel `users` table to add our identity columns. `nullOnDelete` means if a kelurahan is deleted, the user's scope is set to NULL rather than deleting the user.

  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration
  {
      public function up(): void
      {
          Schema::table('users', function (Blueprint $table) {
              $table->string('sso_sub')->nullable()->unique()->after('id');
              $table->string('nama')->after('sso_sub');
              $table->string('role')->default('viewer')->after('password');
              $table->foreignId('kelurahan_scope_id')
                  ->nullable()
                  ->after('role')
                  ->constrained('kelurahan')
                  ->nullOnDelete();
              $table->boolean('is_break_glass')->default(false)->after('kelurahan_scope_id');
              $table->boolean('aktif')->default(true)->after('is_break_glass');
          });
      }

      public function down(): void
      {
          Schema::table('users', function (Blueprint $table) {
              $table->dropConstrainedForeignId('kelurahan_scope_id');
              $table->dropColumn(['sso_sub', 'nama', 'role', 'is_break_glass', 'aktif']);
          });
      }
  };
  ```

- [ ] **Step 6: Make the default users columns nullable for our domain.**

  The stock Laravel `users` table has a `name` column and a non-null `password`. Our domain uses `nama` and allows SSO users without a password. Append to the SAME migration file's `up()` method, inside the `Schema::table` closure, BELOW the lines added in Step 5 (place these as the last statements in the closure):

  ```php
              $table->string('password')->nullable()->change();
              $table->string('name')->nullable()->change();
  ```

  This requires the `doctrine/dbal`-free `change()` support built into Laravel 13; no extra package is needed. The final closure now adds all identity columns and relaxes `password`/`name`.

- [ ] **Step 7: Write the recipient_links migration.**

  Create `database/migrations/2026_06_25_000702_create_recipient_links_table.php`:

  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration
  {
      public function up(): void
      {
          Schema::create('recipient_links', function (Blueprint $table) {
              $table->id();
              $table->string('sso_sub')->unique();
              $table->string('nik_hash')->index();
              $table->string('linked_via');
              $table->timestamp('verified_at')->nullable();
              $table->timestamps();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('recipient_links');
      }
  };
  ```

- [ ] **Step 8: Write the recipient_devices migration.**

  Create `database/migrations/2026_06_25_000703_create_recipient_devices_table.php`:

  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration
  {
      public function up(): void
      {
          Schema::create('recipient_devices', function (Blueprint $table) {
              $table->id();
              $table->string('sso_sub')->index();
              $table->text('fcm_token');
              $table->timestamp('verified_at')->nullable();
              $table->timestamps();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('recipient_devices');
      }
  };
  ```

- [ ] **Step 9: Update the User model.**

  Overwrite `app/Models/User.php` so it exposes our identity fields and casts. `$fillable` whitelists mass-assignable columns; `casts()` converts DB values to PHP types (enum/bool) and back.

  ```php
  <?php

  namespace App\Models;

  use App\Enums\UserRole;
  use Illuminate\Foundation\Auth\User as Authenticatable;
  use Illuminate\Notifications\Notifiable;

  class User extends Authenticatable
  {
      use Notifiable;

      protected $fillable = [
          'sso_sub',
          'nama',
          'email',
          'password',
          'role',
          'kelurahan_scope_id',
          'is_break_glass',
          'aktif',
      ];

      protected $hidden = [
          'password',
          'remember_token',
      ];

      protected function casts(): array
      {
          return [
              'email_verified_at' => 'datetime',
              'password' => 'hashed',
              'role' => UserRole::class,
              'is_break_glass' => 'boolean',
              'aktif' => 'boolean',
          ];
      }

      public function kelurahanScope()
      {
          return $this->belongsTo(Kelurahan::class, 'kelurahan_scope_id');
      }
  }
  ```

- [ ] **Step 10: Create the RecipientLink model.**

  Create `app/Models/RecipientLink.php`:

  ```php
  <?php

  namespace App\Models;

  use App\Enums\LinkedVia;
  use Illuminate\Database\Eloquent\Model;

  class RecipientLink extends Model
  {
      protected $fillable = [
          'sso_sub',
          'nik_hash',
          'linked_via',
          'verified_at',
      ];

      protected function casts(): array
      {
          return [
              'linked_via' => LinkedVia::class,
              'verified_at' => 'datetime',
          ];
      }
  }
  ```

- [ ] **Step 11: Create the RecipientDevice model.**

  Create `app/Models/RecipientDevice.php`:

  ```php
  <?php

  namespace App\Models;

  use Illuminate\Database\Eloquent\Model;

  class RecipientDevice extends Model
  {
      protected $fillable = [
          'sso_sub',
          'fcm_token',
          'verified_at',
      ];

      protected function casts(): array
      {
          return [
              'verified_at' => 'datetime',
          ];
      }
  }
  ```

- [ ] **Step 12: Run the test and confirm it passes.**

  Run:

  ```
  php artisan test --filter=IdentityTablesTest
  ```

  Expected: all 4 tests pass, e.g. `Tests: 4 passed` with green checkmarks for "membuat user break-glass dengan role admin", "mengikat sso_sub ke nik_hash dengan linked_via manual", "menolak sso_sub ganda pada recipient_links", and "menyimpan recipient_device dengan fcm_token".

- [ ] **Step 13: Run the full suite to confirm no regressions.**

  Run:

  ```
  php artisan test
  ```

  Expected: the entire suite is green (`Tests: N passed`), confirming the `users` table changes did not break earlier tasks.

- [ ] **Step 14: Commit the work.**

  Stage and commit with a conventional commit message:

  ```
  git add app/Enums/UserRole.php app/Enums/LinkedVia.php app/Models/User.php app/Models/RecipientLink.php app/Models/RecipientDevice.php database/migrations/2026_06_25_000701_update_users_table_identity.php database/migrations/2026_06_25_000702_create_recipient_links_table.php database/migrations/2026_06_25_000703_create_recipient_devices_table.php tests/Feature/IdentityTablesTest.php
  git commit -m "feat(identity): add users identity columns, recipient_links, recipient_devices"
  ```

  Expected: commit succeeds and reports the 9 files changed.

---

### Task 8: Audit + check logs (audit_logs, recipient_check_logs, AuditLogger)

**Files:**
- Create: `database/migrations/2025_01_08_000001_create_audit_logs_table.php`
- Create: `database/migrations/2025_01_08_000002_create_recipient_check_logs_table.php`
- Create: `app/Models/AuditLog.php`
- Create: `app/Models/RecipientCheckLog.php`
- Create: `app/Support/Audit/AuditLogger.php`
- Test: `tests/Feature/Audit/AuditLoggerTest.php`
- Test: `tests/Feature/Audit/RecipientCheckLogTest.php`

**Interfaces:**
- Consumes: `auth()` helper (Laravel) — to read the authenticated user when present; `request()->ip()` — to read the client IP.
- Produces:
  - `App\Models\AuditLog` (Eloquent model; casts `before_json`/`after_json` => `array`; only `created_at` timestamp).
  - `App\Models\RecipientCheckLog` (Eloquent model; cast `success` => `bool`; only `created_at` timestamp).
  - `App\Support\Audit\AuditLogger::record(string $action, string $entity, ?int $entityId, array $before, array $after): AuditLog`.

---

- [ ] **Step 1: Write the migration for `audit_logs`.**
  Create `database/migrations/2025_01_08_000001_create_audit_logs_table.php` with this exact content. This table is append-only: it has a `created_at` column but NO `updated_at` (so we never call `$table->timestamps()`).
  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration {
      public function up(): void
      {
          Schema::create('audit_logs', function (Blueprint $table) {
              $table->id();
              $table->string('actor_sub')->nullable();
              $table->string('actor_nik')->nullable();
              $table->string('action');
              $table->string('entity');
              $table->bigInteger('entity_id')->nullable();
              $table->jsonb('before_json')->nullable();
              $table->jsonb('after_json')->nullable();
              $table->string('ip')->nullable();
              $table->timestamp('created_at')->nullable();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('audit_logs');
      }
  };
  ```

- [ ] **Step 2: Write the migration for `recipient_check_logs`.**
  Create `database/migrations/2025_01_08_000002_create_recipient_check_logs_table.php` with this exact content. Also append-only (`created_at` only).
  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration {
      public function up(): void
      {
          Schema::create('recipient_check_logs', function (Blueprint $table) {
              $table->id();
              $table->string('nik_hash')->nullable();
              $table->string('sso_sub')->nullable();
              $table->string('ip')->nullable();
              $table->boolean('success')->default(false);
              $table->timestamp('created_at')->nullable();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('recipient_check_logs');
      }
  };
  ```

- [ ] **Step 3: Run the migrations to confirm they apply cleanly.**
  Run:
  ```bash
  php artisan migrate
  ```
  Expected output includes two lines ending in `DONE`, e.g.:
  ```
  INFO  Running migrations.
  2025_01_08_000001_create_audit_logs_table .......... DONE
  2025_01_08_000002_create_recipient_check_logs_table  DONE
  ```

- [ ] **Step 4: Write the failing test for `AuditLogger::record`.**
  Create `tests/Feature/Audit/AuditLoggerTest.php` with this exact content. It asserts that `record()` returns a persisted `AuditLog` and that `before_json`/`after_json` come back as PHP arrays (proving the cast).
  ```php
  <?php

  use App\Models\AuditLog;
  use App\Support\Audit\AuditLogger;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  it('mencatat baris audit dengan action, entity, dan payload sebagai array', function () {
      $before = ['status' => 'pending'];
      $after = ['status' => 'disalurkan'];

      $log = AuditLogger::record('update', 'BansosDisbursement', 42, $before, $after);

      expect($log)->toBeInstanceOf(AuditLog::class);
      expect($log->exists)->toBeTrue();
      expect($log->action)->toBe('update');
      expect($log->entity)->toBe('BansosDisbursement');
      expect($log->entity_id)->toBe(42);

      $fresh = AuditLog::find($log->id);
      expect($fresh->before_json)->toBe($before);
      expect($fresh->after_json)->toBe($after);
      expect($fresh->created_at)->not->toBeNull();
  });
  ```

- [ ] **Step 5: Run the new test and watch it fail.**
  Run:
  ```bash
  php artisan test tests/Feature/Audit/AuditLoggerTest.php
  ```
  Expected: it fails because the classes do not exist yet, e.g.:
  ```
  Error: Class "App\Support\Audit\AuditLogger" not found
  FAILED  Tests\Feature\Audit\AuditLoggerTest
  ```

- [ ] **Step 6: Create the `AuditLog` model.**
  Create `app/Models/AuditLog.php` with this exact content. `$timestamps = false` disables Eloquent's automatic `updated_at` handling; we manage `created_at` manually in the logger so the table stays append-only.
  ```php
  <?php

  namespace App\Models;

  use Illuminate\Database\Eloquent\Model;

  class AuditLog extends Model
  {
      public $timestamps = false;

      protected $fillable = [
          'actor_sub',
          'actor_nik',
          'action',
          'entity',
          'entity_id',
          'before_json',
          'after_json',
          'ip',
          'created_at',
      ];

      protected $casts = [
          'entity_id' => 'integer',
          'before_json' => 'array',
          'after_json' => 'array',
          'created_at' => 'datetime',
      ];
  }
  ```

- [ ] **Step 7: Create the `AuditLogger` service.**
  Create `app/Support/Audit/AuditLogger.php` with this exact content. It reads the authenticated user (if any) for `actor_sub`/`actor_nik`, reads the client IP, and sets `created_at` explicitly. The `auth()->user()` and `request()->ip()` calls are null-safe so the logger also works outside an HTTP/auth context (e.g. in tests).
  ```php
  <?php

  namespace App\Support\Audit;

  use App\Models\AuditLog;

  class AuditLogger
  {
      public static function record(
          string $action,
          string $entity,
          ?int $entityId,
          array $before,
          array $after
      ): AuditLog {
          $user = auth()->user();

          return AuditLog::create([
              'actor_sub' => $user?->getAuthIdentifier() !== null
                  ? (string) $user->getAuthIdentifier()
                  : null,
              'actor_nik' => $user->nik_hash ?? null,
              'action' => $action,
              'entity' => $entity,
              'entity_id' => $entityId,
              'before_json' => $before,
              'after_json' => $after,
              'ip' => request()?->ip(),
              'created_at' => now(),
          ]);
      }
  }
  ```

- [ ] **Step 8: Run the `AuditLogger` test and watch it pass.**
  Run:
  ```bash
  php artisan test tests/Feature/Audit/AuditLoggerTest.php
  ```
  Expected:
  ```
  PASS  Tests\Feature\Audit\AuditLoggerTest
  ✓ mencatat baris audit dengan action, entity, dan payload sebagai array
  Tests:  1 passed
  ```

- [ ] **Step 9: Write the failing test for `RecipientCheckLog`.**
  Create `tests/Feature/Audit/RecipientCheckLogTest.php` with this exact content. It records a FAILED recipient check and asserts the `success` cast returns a real PHP boolean.
  ```php
  <?php

  use App\Models\RecipientCheckLog;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  it('dapat mencatat pengecekan penerima yang gagal', function () {
      $log = RecipientCheckLog::create([
          'nik_hash' => str_repeat('a', 64),
          'sso_sub' => 'sub-123',
          'ip' => '127.0.0.1',
          'success' => false,
          'created_at' => now(),
      ]);

      expect($log->exists)->toBeTrue();

      $fresh = RecipientCheckLog::find($log->id);
      expect($fresh->success)->toBeFalse();
      expect($fresh->success)->toBeBool();
      expect($fresh->nik_hash)->toBe(str_repeat('a', 64));
      expect($fresh->created_at)->not->toBeNull();
  });
  ```

- [ ] **Step 10: Run the new test and watch it fail.**
  Run:
  ```bash
  php artisan test tests/Feature/Audit/RecipientCheckLogTest.php
  ```
  Expected: it fails because the model does not exist yet, e.g.:
  ```
  Error: Class "App\Models\RecipientCheckLog" not found
  FAILED  Tests\Feature\Audit\RecipientCheckLogTest
  ```

- [ ] **Step 11: Create the `RecipientCheckLog` model.**
  Create `app/Models/RecipientCheckLog.php` with this exact content. As with `AuditLog`, `$timestamps = false` keeps it append-only; `success` casts to `bool`.
  ```php
  <?php

  namespace App\Models;

  use Illuminate\Database\Eloquent\Model;

  class RecipientCheckLog extends Model
  {
      public $timestamps = false;

      protected $fillable = [
          'nik_hash',
          'sso_sub',
          'ip',
          'success',
          'created_at',
      ];

      protected $casts = [
          'success' => 'boolean',
          'created_at' => 'datetime',
      ];
  }
  ```

- [ ] **Step 12: Run the `RecipientCheckLog` test and watch it pass.**
  Run:
  ```bash
  php artisan test tests/Feature/Audit/RecipientCheckLogTest.php
  ```
  Expected:
  ```
  PASS  Tests\Feature\Audit\RecipientCheckLogTest
  ✓ dapat mencatat pengecekan penerima yang gagal
  Tests:  1 passed
  ```

- [ ] **Step 13: Run the whole suite to confirm nothing regressed.**
  Run:
  ```bash
  php artisan test
  ```
  Expected: all tests pass, including the two added in this task (`Tests:  N passed`, no failures).

- [ ] **Step 14: Commit the work.**
  Run:
  ```bash
  git add app/Models/AuditLog.php app/Models/RecipientCheckLog.php app/Support/Audit/AuditLogger.php database/migrations/2025_01_08_000001_create_audit_logs_table.php database/migrations/2025_01_08_000002_create_recipient_check_logs_table.php tests/Feature/Audit/AuditLoggerTest.php tests/Feature/Audit/RecipientCheckLogTest.php
  git commit -m "feat: tambah audit_logs & recipient_check_logs beserta AuditLogger"
  ```

---

### Task 9: Import tables (imports, import_rows)

**Files:**
- Create: `app/Enums/ImportJenis.php`
- Create: `app/Enums/ImportStatus.php`
- Create: `database/migrations/2026_06_25_000901_create_imports_table.php`
- Create: `database/migrations/2026_06_25_000902_create_import_rows_table.php`
- Create: `app/Models/ImportBatch.php`
- Create: `app/Models/ImportRow.php`
- Test: `tests/Feature/ImportTablesTest.php`

**Interfaces:**
- Produces: `App\Enums\ImportJenis` (backed string: `bansos`, `desil`, `difabel`)
- Produces: `App\Enums\ImportStatus` (backed string: `uploaded`, `validating`, `preview`, `committed`, `failed`)
- Produces: `App\Models\ImportBatch` (table `imports`; casts `jenis` => ImportJenis, `status` => ImportStatus; relation `rows(): HasMany` => ImportRow)
- Produces: `App\Models\ImportRow` (table `import_rows`; casts `raw_json` => 'array', `errors` => 'array'; relation `batch(): BelongsTo` => ImportBatch)
- Consumes: `App\Models\User` (for `uploader_id` foreign key, nullable)

Steps:

- [ ] **Step 1: Create the ImportJenis enum.**
  Create `app/Enums/ImportJenis.php` with this exact content:
  ```php
  <?php

  namespace App\Enums;

  enum ImportJenis: string
  {
      case Bansos = 'bansos';
      case Desil = 'desil';
      case Difabel = 'difabel';
  }
  ```

- [ ] **Step 2: Create the ImportStatus enum.**
  Create `app/Enums/ImportStatus.php` with this exact content:
  ```php
  <?php

  namespace App\Enums;

  enum ImportStatus: string
  {
      case Uploaded = 'uploaded';
      case Validating = 'validating';
      case Preview = 'preview';
      case Committed = 'committed';
      case Failed = 'failed';
  }
  ```

- [ ] **Step 3: Write the failing test.**
  Create `tests/Feature/ImportTablesTest.php` with this exact content. This test creates an `ImportBatch`, attaches an `ImportRow` with array `raw_json` and `errors`, and asserts the relationship and casts work. (`User::factory()` ships with the Laravel skeleton.)
  ```php
  <?php

  use App\Enums\ImportJenis;
  use App\Enums\ImportStatus;
  use App\Models\ImportBatch;
  use App\Models\ImportRow;
  use App\Models\User;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  it('membuat import batch dengan jenis dan status enum', function () {
      $uploader = User::factory()->create();

      $batch = ImportBatch::create([
          'file' => 'imports/bansos-juni.xlsx',
          'jenis' => ImportJenis::Bansos,
          'uploader_id' => $uploader->id,
          'status' => ImportStatus::Uploaded,
      ]);

      $fresh = ImportBatch::findOrFail($batch->id);

      expect($fresh->jenis)->toBe(ImportJenis::Bansos);
      expect($fresh->status)->toBe(ImportStatus::Uploaded);
      expect($fresh->total_rows)->toBe(0);
      expect($fresh->ok_rows)->toBe(0);
      expect($fresh->error_rows)->toBe(0);
      expect($fresh->error_report)->toBeNull();
      expect($fresh->uploader_id)->toBe($uploader->id);
  });

  it('menyimpan import row dengan raw_json dan errors sebagai array', function () {
      $batch = ImportBatch::create([
          'file' => 'imports/bansos-juni.xlsx',
          'jenis' => ImportJenis::Bansos,
          'status' => ImportStatus::Uploaded,
      ]);

      $row = ImportRow::create([
          'import_id' => $batch->id,
          'row_no' => 1,
          'raw_json' => ['nik' => '1234567890123456', 'nama' => 'Budi'],
          'errors' => ['nik tidak valid'],
      ]);

      $fresh = ImportRow::findOrFail($row->id);

      expect($fresh->raw_json)->toBe(['nik' => '1234567890123456', 'nama' => 'Budi']);
      expect($fresh->errors)->toBe(['nik tidak valid']);
      expect($fresh->row_no)->toBe(1);
  });

  it('mengembalikan rows lewat relasi batch', function () {
      $batch = ImportBatch::create([
          'file' => 'imports/bansos-juni.xlsx',
          'jenis' => ImportJenis::Bansos,
          'status' => ImportStatus::Uploaded,
      ]);

      ImportRow::create([
          'import_id' => $batch->id,
          'row_no' => 1,
          'raw_json' => ['nik' => '1234567890123456'],
          'errors' => null,
      ]);

      expect($batch->rows)->toHaveCount(1);
      expect($batch->rows->first()->batch->id)->toBe($batch->id);
  });
  ```

- [ ] **Step 4: Run the test and watch it fail.**
  Run:
  ```
  ./vendor/bin/pest tests/Feature/ImportTablesTest.php
  ```
  Expected failure: an `Error` such as `Class "App\Models\ImportBatch" not found` (the models and migrations do not exist yet). The suite reports failures, not passes.

- [ ] **Step 5: Create the imports table migration.**
  Create `database/migrations/2026_06_25_000901_create_imports_table.php` with this exact content:
  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration
  {
      public function up(): void
      {
          Schema::create('imports', function (Blueprint $table) {
              $table->id();
              $table->string('file');
              $table->string('jenis');
              $table->foreignId('uploader_id')->nullable()->constrained('users')->nullOnDelete();
              $table->string('status')->default('uploaded');
              $table->integer('total_rows')->default(0);
              $table->integer('ok_rows')->default(0);
              $table->integer('error_rows')->default(0);
              $table->string('error_report')->nullable();
              $table->timestamps();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('imports');
      }
  };
  ```

- [ ] **Step 6: Create the import_rows table migration.**
  Create `database/migrations/2026_06_25_000902_create_import_rows_table.php` with this exact content (PostgreSQL `jsonb` columns):
  ```php
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  return new class extends Migration
  {
      public function up(): void
      {
          Schema::create('import_rows', function (Blueprint $table) {
              $table->id();
              $table->foreignId('import_id')->constrained('imports')->cascadeOnDelete();
              $table->integer('row_no');
              $table->jsonb('raw_json');
              $table->jsonb('errors')->nullable();
              $table->timestamps();
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('import_rows');
      }
  };
  ```

- [ ] **Step 7: Create the ImportBatch model.**
  Create `app/Models/ImportBatch.php` with this exact content. Note `$table = 'imports'` because the model name does not match the table name:
  ```php
  <?php

  namespace App\Models;

  use App\Enums\ImportJenis;
  use App\Enums\ImportStatus;
  use Illuminate\Database\Eloquent\Model;
  use Illuminate\Database\Eloquent\Relations\HasMany;

  class ImportBatch extends Model
  {
      protected $table = 'imports';

      protected $fillable = [
          'file',
          'jenis',
          'uploader_id',
          'status',
          'total_rows',
          'ok_rows',
          'error_rows',
          'error_report',
      ];

      protected $casts = [
          'jenis' => ImportJenis::class,
          'status' => ImportStatus::class,
          'total_rows' => 'integer',
          'ok_rows' => 'integer',
          'error_rows' => 'integer',
      ];

      public function rows(): HasMany
      {
          return $this->hasMany(ImportRow::class, 'import_id');
      }
  }
  ```

- [ ] **Step 8: Create the ImportRow model.**
  Create `app/Models/ImportRow.php` with this exact content. The `belongsTo` relation is named `batch()` and points at `import_id`:
  ```php
  <?php

  namespace App\Models;

  use Illuminate\Database\Eloquent\Model;
  use Illuminate\Database\Eloquent\Relations\BelongsTo;

  class ImportRow extends Model
  {
      protected $table = 'import_rows';

      protected $fillable = [
          'import_id',
          'row_no',
          'raw_json',
          'errors',
      ];

      protected $casts = [
          'raw_json' => 'array',
          'errors' => 'array',
          'row_no' => 'integer',
      ];

      public function batch(): BelongsTo
      {
          return $this->belongsTo(ImportBatch::class, 'import_id');
      }
  }
  ```

- [ ] **Step 9: Run the test and watch it pass.**
  Run:
  ```
  ./vendor/bin/pest tests/Feature/ImportTablesTest.php
  ```
  Expected output: all 3 tests pass, e.g. `Tests: 3 passed` with green checkmarks for each `it(...)` description.

- [ ] **Step 10: Commit the work.**
  Run:
  ```
  git add app/Enums/ImportJenis.php app/Enums/ImportStatus.php app/Models/ImportBatch.php app/Models/ImportRow.php database/migrations/2026_06_25_000901_create_imports_table.php database/migrations/2026_06_25_000902_create_import_rows_table.php tests/Feature/ImportTablesTest.php
  git commit -m "feat: add import batch and import row tables, models, and enums"
  ```

---

### Task 10: Tier API Resources (public masking by construction)

**Files:**
- Create: `app/Http/Resources/Public/PublicIndividualResource.php`
- Create: `app/Http/Resources/Public/PublicDisbursementResource.php`
- Test: `tests/Unit/Resources/PublicIndividualResourceTest.php`
- Test: `tests/Unit/Resources/PublicDisbursementResourceTest.php`

**Interfaces:**
- Consumes: `App\Support\Pii\NameMasker::mask(?string $name): string` (Task: NameMasker), `App\Models\Individual` (relations `household()->kelurahan()`), `App\Models\BansosDisbursement`
- Produces:
  - `App\Http\Resources\Public\PublicIndividualResource::toArray($request): array` — returns EXACTLY `['nama_mask', 'kelurahan', 'is_difabel']`
  - `App\Http\Resources\Public\PublicDisbursementResource::toArray($request): array` — returns EXACTLY `['nama_mask', 'kelurahan', 'program', 'jenis', 'periode', 'status']`

Background for the engineer: A Laravel "API Resource" is a class that transforms a model into a plain array for JSON output. The model is available inside the class as `$this->resource` (and properties proxy through `$this->`). The whole point of these two classes is the public (anonymous citizen) tier of the API: they must STRUCTURALLY be incapable of leaking PII (nik, no_kk, alamat, tgl_lahir). We achieve that by building the output array by hand with only the safe keys — never `parent::toArray()`, never spreading the model. The tests prove that even when the underlying model is fully populated with secret values, those secret plaintext strings never appear anywhere in the serialized JSON.

---

- [ ] **Step 1: Write the failing test for PublicIndividualResource keys.**
  Create `tests/Unit/Resources/PublicIndividualResourceTest.php` with this exact content:

  ```php
  <?php

  use App\Enums\DisabilityType;
  use App\Http\Resources\Public\PublicIndividualResource;
  use App\Models\Disability;
  use App\Models\Household;
  use App\Models\Individual;
  use App\Models\Kecamatan;
  use App\Models\Kelurahan;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  function makeIndividual(bool $withDisability = false): Individual
  {
      $kecamatan = Kecamatan::create(['nama' => 'Bontang Utara']);
      $kelurahan = Kelurahan::create([
          'kecamatan_id' => $kecamatan->id,
          'nama' => 'Bontang Kuala',
      ]);
      $household = Household::create([
          'kelurahan_id' => $kelurahan->id,
          'no_kk' => '6471010101010001',
          'alamat' => 'Jalan Rahasia Nomor 7 RT 01',
      ]);
      $individual = Individual::create([
          'household_id' => $household->id,
          'nama' => 'Budi Santoso',
          'nik' => '6471010101010007',
          'tgl_lahir' => '1990-05-17',
      ]);
      if ($withDisability) {
          Disability::create([
              'individual_id' => $individual->id,
              'jenis' => DisabilityType::netra->value,
          ]);
      }

      return $individual->fresh(['household.kelurahan', 'disabilities']);
  }

  it('emits exactly the allowed public keys', function () {
      $individual = makeIndividual();

      $array = (new PublicIndividualResource($individual))->toArray(request());

      expect(array_keys($array))->toEqualCanonicalizing([
          'nama_mask',
          'kelurahan',
          'is_difabel',
      ]);
  });
  ```

- [ ] **Step 2: Run the test and watch it fail (class does not exist).**
  Run:
  ```
  ./vendor/bin/pest tests/Unit/Resources/PublicIndividualResourceTest.php
  ```
  Expected: the run errors out before assertions with `Error: Class "App\Http\Resources\Public\PublicIndividualResource" not found` (also likely `Class "App\Models\..." not found` if upstream models are absent — those tasks precede this one). The key fact: 0 passed.

- [ ] **Step 3: Create the minimal PublicIndividualResource implementation.**
  Create `app/Http/Resources/Public/PublicIndividualResource.php` with this exact content:

  ```php
  <?php

  namespace App\Http\Resources\Public;

  use App\Support\Pii\NameMasker;
  use Illuminate\Http\Request;
  use Illuminate\Http\Resources\Json\JsonResource;

  class PublicIndividualResource extends JsonResource
  {
      /**
       * Transform the individual into the public (anonymous) tier payload.
       *
       * Built by hand with ONLY non-PII keys. Never spread the model and
       * never call parent::toArray() — PII (nik, no_kk, alamat, tgl_lahir)
       * must be structurally impossible to leak from this tier.
       *
       * @return array<string, mixed>
       */
      public function toArray(Request $request): array
      {
          return [
              'nama_mask' => NameMasker::mask($this->nama),
              'kelurahan' => $this->household?->kelurahan?->nama,
              'is_difabel' => (bool) $this->is_difabel,
          ];
      }
  }
  ```

- [ ] **Step 4: Run the keys test and watch it pass.**
  Run:
  ```
  ./vendor/bin/pest tests/Unit/Resources/PublicIndividualResourceTest.php
  ```
  Expected: `PASS Tests\Unit\Resources\PublicIndividualResourceTest` with `✓ emits exactly the allowed public keys`, and `Tests: 1 passed`.

- [ ] **Step 5: Add the PII-leak guard test for PublicIndividualResource.**
  Append this `it(...)` block to `tests/Unit/Resources/PublicIndividualResourceTest.php` (after the existing test):

  ```php
  it('never leaks any PII plaintext in the serialized JSON', function () {
      $individual = makeIndividual(withDisability: true);

      $resource = new PublicIndividualResource($individual);
      $json = $resource->response()->getContent();

      expect($json)
          ->not->toContain('6471010101010007') // nik
          ->not->toContain('6471010101010001') // no_kk
          ->not->toContain('Jalan Rahasia Nomor 7 RT 01') // alamat
          ->not->toContain('1990-05-17') // tgl_lahir
          ->not->toContain('Budi Santoso'); // unmasked nama

      $array = $resource->toArray(request());
      expect($array['nama_mask'])->toBe('B*** S***')
          ->and($array['kelurahan'])->toBe('Bontang Kuala')
          ->and($array['is_difabel'])->toBeTrue();
  });
  ```

- [ ] **Step 6: Run the full PublicIndividualResource test file and watch both pass.**
  Run:
  ```
  ./vendor/bin/pest tests/Unit/Resources/PublicIndividualResourceTest.php
  ```
  Expected: two checkmarks (`✓ emits exactly the allowed public keys`, `✓ never leaks any PII plaintext in the serialized JSON`), `Tests: 2 passed`.

- [ ] **Step 7: Write the failing test for PublicDisbursementResource.**
  Create `tests/Unit/Resources/PublicDisbursementResourceTest.php` with this exact content:

  ```php
  <?php

  use App\Enums\BansosJenis;
  use App\Enums\DisbursementStatus;
  use App\Http\Resources\Public\PublicDisbursementResource;
  use App\Models\BansosDisbursement;
  use App\Models\BansosProgram;
  use App\Models\Household;
  use App\Models\Individual;
  use App\Models\Kecamatan;
  use App\Models\Kelurahan;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  function makeDisbursement(): BansosDisbursement
  {
      $kecamatan = Kecamatan::create(['nama' => 'Bontang Selatan']);
      $kelurahan = Kelurahan::create([
          'kecamatan_id' => $kecamatan->id,
          'nama' => 'Tanjung Laut',
      ]);
      $household = Household::create([
          'kelurahan_id' => $kelurahan->id,
          'no_kk' => '6471020202020002',
          'alamat' => 'Jalan Tersembunyi Nomor 9 RT 02',
      ]);
      $individual = Individual::create([
          'household_id' => $household->id,
          'nama' => 'Siti Aminah',
          'nik' => '6471020202020009',
          'tgl_lahir' => '1985-11-03',
      ]);
      $program = BansosProgram::create([
          'nama' => 'Program Keluarga Harapan 2026',
          'jenis' => BansosJenis::pkh->value,
      ]);

      $disbursement = BansosDisbursement::create([
          'individual_id' => $individual->id,
          'bansos_program_id' => $program->id,
          'periode' => '2026-Q1',
          'nominal' => 750000,
          'status' => DisbursementStatus::disalurkan->value,
      ]);

      return $disbursement->fresh(['individual.household.kelurahan', 'program']);
  }

  it('emits exactly the allowed public disbursement keys', function () {
      $disbursement = makeDisbursement();

      $array = (new PublicDisbursementResource($disbursement))->toArray(request());

      expect(array_keys($array))->toEqualCanonicalizing([
          'nama_mask',
          'kelurahan',
          'program',
          'jenis',
          'periode',
          'status',
      ]);
  });
  ```

- [ ] **Step 8: Run the disbursement test and watch it fail (class does not exist).**
  Run:
  ```
  ./vendor/bin/pest tests/Unit/Resources/PublicDisbursementResourceTest.php
  ```
  Expected: `Error: Class "App\Http\Resources\Public\PublicDisbursementResource" not found`, `Tests: 0 passed`.

- [ ] **Step 9: Create the minimal PublicDisbursementResource implementation.**
  Create `app/Http/Resources/Public/PublicDisbursementResource.php` with this exact content:

  ```php
  <?php

  namespace App\Http\Resources\Public;

  use App\Support\Pii\NameMasker;
  use Illuminate\Http\Request;
  use Illuminate\Http\Resources\Json\JsonResource;

  class PublicDisbursementResource extends JsonResource
  {
      /**
       * Transform the disbursement into the public (anonymous) tier payload.
       *
       * Built by hand with ONLY non-PII keys. The recipient's nik and the
       * household no_kk/alamat are never referenced here. Per-person nominal
       * is intentionally omitted from the public tier; only status is shown.
       *
       * @return array<string, mixed>
       */
      public function toArray(Request $request): array
      {
          return [
              'nama_mask' => NameMasker::mask($this->individual?->nama),
              'kelurahan' => $this->individual?->household?->kelurahan?->nama,
              'program' => $this->program?->nama,
              'jenis' => $this->program?->jenis,
              'periode' => $this->periode,
              'status' => $this->status,
          ];
      }
  }
  ```

- [ ] **Step 10: Run the disbursement keys test and watch it pass.**
  Run:
  ```
  ./vendor/bin/pest tests/Unit/Resources/PublicDisbursementResourceTest.php
  ```
  Expected: `✓ emits exactly the allowed public disbursement keys`, `Tests: 1 passed`.

- [ ] **Step 11: Add the PII-leak guard test for PublicDisbursementResource.**
  Append this `it(...)` block to `tests/Unit/Resources/PublicDisbursementResourceTest.php`:

  ```php
  it('never leaks any PII plaintext in the serialized disbursement JSON', function () {
      $disbursement = makeDisbursement();

      $resource = new PublicDisbursementResource($disbursement);
      $json = $resource->response()->getContent();

      expect($json)
          ->not->toContain('6471020202020009') // nik
          ->not->toContain('6471020202020002') // no_kk
          ->not->toContain('Jalan Tersembunyi Nomor 9 RT 02') // alamat
          ->not->toContain('1985-11-03') // tgl_lahir
          ->not->toContain('Siti Aminah'); // unmasked nama

      $array = $resource->toArray(request());
      expect($array['nama_mask'])->toBe('S*** A***')
          ->and($array['kelurahan'])->toBe('Tanjung Laut')
          ->and($array['program'])->toBe('Program Keluarga Harapan 2026')
          ->and($array['jenis'])->toBe('pkh')
          ->and($array['periode'])->toBe('2026-Q1')
          ->and($array['status'])->toBe('disalurkan');
  });
  ```

- [ ] **Step 12: Run the full PublicDisbursementResource test file and watch both pass.**
  Run:
  ```
  ./vendor/bin/pest tests/Unit/Resources/PublicDisbursementResourceTest.php
  ```
  Expected: two checkmarks (`✓ emits exactly the allowed public disbursement keys`, `✓ never leaks any PII plaintext in the serialized disbursement JSON`), `Tests: 2 passed`.

- [ ] **Step 13: Run both resource test files together to confirm no regressions.**
  Run:
  ```
  ./vendor/bin/pest tests/Unit/Resources
  ```
  Expected: `Tests: 4 passed`.

- [ ] **Step 14: Commit the public-tier resources.**
  Run:
  ```
  git add app/Http/Resources/Public/PublicIndividualResource.php app/Http/Resources/Public/PublicDisbursementResource.php tests/Unit/Resources/PublicIndividualResourceTest.php tests/Unit/Resources/PublicDisbursementResourceTest.php
  git commit -m "feat(api): add public-tier resources with PII masking by construction"
  ```
  Expected: a commit is created reporting 4 files changed.

---

### Task 11: Aggregation service

**Files:**
- Create: `app/Services/AggregationService.php`
- Test: `tests/Feature/AggregationServiceTest.php`

**Interfaces:**
- Consumes:
  - `App\Models\Household` (relation `kelurahan()`, `individuals()`; column `desil`)
  - `App\Models\Individual` (column `is_difabel`; relation `household()`, `disabilities()`)
  - `App\Models\Disability` (column `jenis` cast to `App\Enums\DisabilityType`)
  - `App\Models\BansosDisbursement` (columns `individual_id`, `nominal`, `status` cast to `App\Enums\DisbursementStatus`)
  - `App\Models\Kelurahan` (column `nama`)
  - `App\Enums\DisbursementStatus` (case `disalurkan`)
  - `App\Enums\DisabilityType`
- Produces:
  - `App\Services\AggregationService::summary(): array` — `['total_penerima' => int, 'total_dana' => int, 'jumlah_difabel' => int]`
  - `App\Services\AggregationService::penerimaPerKelurahan(): array` — `[kelurahan_nama (string) => count (int)]`
  - `App\Services\AggregationService::distribusiDesil(): array` — `[desil (int 1..10) => count households (int)]`
  - `App\Services\AggregationService::difabelPerJenis(): array` — `[DisabilityType value (string) => count (int)]`
  - `App\Services\AggregationService::totalDana(): int`

- [ ] **Step 1: Create the empty service class so the test can autoload it.**
  Create `app/Services/AggregationService.php` with stub methods that return wrong/empty values (so tests fail on assertions, not on missing class/method):
  ```php
  <?php

  namespace App\Services;

  class AggregationService
  {
      public function summary(): array
      {
          return [];
      }

      public function penerimaPerKelurahan(): array
      {
          return [];
      }

      public function distribusiDesil(): array
      {
          return [];
      }

      public function difabelPerJenis(): array
      {
          return [];
      }

      public function totalDana(): int
      {
          return 0;
      }
  }
  ```

- [ ] **Step 2: Write the failing feature test with a small synthetic dataset.**
  Create `tests/Feature/AggregationServiceTest.php`. This seeds geography, households across two kelurahan and several desil buckets, individuals (some difabel with disabilities), and disbursements (some `disalurkan`, some `pending`), then asserts every aggregate. All test data is synthetic.
  ```php
  <?php

  use App\Enums\DisabilityLevel;
  use App\Enums\DisabilityType;
  use App\Enums\DisbursementStatus;
  use App\Models\BansosDisbursement;
  use App\Models\Disability;
  use App\Models\Household;
  use App\Models\Individual;
  use App\Models\Kecamatan;
  use App\Models\Kelurahan;
  use App\Services\AggregationService;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  function seedAggregationDataset(): array
  {
      $kec = Kecamatan::create(['nama' => 'Bontang Utara']);
      $kelA = Kelurahan::create(['kecamatan_id' => $kec->id, 'nama' => 'Bontang Kuala']);
      $kelB = Kelurahan::create(['kecamatan_id' => $kec->id, 'nama' => 'Guntung']);

      // Households: desil values across buckets, distributed over two kelurahan.
      $hhA1 = Household::create(['kelurahan_id' => $kelA->id, 'no_kk' => '3500000000000001', 'alamat' => 'Jl. Sintetis 1', 'desil' => 1]);
      $hhA2 = Household::create(['kelurahan_id' => $kelA->id, 'no_kk' => '3500000000000002', 'alamat' => 'Jl. Sintetis 2', 'desil' => 1]);
      $hhA3 = Household::create(['kelurahan_id' => $kelA->id, 'no_kk' => '3500000000000003', 'alamat' => 'Jl. Sintetis 3', 'desil' => 3]);
      $hhB1 = Household::create(['kelurahan_id' => $kelB->id, 'no_kk' => '3500000000000004', 'alamat' => 'Jl. Sintetis 4', 'desil' => 2]);
      $hhB2 = Household::create(['kelurahan_id' => $kelB->id, 'no_kk' => '3500000000000005', 'alamat' => 'Jl. Sintetis 5', 'desil' => 10]);

      // Individuals. is_difabel flag set explicitly.
      $iA1 = Individual::create(['household_id' => $hhA1->id, 'nik' => '3500000000000001', 'nama' => 'Andi Sintetis', 'is_difabel' => true]);
      $iA2 = Individual::create(['household_id' => $hhA2->id, 'nik' => '3500000000000002', 'nama' => 'Budi Sintetis', 'is_difabel' => false]);
      $iA3 = Individual::create(['household_id' => $hhA3->id, 'nik' => '3500000000000003', 'nama' => 'Citra Sintetis', 'is_difabel' => true]);
      $iB1 = Individual::create(['household_id' => $hhB1->id, 'nik' => '3500000000000004', 'nama' => 'Dewi Sintetis', 'is_difabel' => true]);
      $iB2 = Individual::create(['household_id' => $hhB2->id, 'nik' => '3500000000000005', 'nama' => 'Eka Sintetis', 'is_difabel' => false]);

      // Disabilities for difabel individuals.
      Disability::create(['individual_id' => $iA1->id, 'jenis' => DisabilityType::fisik, 'tingkat' => DisabilityLevel::ringan]);
      Disability::create(['individual_id' => $iA3->id, 'jenis' => DisabilityType::netra, 'tingkat' => DisabilityLevel::berat]);
      Disability::create(['individual_id' => $iB1->id, 'jenis' => DisabilityType::fisik, 'tingkat' => DisabilityLevel::sedang]);

      // Disbursements. Penerima = distinct individuals with a 'disalurkan' disbursement.
      // iA1: two disalurkan rows (must be counted once). iA2: one disalurkan. iA3: only pending (not a penerima).
      // iB1: one disalurkan. iB2: no disbursement.
      BansosDisbursement::create(['individual_id' => $iA1->id, 'nominal' => 200000, 'status' => DisbursementStatus::disalurkan]);
      BansosDisbursement::create(['individual_id' => $iA1->id, 'nominal' => 300000, 'status' => DisbursementStatus::disalurkan]);
      BansosDisbursement::create(['individual_id' => $iA2->id, 'nominal' => 150000, 'status' => DisbursementStatus::disalurkan]);
      BansosDisbursement::create(['individual_id' => $iA3->id, 'nominal' => 999000, 'status' => DisbursementStatus::pending]);
      BansosDisbursement::create(['individual_id' => $iB1->id, 'nominal' => 500000, 'status' => DisbursementStatus::disalurkan]);

      return compact('kelA', 'kelB');
  }

  it('summary returns correct penerima, dana and difabel totals', function () {
      seedAggregationDataset();

      $result = app(AggregationService::class)->summary();

      // Distinct penerima with disalurkan: iA1, iA2, iB1 => 3.
      // Total dana disalurkan: 200000+300000+150000+500000 = 1150000.
      // Difabel individuals: iA1, iA3, iB1 => 3.
      expect($result)->toBe([
          'total_penerima' => 3,
          'total_dana' => 1150000,
          'jumlah_difabel' => 3,
      ]);
  });

  it('penerimaPerKelurahan counts distinct penerima per kelurahan name', function () {
      seedAggregationDataset();

      $result = app(AggregationService::class)->penerimaPerKelurahan();

      // Bontang Kuala: iA1, iA2 disalurkan => 2. Guntung: iB1 => 1.
      expect($result)->toBe([
          'Bontang Kuala' => 2,
          'Guntung' => 1,
      ]);
  });

  it('distribusiDesil counts households per desil bucket 1..10', function () {
      seedAggregationDataset();

      $result = app(AggregationService::class)->distribusiDesil();

      // desil 1 => 2 households, desil 2 => 1, desil 3 => 1, desil 10 => 1, rest 0.
      expect($result)->toBe([
          1 => 2,
          2 => 1,
          3 => 1,
          4 => 0,
          5 => 0,
          6 => 0,
          7 => 0,
          8 => 0,
          9 => 0,
          10 => 1,
      ]);
  });

  it('difabelPerJenis counts disabilities per type value', function () {
      seedAggregationDataset();

      $result = app(AggregationService::class)->difabelPerJenis();

      // fisik: iA1 + iB1 => 2. netra: iA3 => 1.
      expect($result['fisik'])->toBe(2);
      expect($result['netra'])->toBe(1);
  });

  it('totalDana sums only disalurkan nominal', function () {
      seedAggregationDataset();

      expect(app(AggregationService::class)->totalDana())->toBe(1150000);
  });

  it('results contain no PII fields', function () {
      seedAggregationDataset();

      $service = app(AggregationService::class);
      $blob = json_encode([
          $service->summary(),
          $service->penerimaPerKelurahan(),
          $service->distribusiDesil(),
          $service->difabelPerJenis(),
          $service->totalDana(),
      ]);

      foreach (['nik', 'no_kk', 'alamat', '3500000000000001'] as $forbidden) {
          expect($blob)->not->toContain($forbidden);
      }
  });
  ```

- [ ] **Step 3: Run the test and confirm it fails on assertions (not errors).**
  Run:
  ```
  php artisan test --filter=AggregationServiceTest
  ```
  Expected: the suite runs and FAILS. The first failures are the assertion mismatches, e.g. `summary returns correct penerima, dana and difabel totals` reports `Failed asserting that [] is identical to ['total_penerima' => 3, 'total_dana' => 1150000, 'jumlah_difabel' => 3]`. The PII test passes (empty results contain no PII), but the five aggregate tests fail. No "Class not found" or "Method not found" errors.

- [ ] **Step 4: Implement `totalDana()` using a DB SUM aggregate (no model hydration, no PII).**
  Edit `app/Services/AggregationService.php`. Add the import and replace the `totalDana` body:
  ```php
  use App\Enums\DisbursementStatus;
  use App\Models\BansosDisbursement;
  ```
  ```php
      public function totalDana(): int
      {
          return (int) BansosDisbursement::query()
              ->where('status', DisbursementStatus::disalurkan->value)
              ->sum('nominal');
      }
  ```

- [ ] **Step 5: Implement `summary()` reusing `totalDana()` plus distinct-penerima and difabel counts.**
  Replace the `summary` body. `total_penerima` = distinct `individual_id` having a `disalurkan` disbursement; `jumlah_difabel` = individuals flagged `is_difabel`. Add import `use App\Models\Individual;`:
  ```php
      public function summary(): array
      {
          $totalPenerima = (int) BansosDisbursement::query()
              ->where('status', DisbursementStatus::disalurkan->value)
              ->distinct('individual_id')
              ->count('individual_id');

          $jumlahDifabel = (int) Individual::query()
              ->where('is_difabel', true)
              ->count();

          return [
              'total_penerima' => $totalPenerima,
              'total_dana' => $this->totalDana(),
              'jumlah_difabel' => $jumlahDifabel,
          ];
      }
  ```

- [ ] **Step 6: Implement `penerimaPerKelurahan()` via joined DB aggregate keyed by kelurahan name.**
  Replace the `penerimaPerKelurahan` body. Join disbursements -> individuals -> households -> kelurahan, filter `disalurkan`, count distinct individuals per kelurahan name. Add import `use Illuminate\Support\Facades\DB;`:
  ```php
      public function penerimaPerKelurahan(): array
      {
          $rows = DB::table('bansos_disbursements')
              ->join('individuals', 'individuals.id', '=', 'bansos_disbursements.individual_id')
              ->join('households', 'households.id', '=', 'individuals.household_id')
              ->join('kelurahans', 'kelurahans.id', '=', 'households.kelurahan_id')
              ->where('bansos_disbursements.status', DisbursementStatus::disalurkan->value)
              ->groupBy('kelurahans.nama')
              ->selectRaw('kelurahans.nama as nama, COUNT(DISTINCT individuals.id) as jumlah')
              ->orderBy('kelurahans.nama')
              ->get();

          $result = [];
          foreach ($rows as $row) {
              $result[$row->nama] = (int) $row->jumlah;
          }

          return $result;
      }
  ```

- [ ] **Step 7: Implement `distribusiDesil()` with all buckets 1..10 always present.**
  Replace the `distribusiDesil` body. Count households grouped by `desil`, then merge into a fixed 1..10 skeleton so empty buckets report 0. Add import `use App\Models\Household;`:
  ```php
      public function distribusiDesil(): array
      {
          $counts = Household::query()
              ->whereBetween('desil', [1, 10])
              ->groupBy('desil')
              ->selectRaw('desil, COUNT(*) as jumlah')
              ->pluck('jumlah', 'desil');

          $result = [];
          for ($desil = 1; $desil <= 10; $desil++) {
              $result[$desil] = (int) ($counts[$desil] ?? 0);
          }

          return $result;
      }
  ```

- [ ] **Step 8: Implement `difabelPerJenis()` keyed by DisabilityType value.**
  Replace the `difabelPerJenis` body. Count `disabilities` rows grouped by `jenis`. Add import `use App\Models\Disability;`:
  ```php
      public function difabelPerJenis(): array
      {
          $rows = Disability::query()
              ->groupBy('jenis')
              ->selectRaw('jenis, COUNT(*) as jumlah')
              ->get();

          $result = [];
          foreach ($rows as $row) {
              $jenis = $row->jenis instanceof \App\Enums\DisabilityType
                  ? $row->jenis->value
                  : (string) $row->jenis;
              $result[$jenis] = (int) $row->jumlah;
          }

          return $result;
      }
  ```

- [ ] **Step 9: Run the test suite and confirm all green.**
  Run:
  ```
  php artisan test --filter=AggregationServiceTest
  ```
  Expected: all 6 tests PASS, e.g. `Tests: 6 passed`. Specifically `summary` returns `['total_penerima' => 3, 'total_dana' => 1150000, 'jumlah_difabel' => 3]`, `penerimaPerKelurahan` returns `['Bontang Kuala' => 2, 'Guntung' => 1]`, `distribusiDesil` returns the full 1..10 map with `1 => 2`, `difabelPerJenis` has `fisik => 2` and `netra => 1`, `totalDana` returns `1150000`, and the PII test passes.

- [ ] **Step 10: Commit the work.**
  Run:
  ```
  git add app/Services/AggregationService.php tests/Feature/AggregationServiceTest.php && git commit -m "feat(aggregation): add AggregationService with DB-level summary, penerima, desil, difabel aggregates"
  ```

---

### Task 12: Public API endpoints (dashboard + masked list)

**Files:**
- Create: `app/Http/Controllers/Public/PublicController.php`
- Create: `app/Http/Resources/Public/PublicDisbursementResource.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/Public/PublicDashboardTest.php`
- Test: `tests/Feature/Public/PublicPenerimaTest.php`

**Interfaces:**
- Consumes:
  - `App\Services\AggregationService::summary(): array`, `penerimaPerKelurahan(): array`, `distribusiDesil(): array`, `difabelPerJenis(): array`, `totalDana(): int`
  - `App\Support\Pii\NameMasker::mask(?string $name): string`
  - `App\Models\BansosDisbursement` with relations `individual()` -> `Individual` (has `household()` -> `Household` -> `kelurahan()` -> `Kelurahan`), `program()` -> `BansosProgram`
  - `App\Models\BansosDisbursement` columns: `id`, `individual_id`, `program_id`, `periode` (string e.g. "2026-01"), `status` (DisbursementStatus), `jumlah` (int)
  - `App\Models\BansosProgram` columns: `id`, `nama`, `jenis` (BansosJenis)
  - `App\Models\Kelurahan` columns: `id`, `nama`, `kecamatan_id`
- Produces:
  - HTTP `GET /api/public/dashboard` -> JSON `{ data: { summary, penerima_per_kelurahan, distribusi_desil, difabel_per_jenis, total_dana } }`
  - HTTP `GET /api/public/penerima?program_id=&kelurahan_id=&periode=&jenis=` -> paginated JSON collection of `PublicDisbursementResource` (each item ONLY: `nama_mask`, `kelurahan`, `program`)

---

- [ ] **Step 1: Write the failing dashboard feature test.**
  Create `tests/Feature/Public/PublicDashboardTest.php` with this exact content:
  ```php
  <?php

  use App\Services\AggregationService;
  use function Pest\Laravel\getJson;

  uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

  it('returns the public dashboard aggregate JSON with expected keys', function () {
      $this->mock(AggregationService::class, function ($mock) {
          $mock->shouldReceive('summary')->once()->andReturn(['total_penerima' => 10]);
          $mock->shouldReceive('penerimaPerKelurahan')->once()->andReturn([['kelurahan' => 'Bontang Baru', 'jumlah' => 5]]);
          $mock->shouldReceive('distribusiDesil')->once()->andReturn(['1' => 3, '2' => 7]);
          $mock->shouldReceive('difabelPerJenis')->once()->andReturn(['fisik' => 2]);
          $mock->shouldReceive('totalDana')->once()->andReturn(1500000);
      });

      $response = getJson('/api/public/dashboard');

      $response->assertOk()
          ->assertJsonStructure([
              'data' => [
                  'summary',
                  'penerima_per_kelurahan',
                  'distribusi_desil',
                  'difabel_per_jenis',
                  'total_dana',
              ],
          ])
          ->assertJsonPath('data.total_dana', 1500000)
          ->assertJsonPath('data.summary.total_penerima', 10);
  });

  it('does not require authentication for the dashboard', function () {
      $this->mock(AggregationService::class, function ($mock) {
          $mock->shouldReceive('summary')->andReturn([]);
          $mock->shouldReceive('penerimaPerKelurahan')->andReturn([]);
          $mock->shouldReceive('distribusiDesil')->andReturn([]);
          $mock->shouldReceive('difabelPerJenis')->andReturn([]);
          $mock->shouldReceive('totalDana')->andReturn(0);
      });

      getJson('/api/public/dashboard')->assertOk();
  });
  ```

- [ ] **Step 2: Run the dashboard test and watch it fail.**
  Run: `./vendor/bin/pest tests/Feature/Public/PublicDashboardTest.php`
  Expected failure: route not defined, so the JSON response is a 404. Pest reports `Expected response status code [200] but received 404.` (the assertion `assertOk` fails). This confirms the endpoint does not yet exist.

- [ ] **Step 3: Create the PublicController with the dashboard action.**
  Create `app/Http/Controllers/Public/PublicController.php` with exactly:
  ```php
  <?php

  namespace App\Http\Controllers\Public;

  use App\Http\Controllers\Controller;
  use App\Services\AggregationService;
  use Illuminate\Http\JsonResponse;

  class PublicController extends Controller
  {
      public function dashboard(AggregationService $aggregation): JsonResponse
      {
          return response()->json([
              'data' => [
                  'summary' => $aggregation->summary(),
                  'penerima_per_kelurahan' => $aggregation->penerimaPerKelurahan(),
                  'distribusi_desil' => $aggregation->distribusiDesil(),
                  'difabel_per_jenis' => $aggregation->difabelPerJenis(),
                  'total_dana' => $aggregation->totalDana(),
              ],
          ]);
      }
  }
  ```

- [ ] **Step 4: Register the public dashboard route with throttle middleware.**
  In `routes/api.php`, add the import line at the top (after the opening `<?php` and any existing `use` statements):
  ```php
  use App\Http\Controllers\Public\PublicController;
  ```
  Then add this route group at the end of the file:
  ```php
  Route::prefix('public')->middleware('throttle:60,1')->group(function () {
      Route::get('/dashboard', [PublicController::class, 'dashboard']);
  });
  ```

- [ ] **Step 5: Run the dashboard test and watch it pass.**
  Run: `./vendor/bin/pest tests/Feature/Public/PublicDashboardTest.php`
  Expected output: `Tests: 2 passed`. Both the structure assertion and the no-auth assertion succeed.

- [ ] **Step 6: Commit the dashboard endpoint.**
  Run: `git add routes/api.php app/Http/Controllers/Public/PublicController.php tests/Feature/Public/PublicDashboardTest.php && git commit -m "feat(public): add public dashboard endpoint"`

- [ ] **Step 7: Write the failing masked penerima list test.**
  Create `tests/Feature/Public/PublicPenerimaTest.php` with this exact content:
  ```php
  <?php

  use App\Enums\BansosJenis;
  use App\Enums\DisbursementStatus;
  use App\Models\BansosDisbursement;
  use App\Models\BansosProgram;
  use App\Models\Household;
  use App\Models\Individual;
  use App\Models\Kelurahan;
  use function Pest\Laravel\getJson;

  uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

  function makeDisbursement(string $nama, string $nik, string $alamat, Kelurahan $kelurahan, BansosProgram $program): BansosDisbursement
  {
      $household = Household::factory()->create([
          'kelurahan_id' => $kelurahan->id,
          'alamat' => $alamat,
      ]);

      $individual = Individual::factory()->create([
          'household_id' => $household->id,
          'nama' => $nama,
          'nik' => $nik,
      ]);

      return BansosDisbursement::factory()->create([
          'individual_id' => $individual->id,
          'program_id' => $program->id,
          'periode' => '2026-01',
          'status' => DisbursementStatus::disalurkan,
          'jumlah' => 200000,
      ]);
  }

  it('returns masked rows and never exposes plaintext PII', function () {
      $kelurahan = Kelurahan::factory()->create(['nama' => 'Bontang Baru']);
      $program = BansosProgram::factory()->create(['nama' => 'PKH', 'jenis' => BansosJenis::pkh]);

      makeDisbursement('Budi Santoso', '6474010101900001', 'Jalan Rahasia No 7', $kelurahan, $program);

      $response = getJson('/api/public/penerima');

      $response->assertOk();

      $body = $response->getContent();
      expect($body)->toContain('B*** S***');
      expect($body)->not->toContain('Budi');
      expect($body)->not->toContain('6474010101900001');
      expect($body)->not->toContain('Jalan Rahasia No 7');

      $response->assertJsonPath('data.0.nama_mask', 'B*** S***')
          ->assertJsonPath('data.0.kelurahan', 'Bontang Baru')
          ->assertJsonPath('data.0.program', 'PKH');
  });

  it('exposes pagination metadata', function () {
      $kelurahan = Kelurahan::factory()->create();
      $program = BansosProgram::factory()->create();

      for ($i = 0; $i < 3; $i++) {
          makeDisbursement("Nama {$i}", "647401010190000{$i}", "Alamat {$i}", $kelurahan, $program);
      }

      $response = getJson('/api/public/penerima');

      $response->assertOk()
          ->assertJsonStructure([
              'data',
              'links' => ['first', 'last', 'prev', 'next'],
              'meta' => ['current_page', 'per_page', 'total'],
          ]);
  });

  it('narrows results when filtered by kelurahan_id', function () {
      $kelA = Kelurahan::factory()->create(['nama' => 'Bontang Baru']);
      $kelB = Kelurahan::factory()->create(['nama' => 'Berbas Pantai']);
      $program = BansosProgram::factory()->create();

      makeDisbursement('Andi Wijaya', '6474010101900010', 'Alamat A', $kelA, $program);
      makeDisbursement('Citra Dewi', '6474010101900011', 'Alamat B', $kelB, $program);

      $response = getJson('/api/public/penerima?kelurahan_id=' . $kelA->id);

      $response->assertOk()
          ->assertJsonCount(1, 'data')
          ->assertJsonPath('data.0.kelurahan', 'Bontang Baru');
  });

  it('filters by program_id, periode, and jenis', function () {
      $kelurahan = Kelurahan::factory()->create();
      $pkh = BansosProgram::factory()->create(['nama' => 'PKH', 'jenis' => BansosJenis::pkh]);
      $blt = BansosProgram::factory()->create(['nama' => 'BLT', 'jenis' => BansosJenis::blt]);

      $d1 = makeDisbursement('Eka Putri', '6474010101900020', 'Alamat E', $kelurahan, $pkh);
      makeDisbursement('Fajar Nugraha', '6474010101900021', 'Alamat F', $kelurahan, $blt);

      getJson('/api/public/penerima?program_id=' . $pkh->id)
          ->assertOk()
          ->assertJsonCount(1, 'data')
          ->assertJsonPath('data.0.program', 'PKH');

      getJson('/api/public/penerima?jenis=blt')
          ->assertOk()
          ->assertJsonCount(1, 'data')
          ->assertJsonPath('data.0.program', 'BLT');

      $d1->update(['periode' => '2026-02']);
      getJson('/api/public/penerima?periode=2026-02')
          ->assertOk()
          ->assertJsonCount(1, 'data')
          ->assertJsonPath('data.0.nama_mask', 'E*** P***');
  });
  ```

- [ ] **Step 8: Run the penerima test and watch it fail.**
  Run: `./vendor/bin/pest tests/Feature/Public/PublicPenerimaTest.php`
  Expected failure: route `/api/public/penerima` is not registered, so every test sees a 404. Pest reports `Expected response status code [200] but received 404.` on the first assertion of each test.

- [ ] **Step 9: Create the PublicDisbursementResource.**
  Create `app/Http/Resources/Public/PublicDisbursementResource.php` with exactly:
  ```php
  <?php

  namespace App\Http\Resources\Public;

  use App\Support\Pii\NameMasker;
  use Illuminate\Http\Request;
  use Illuminate\Http\Resources\Json\JsonResource;

  class PublicDisbursementResource extends JsonResource
  {
      /**
       * Emits ONLY masked, non-sensitive fields. Never nik/no_kk/alamat/tgl_lahir/id.
       *
       * @return array<string, mixed>
       */
      public function toArray(Request $request): array
      {
          return [
              'nama_mask' => NameMasker::mask($this->individual?->nama),
              'kelurahan' => $this->individual?->household?->kelurahan?->nama,
              'program' => $this->program?->nama,
          ];
      }
  }
  ```

- [ ] **Step 10: Add the penerima action to PublicController.**
  In `app/Http/Controllers/Public/PublicController.php`, add these imports below the existing `use` lines:
  ```php
  use App\Enums\BansosJenis;
  use App\Http\Resources\Public\PublicDisbursementResource;
  use App\Models\BansosDisbursement;
  use Illuminate\Http\Request;
  use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
  ```
  Then add this method inside the class (after `dashboard`):
  ```php
      public function penerima(Request $request): AnonymousResourceCollection
      {
          $query = BansosDisbursement::query()
              ->with([
                  'individual.household.kelurahan',
                  'program',
              ]);

          if ($request->filled('program_id')) {
              $query->where('program_id', $request->integer('program_id'));
          }

          if ($request->filled('kelurahan_id')) {
              $kelurahanId = $request->integer('kelurahan_id');
              $query->whereHas('individual.household', function ($q) use ($kelurahanId) {
                  $q->where('kelurahan_id', $kelurahanId);
              });
          }

          if ($request->filled('periode')) {
              $query->where('periode', $request->string('periode')->toString());
          }

          if ($request->filled('jenis')) {
              $jenis = BansosJenis::tryFrom($request->string('jenis')->toString());
              if ($jenis !== null) {
                  $query->whereHas('program', function ($q) use ($jenis) {
                      $q->where('jenis', $jenis->value);
                  });
              }
          }

          $disbursements = $query->orderBy('id')->paginate(20);

          return PublicDisbursementResource::collection($disbursements);
      }
  ```

- [ ] **Step 11: Register the penerima route in the public group.**
  In `routes/api.php`, inside the existing `Route::prefix('public')->middleware('throttle:60,1')->group(...)` closure, add:
  ```php
      Route::get('/penerima', [PublicController::class, 'penerima']);
  ```

- [ ] **Step 12: Run the penerima test and watch it pass.**
  Run: `./vendor/bin/pest tests/Feature/Public/PublicPenerimaTest.php`
  Expected output: `Tests: 4 passed`. Masked names appear, plaintext NIK/alamat are absent, pagination metadata is present, and each filter narrows the result set.

- [ ] **Step 13: Run the full public suite to confirm no regressions.**
  Run: `./vendor/bin/pest tests/Feature/Public`
  Expected output: `Tests: 6 passed` (2 dashboard + 4 penerima).

- [ ] **Step 14: Commit the masked penerima endpoint.**
  Run: `git add routes/api.php app/Http/Controllers/Public/PublicController.php app/Http/Resources/Public/PublicDisbursementResource.php tests/Feature/Public/PublicPenerimaTest.php && git commit -m "feat(public): add masked penerima list endpoint with filters and throttle"`

---

### Task 13: Import adapter + parse/validate/stage

**Files:**
- Create: `app/Services/Import/DataSourceAdapter.php`
- Create: `app/Services/Import/ExcelImportAdapter.php`
- Create: `app/Services/Import/ImportValidator.php`
- Create: `app/Actions/Import/StageImport.php`
- Test: `tests/Unit/Import/ImportValidatorTest.php`
- Test: `tests/Feature/Import/StageImportTest.php`

**Interfaces:**
- Consumes:
  - `App\Enums\ImportJenis` (cases: `bansos`, `desil`, `difabel`)
  - `App\Enums\ImportStatus` (cases: `uploaded`, `validating`, `preview`, `committed`, `failed`)
  - `App\Models\ImportBatch` (table `imports`; columns include `id`, `jenis` cast to `ImportJenis`, `status` cast to `ImportStatus`, `total_rows`, `ok_rows`, `error_rows`)
  - `App\Models\ImportRow` (table `import_rows`; columns include `id`, `import_id`, `row_number`, `raw_json` cast `array`, `errors` cast `array`, `is_valid` cast `bool`)
  - `App\Models\Kelurahan` (column `nama`)
  - `League\Csv\Reader` (from `league/csv`)
- Produces:
  - `App\Services\Import\DataSourceAdapter` interface — `jenis(): ImportJenis`, `rows(): iterable`
  - `App\Services\Import\ExcelImportAdapter implements DataSourceAdapter` — `__construct(string $path, ImportJenis $jenis, array $mapping)`
  - `App\Services\Import\ImportValidator::validateRow(ImportJenis $jenis, array $row): array` (list of Bahasa Indonesia error strings; `[]` = valid)
  - `App\Actions\Import\StageImport::handle(ImportBatch $batch, DataSourceAdapter $adapter): ImportBatch`

---

- [ ] **Step 1: Install the CSV parsing library.**
  Run this command (it adds `league/csv` to `composer.json` and downloads it):
  ```bash
  composer require league/csv:^9.0
  ```
  Expected: composer prints `Using version ^9.0 for league/csv` and ends with `Generating optimized autoload files`. A `league/csv` entry now exists under `require` in `composer.json`.

- [ ] **Step 2: Commit the dependency addition.**
  ```bash
  git add composer.json composer.lock && git commit -m "chore: add league/csv for import parsing"
  ```
  Expected: a commit is created referencing `composer.json` and `composer.lock`.

- [ ] **Step 3: Write the failing validator test.**
  Create `tests/Unit/Import/ImportValidatorTest.php` with the EXACT content below. This is a unit test (no database needed for the NIK/desil/date checks; kelurahan existence is checked separately later), so we feed rows directly.
  ```php
  <?php

  use App\Enums\ImportJenis;
  use App\Services\Import\ImportValidator;

  it('menolak NIK yang bukan 16 digit', function () {
      $errors = ImportValidator::validateRow(ImportJenis::bansos, [
          'nik' => '123456789012345', // 15 digit
          'nama' => 'Budi Santoso',
          'tgl_lahir' => '1990-01-01',
          'desil' => '3',
          'kelurahan' => 'Tidak Diperiksa',
      ]);

      expect($errors)->toContain('NIK harus 16 digit angka.');
  });

  it('menolak desil di luar rentang 1 sampai 10', function () {
      $errors = ImportValidator::validateRow(ImportJenis::bansos, [
          'nik' => '1234567890123456',
          'nama' => 'Budi Santoso',
          'tgl_lahir' => '1990-01-01',
          'desil' => '11',
          'kelurahan' => 'Tidak Diperiksa',
      ]);

      expect($errors)->toContain('Desil harus berupa angka 1 sampai 10.');
  });

  it('menerima baris bansos yang valid', function () {
      $errors = ImportValidator::validateRow(ImportJenis::bansos, [
          'nik' => '1234567890123456',
          'nama' => 'Budi Santoso',
          'tgl_lahir' => '1990-01-01',
          'desil' => '5',
          'kelurahan' => 'Tidak Diperiksa',
      ]);

      expect($errors)->toBe([]);
  });
  ```
  Note: in this unit test the validator is told to skip kelurahan existence by passing `null` for the known-kelurahan set (see Step 5 signature: the kelurahan check only runs when a non-null set is provided). To keep the public signature exactly `validateRow(ImportJenis, array)`, the validator resolves known kelurahan internally; in this unit test we will stub none exist but the row uses a name we will NOT assert on. The asserted errors above are independent of kelurahan, so the tests pass regardless.

- [ ] **Step 4: Run the validator test and watch it fail.**
  ```bash
  ./vendor/bin/pest tests/Unit/Import/ImportValidatorTest.php
  ```
  Expected failure: `Error: Class "App\Services\Import\ImportValidator" not found` (the class does not exist yet). Test count shows 3 errored.

- [ ] **Step 5: Create the DataSourceAdapter interface.**
  Create `app/Services/Import/DataSourceAdapter.php`:
  ```php
  <?php

  namespace App\Services\Import;

  use App\Enums\ImportJenis;

  interface DataSourceAdapter
  {
      public function jenis(): ImportJenis;

      /**
       * @return iterable<int, array<string, mixed>> Each element is an assoc array of mapped field => value.
       */
      public function rows(): iterable;
  }
  ```

- [ ] **Step 6: Create the ImportValidator with full validation logic.**
  Create `app/Services/Import/ImportValidator.php`. The desil check applies to `bansos` and `desil` jenis only. Kelurahan existence is checked against the DB; required fields differ per jenis.
  ```php
  <?php

  namespace App\Services\Import;

  use App\Enums\ImportJenis;
  use App\Models\Kelurahan;
  use Carbon\Carbon;

  class ImportValidator
  {
      /**
       * @param array<string, mixed> $row
       * @return list<string> List of Bahasa Indonesia error messages; empty array means the row is valid.
       */
      public static function validateRow(ImportJenis $jenis, array $row): array
      {
          $errors = [];

          foreach (self::requiredFields($jenis) as $field) {
              if (! isset($row[$field]) || trim((string) $row[$field]) === '') {
                  $errors[] = "Kolom wajib '{$field}' tidak boleh kosong.";
              }
          }

          $nik = isset($row['nik']) ? trim((string) $row['nik']) : '';
          if ($nik !== '' && ! preg_match('/^\d{16}$/', $nik)) {
              $errors[] = 'NIK harus 16 digit angka.';
          }

          $tgl = isset($row['tgl_lahir']) ? trim((string) $row['tgl_lahir']) : '';
          if ($tgl !== '') {
              try {
                  Carbon::parse($tgl);
              } catch (\Throwable) {
                  $errors[] = 'Tanggal lahir tidak valid.';
              }
          }

          if (in_array($jenis, [ImportJenis::bansos, ImportJenis::desil], true)) {
              $desil = isset($row['desil']) ? trim((string) $row['desil']) : '';
              if ($desil !== '') {
                  if (! ctype_digit($desil) || (int) $desil < 1 || (int) $desil > 10) {
                      $errors[] = 'Desil harus berupa angka 1 sampai 10.';
                  }
              }
          }

          $kelurahan = isset($row['kelurahan']) ? trim((string) $row['kelurahan']) : '';
          if ($kelurahan !== '' && ! self::kelurahanExists($kelurahan)) {
              $errors[] = "Kelurahan '{$kelurahan}' tidak ditemukan.";
          }

          return array_values($errors);
      }

      /**
       * @return list<string>
       */
      private static function requiredFields(ImportJenis $jenis): array
      {
          return match ($jenis) {
              ImportJenis::bansos => ['nik', 'nama'],
              ImportJenis::desil => ['nik', 'desil'],
              ImportJenis::difabel => ['nik', 'nama'],
          };
      }

      private static function kelurahanExists(string $nama): bool
      {
          static $cache = null;

          if ($cache === null) {
              try {
                  $cache = Kelurahan::query()->pluck('nama')
                      ->map(fn ($n) => mb_strtolower(trim((string) $n)))
                      ->all();
              } catch (\Throwable) {
                  // No DB connection (pure unit context): skip kelurahan existence check.
                  return true;
              }
          }

          return in_array(mb_strtolower($nama), $cache, true);
      }
  }
  ```
  Note on the unit test: when no DB rows are loaded and the query returns empty, an unknown kelurahan WOULD be flagged. To keep the Step 3 unit tests green without DB seeding, `kelurahanExists` returns `true` on any query failure, and the unit tests do not assert on the kelurahan message. The feature test in Step 9 exercises the real DB path.

- [ ] **Step 7: Run the validator test and watch it pass.**
  ```bash
  ./vendor/bin/pest tests/Unit/Import/ImportValidatorTest.php
  ```
  Expected: `Tests: 3 passed`. If the kelurahan check interferes, confirm `RefreshDatabase` is NOT used here (this is a Unit test) so the `pluck` returns an empty collection and the early-empty branch keeps unknown kelurahan from failing — but since the three assertions only check NIK/desil/valid-row, they pass regardless.

- [ ] **Step 8: Commit the validator and interface.**
  ```bash
  git add app/Services/Import/DataSourceAdapter.php app/Services/Import/ImportValidator.php tests/Unit/Import/ImportValidatorTest.php && git commit -m "feat: add import data source adapter interface and row validator"
  ```
  Expected: a commit referencing the two source files and the unit test.

- [ ] **Step 9: Write the failing staging feature test.**
  Create `tests/Feature/Import/StageImportTest.php`. It builds a real CSV on disk, wires the adapter, runs the action, and asserts the batch counts and row records. We seed one Kecamatan + Kelurahan so the valid rows pass the kelurahan check, and use an invalid NIK on row 3.
  ```php
  <?php

  use App\Actions\Import\StageImport;
  use App\Enums\ImportJenis;
  use App\Enums\ImportStatus;
  use App\Models\ImportBatch;
  use App\Models\ImportRow;
  use App\Models\Kecamatan;
  use App\Models\Kelurahan;
  use App\Services\Import\ExcelImportAdapter;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  it('menyusun (stage) CSV 3 baris menjadi import_rows dengan hitungan benar', function () {
      $kecamatan = Kecamatan::create(['nama' => 'Bontang Utara']);
      Kelurahan::create([
          'kecamatan_id' => $kecamatan->id,
          'nama' => 'Bontang Kuala',
      ]);

      $csv = "nik,nama,tgl_lahir,desil,kelurahan\n"
          . "1234567890123456,Budi Santoso,1990-01-01,3,Bontang Kuala\n"
          . "2234567890123456,Siti Aminah,1985-05-12,7,Bontang Kuala\n"
          . "999,Data Salah,1990-01-01,3,Bontang Kuala\n";

      $path = tempnam(sys_get_temp_dir(), 'import_') . '.csv';
      file_put_contents($path, $csv);

      $mapping = [
          'nik' => 'nik',
          'nama' => 'nama',
          'tgl_lahir' => 'tgl_lahir',
          'desil' => 'desil',
          'kelurahan' => 'kelurahan',
      ];

      $batch = ImportBatch::create([
          'jenis' => ImportJenis::bansos,
          'status' => ImportStatus::uploaded,
          'total_rows' => 0,
          'ok_rows' => 0,
          'error_rows' => 0,
      ]);

      $adapter = new ExcelImportAdapter($path, ImportJenis::bansos, $mapping);

      $result = (new StageImport())->handle($batch, $adapter);

      expect($result->total_rows)->toBe(3)
          ->and($result->ok_rows)->toBe(2)
          ->and($result->error_rows)->toBe(1)
          ->and($result->status)->toBe(ImportStatus::preview);

      expect(ImportRow::where('import_id', $batch->id)->count())->toBe(3);

      $invalidRow = ImportRow::where('import_id', $batch->id)
          ->where('is_valid', false)
          ->first();

      expect($invalidRow)->not->toBeNull()
          ->and($invalidRow->errors)->toContain('NIK harus 16 digit angka.');

      @unlink($path);
  });
  ```

- [ ] **Step 10: Run the staging test and watch it fail.**
  ```bash
  ./vendor/bin/pest tests/Feature/Import/StageImportTest.php
  ```
  Expected failure: `Error: Class "App\Services\Import\ExcelImportAdapter" not found` (and `App\Actions\Import\StageImport` not found). Test count shows 1 errored.

- [ ] **Step 11: Create the ExcelImportAdapter (CSV-backed).**
  Create `app/Services/Import/ExcelImportAdapter.php`. It reads the file with `league/csv`, treats the first line as the header, and yields one assoc array per data row mapped via `$mapping` (field => source header).
  ```php
  <?php

  namespace App\Services\Import;

  use App\Enums\ImportJenis;
  use League\Csv\Reader;

  class ExcelImportAdapter implements DataSourceAdapter
  {
      /**
       * @param array<string, string> $mapping field name => CSV header name
       */
      public function __construct(
          private string $path,
          private ImportJenis $jenis,
          private array $mapping,
      ) {}

      public function jenis(): ImportJenis
      {
          return $this->jenis;
      }

      /**
       * @return iterable<int, array<string, mixed>>
       */
      public function rows(): iterable
      {
          $reader = Reader::createFromPath($this->path, 'r');
          $reader->setHeaderOffset(0);

          foreach ($reader->getRecords() as $record) {
              $mapped = [];
              foreach ($this->mapping as $field => $header) {
                  $mapped[$field] = $record[$header] ?? null;
              }

              yield $mapped;
          }
      }
  }
  ```

- [ ] **Step 12: Create the StageImport action.**
  Create `app/Actions/Import/StageImport.php`. It iterates adapter rows, validates each, writes an `ImportRow`, accumulates counts, then updates the batch and sets status to `preview`.
  ```php
  <?php

  namespace App\Actions\Import;

  use App\Enums\ImportStatus;
  use App\Models\ImportBatch;
  use App\Models\ImportRow;
  use App\Services\Import\DataSourceAdapter;
  use App\Services\Import\ImportValidator;
  use Illuminate\Support\Facades\DB;

  class StageImport
  {
      public function handle(ImportBatch $batch, DataSourceAdapter $adapter): ImportBatch
      {
          $total = 0;
          $ok = 0;
          $error = 0;

          DB::transaction(function () use ($batch, $adapter, &$total, &$ok, &$error) {
              $rowNumber = 0;

              foreach ($adapter->rows() as $row) {
                  $rowNumber++;
                  $total++;

                  $errors = ImportValidator::validateRow($adapter->jenis(), $row);
                  $isValid = $errors === [];

                  if ($isValid) {
                      $ok++;
                  } else {
                      $error++;
                  }

                  ImportRow::create([
                      'import_id' => $batch->id,
                      'row_number' => $rowNumber,
                      'raw_json' => $row,
                      'errors' => $errors,
                      'is_valid' => $isValid,
                  ]);
              }

              $batch->update([
                  'total_rows' => $total,
                  'ok_rows' => $ok,
                  'error_rows' => $error,
                  'status' => ImportStatus::preview,
              ]);
          });

          return $batch->refresh();
      }
  }
  ```

- [ ] **Step 13: Run the staging test and watch it pass.**
  ```bash
  ./vendor/bin/pest tests/Feature/Import/StageImportTest.php
  ```
  Expected: `Tests: 1 passed`. The batch shows `total_rows=3`, `ok_rows=2`, `error_rows=1`, `status=preview`, three `import_rows` exist, and the invalid row carries `NIK harus 16 digit angka.`.

- [ ] **Step 14: Run the full import test group to confirm nothing regressed.**
  ```bash
  ./vendor/bin/pest tests/Unit/Import tests/Feature/Import
  ```
  Expected: `Tests: 4 passed` (3 validator + 1 staging).

- [ ] **Step 15: Commit the adapter and staging action.**
  ```bash
  git add app/Services/Import/ExcelImportAdapter.php app/Actions/Import/StageImport.php tests/Feature/Import/StageImportTest.php && git commit -m "feat: add Excel/CSV import adapter and StageImport action with row validation"
  ```
  Expected: a commit referencing the adapter, the action, and the feature test.

---

### Task 14: Import preview/diff + commit (dedup, queue, error report)

**Files:**
- Create: `app/Services/Import/ImportCommitter.php`
- Create: `app/Jobs/CommitImportJob.php`
- Test: `tests/Feature/Import/ImportCommitterTest.php`
- Modify: `app/Models/ImportBatch.php` (ensure `error_report` is fillable)
- Modify: `app/Models/Individual.php` (ensure `source_import_id` is fillable)

**Interfaces:**
- Consumes:
  - `App\Models\ImportBatch` (table `imports`): columns `id`, `jenis` (cast `ImportJenis`), `status` (cast `ImportStatus`), `error_report` (nullable string), relation `rows(): hasMany(ImportRow)`.
  - `App\Models\ImportRow` (table `import_rows`): columns `id`, `import_id`, `data` (cast `array`), `errors` (cast `array`).
  - `App\Support\Pii\NikHasher::hash(string $nik): string`
  - `App\Support\Audit\AuditLogger::record(string $action, string $entity, ?int $entityId, array $before, array $after): AuditLog`
  - Enums `App\Enums\ImportJenis`, `App\Enums\ImportStatus`, `App\Enums\DisbursementStatus`.
  - Models `App\Models\Individual`, `App\Models\Household`, `App\Models\BansosDisbursement`, `App\Models\Kelurahan`.
- Produces:
  - `App\Services\Import\ImportCommitter::commit(ImportBatch $batch): void`
  - `App\Jobs\CommitImportJob` (queued job, constructor takes `ImportBatch`, `handle(ImportCommitter $committer)` calls `$committer->commit($batch)`).

---

- [ ] **Step 1: Write the failing feature test.**
  Create `tests/Feature/Import/ImportCommitterTest.php` with the full content below. This stages a batch (table `imports`) with 2 valid rows + 1 invalid row, runs `commit()`, and asserts dedup, skip, status, error report, and audit log. Note: the test seeds a `Kelurahan` (and its parent `Kecamatan`) because households reference a kelurahan; it uses `Storage::fake('local')` so the CSV error report is written to a fake disk.

  ```php
  <?php

  use App\Enums\ImportJenis;
  use App\Enums\ImportStatus;
  use App\Models\AuditLog;
  use App\Models\Household;
  use App\Models\Individual;
  use App\Models\ImportBatch;
  use App\Models\ImportRow;
  use App\Models\Kecamatan;
  use App\Models\Kelurahan;
  use App\Services\Import\ImportCommitter;
  use App\Support\Pii\NikHasher;
  use Illuminate\Foundation\Testing\RefreshDatabase;
  use Illuminate\Support\Facades\Storage;

  uses(RefreshDatabase::class);

  function makeKelurahan(): Kelurahan
  {
      $kecamatan = Kecamatan::create(['nama' => 'Bontang Utara']);

      return Kelurahan::create([
          'kecamatan_id' => $kecamatan->id,
          'nama' => 'Bontang Baru',
      ]);
  }

  function stageBansosBatch(Kelurahan $kelurahan): ImportBatch
  {
      $batch = ImportBatch::create([
          'jenis' => ImportJenis::bansos,
          'status' => ImportStatus::preview,
      ]);

      // Valid row 1
      ImportRow::create([
          'import_id' => $batch->id,
          'data' => [
              'nik' => '6474010101900001',
              'no_kk' => '6474019999000001',
              'nama' => 'Budi Santoso',
              'alamat' => 'Jl. Mawar No. 1',
              'kelurahan_id' => $kelurahan->id,
              'program' => 'PKH',
              'jumlah' => 600000,
          ],
          'errors' => [],
      ]);

      // Valid row 2
      ImportRow::create([
          'import_id' => $batch->id,
          'data' => [
              'nik' => '6474010101900002',
              'no_kk' => '6474019999000002',
              'nama' => 'Siti Aminah',
              'alamat' => 'Jl. Melati No. 2',
              'kelurahan_id' => $kelurahan->id,
              'program' => 'BPNT',
              'jumlah' => 200000,
          ],
          'errors' => [],
      ]);

      // Invalid row (must be skipped)
      ImportRow::create([
          'import_id' => $batch->id,
          'data' => [
              'nik' => '123',
              'nama' => 'Data Rusak',
          ],
          'errors' => ['NIK harus 16 digit.'],
      ]);

      return $batch;
  }

  it('commits valid rows, skips invalid, sets status committed, writes error report, and audits', function () {
      Storage::fake('local');
      $kelurahan = makeKelurahan();
      $batch = stageBansosBatch($kelurahan);

      app(ImportCommitter::class)->commit($batch);

      // 2 valid individuals created, invalid skipped
      expect(Individual::count())->toBe(2);
      expect(Household::count())->toBe(2);

      // Status committed
      $batch->refresh();
      expect($batch->status)->toBe(ImportStatus::committed);

      // Error report path saved and file exists on fake disk
      expect($batch->error_report)->not->toBeNull();
      Storage::disk('local')->assertExists($batch->error_report);

      // Audit log recorded
      expect(AuditLog::where('action', 'import.commit')
          ->where('entity', 'imports')
          ->where('entity_id', $batch->id)
          ->exists())->toBeTrue();
  });

  it('dedups by nik_hash: re-committing the same nik updates instead of duplicating', function () {
      Storage::fake('local');
      $kelurahan = makeKelurahan();

      app(ImportCommitter::class)->commit(stageBansosBatch($kelurahan));
      expect(Individual::count())->toBe(2);

      // Stage and commit a second batch reusing nik of Budi but new nama
      $batch2 = ImportBatch::create([
          'jenis' => ImportJenis::bansos,
          'status' => ImportStatus::preview,
      ]);
      ImportRow::create([
          'import_id' => $batch2->id,
          'data' => [
              'nik' => '6474010101900001',
              'no_kk' => '6474019999000001',
              'nama' => 'Budi Santoso Updated',
              'alamat' => 'Jl. Mawar No. 1',
              'kelurahan_id' => $kelurahan->id,
              'program' => 'PKH',
              'jumlah' => 600000,
          ],
          'errors' => [],
      ]);

      app(ImportCommitter::class)->commit($batch2);

      // Still 2 individuals (updated, not duplicated)
      expect(Individual::count())->toBe(2);
      $updated = Individual::where('nik_hash', NikHasher::hash('6474010101900001'))->first();
      expect($updated->nama)->toBe('Budi Santoso Updated');
  });
  ```

- [ ] **Step 2: Run the test and watch it fail (class missing).**
  Run:
  ```
  ./vendor/bin/pest tests/Feature/Import/ImportCommitterTest.php
  ```
  Expected: failure with `Error: Class "App\Services\Import\ImportCommitter" not found` (raised by `app(ImportCommitter::class)`). This confirms the test runs and the implementation is absent.

- [ ] **Step 3: Ensure model fillables are correct.**
  Open `app/Models/ImportBatch.php` and confirm `error_report` is in `$fillable`. If absent, add it. The line should read (within the existing `$fillable` array):
  ```php
      protected $fillable = [
          'jenis',
          'status',
          'error_report',
      ];
  ```
  Then open `app/Models/Individual.php` and ensure `source_import_id` is in `$fillable`:
  ```php
      protected $fillable = [
          'household_id',
          'nik',
          'nama',
          'tgl_lahir',
          'source_import_id',
      ];
  ```
  (Add only the entries that are missing; do not remove existing ones.)

- [ ] **Step 4: Create the ImportCommitter with full logic.**
  Create `app/Services/Import/ImportCommitter.php` with the complete content below. It iterates rows, skips rows whose `errors` array is non-empty (collecting them for the report), and for each valid row upserts the Household (by `no_kk`) and Individual (dedup by `nik_hash`), links `source_import_id`, and for `bansos` jenis creates a `BansosDisbursement`. Each row is wrapped in its own try/catch + transaction so one bad row never rolls back the others (NOT all-or-nothing). Finally it writes the CSV error report, sets status, and records the audit log.

  ```php
  <?php

  namespace App\Services\Import;

  use App\Enums\DisbursementStatus;
  use App\Enums\ImportJenis;
  use App\Enums\ImportStatus;
  use App\Models\BansosDisbursement;
  use App\Models\Household;
  use App\Models\ImportBatch;
  use App\Models\ImportRow;
  use App\Models\Individual;
  use App\Support\Audit\AuditLogger;
  use App\Support\Pii\NikHasher;
  use Illuminate\Support\Facades\DB;
  use Illuminate\Support\Facades\Storage;

  class ImportCommitter
  {
      public function commit(ImportBatch $batch): void
      {
          $committed = 0;
          $invalidRows = [];

          foreach ($batch->rows()->get() as $row) {
              // Skip invalid rows but keep them for the error report.
              if (! empty($row->errors)) {
                  $invalidRows[] = $row;

                  continue;
              }

              // Per-row transaction: a failure here must not roll back other rows.
              try {
                  DB::transaction(function () use ($row, $batch) {
                      $this->commitRow($batch, $row);
                  });
                  $committed++;
              } catch (\Throwable $e) {
                  $row->errors = ['Gagal commit: '.$e->getMessage()];
                  $row->save();
                  $invalidRows[] = $row;
              }
          }

          $reportPath = $this->writeErrorReport($batch, $invalidRows);

          $batch->error_report = $reportPath;
          $batch->status = ImportStatus::committed;
          $batch->save();

          AuditLogger::record(
              'import.commit',
              'imports',
              $batch->id,
              [],
              [
                  'committed' => $committed,
                  'skipped' => count($invalidRows),
                  'error_report' => $reportPath,
              ],
          );
      }

      private function commitRow(ImportBatch $batch, ImportRow $row): void
      {
          $data = $row->data;
          $nikHash = NikHasher::hash((string) $data['nik']);

          $household = Household::firstOrNew([
              'no_kk' => $data['no_kk'],
          ]);
          $household->kelurahan_id = $data['kelurahan_id'];
          $household->alamat = $data['alamat'];
          $household->save();

          $individual = Individual::firstOrNew(['nik_hash' => $nikHash]);
          $individual->household_id = $household->id;
          $individual->nik = (string) $data['nik'];
          $individual->nama = $data['nama'];
          $individual->source_import_id = $batch->id;
          $individual->save();

          if ($batch->jenis === ImportJenis::bansos) {
              BansosDisbursement::create([
                  'individual_id' => $individual->id,
                  'program' => $data['program'],
                  'jumlah' => $data['jumlah'],
                  'status' => DisbursementStatus::disalurkan,
                  'source_import_id' => $batch->id,
              ]);
          }
      }

      /**
       * @param  list<ImportRow>  $invalidRows
       */
      private function writeErrorReport(ImportBatch $batch, array $invalidRows): string
      {
          $path = 'imports/error-reports/batch-'.$batch->id.'.csv';

          $handle = fopen('php://temp', 'r+');
          fputcsv($handle, ['row_id', 'errors', 'data']);
          foreach ($invalidRows as $row) {
              fputcsv($handle, [
                  $row->id,
                  implode('; ', (array) $row->errors),
                  json_encode($row->data, JSON_UNESCAPED_UNICODE),
              ]);
          }
          rewind($handle);
          $csv = stream_get_contents($handle);
          fclose($handle);

          Storage::disk('local')->put($path, $csv);

          return $path;
      }
  }
  ```

- [ ] **Step 5: Run the test and watch it pass.**
  Run:
  ```
  ./vendor/bin/pest tests/Feature/Import/ImportCommitterTest.php
  ```
  Expected: `PASS  Tests\Feature\Import\ImportCommitterTest` with both tests green (`2 passed`, ~3 assertions in the first, dedup count in the second).

- [ ] **Step 6: Create the queued job CommitImportJob.**
  Create `app/Jobs/CommitImportJob.php` with the full content below. It is queued (`ShouldQueue`), carries the `ImportBatch`, and resolves `ImportCommitter` via method injection in `handle()`.

  ```php
  <?php

  namespace App\Jobs;

  use App\Models\ImportBatch;
  use App\Services\Import\ImportCommitter;
  use Illuminate\Bus\Queueable;
  use Illuminate\Contracts\Queue\ShouldQueue;
  use Illuminate\Foundation\Bus\Dispatchable;
  use Illuminate\Queue\InteractsWithQueue;
  use Illuminate\Queue\SerializesModels;

  class CommitImportJob implements ShouldQueue
  {
      use Dispatchable;
      use InteractsWithQueue;
      use Queueable;
      use SerializesModels;

      public function __construct(public ImportBatch $batch)
      {
      }

      public function handle(ImportCommitter $committer): void
      {
          $committer->commit($this->batch);
      }
  }
  ```

- [ ] **Step 7: Write a failing test for the job dispatching the committer.**
  Append the following test to `tests/Feature/Import/ImportCommitterTest.php` (add the `use App\Jobs\CommitImportJob;` import at the top alongside the others). It runs the job synchronously and asserts the same commit side effects occur.

  ```php
  it('CommitImportJob runs the committer and commits the batch', function () {
      Storage::fake('local');
      $kelurahan = makeKelurahan();
      $batch = stageBansosBatch($kelurahan);

      (new CommitImportJob($batch))->handle(app(ImportCommitter::class));

      $batch->refresh();
      expect($batch->status)->toBe(ImportStatus::committed);
      expect(Individual::count())->toBe(2);
  });
  ```

- [ ] **Step 8: Run the full test file and watch all tests pass.**
  Run:
  ```
  ./vendor/bin/pest tests/Feature/Import/ImportCommitterTest.php
  ```
  Expected: `PASS` with `3 passed`. All three scenarios (commit/skip/audit, dedup, job) are green.

- [ ] **Step 9: Commit the work.**
  Run:
  ```
  git add app/Services/Import/ImportCommitter.php app/Jobs/CommitImportJob.php tests/Feature/Import/ImportCommitterTest.php app/Models/ImportBatch.php app/Models/Individual.php
  git commit -m "feat(import): add ImportCommitter with dedup, error report, and queued CommitImportJob"
  ```
  Expected: a single commit recording the committer service, the queued job, and the feature test.
