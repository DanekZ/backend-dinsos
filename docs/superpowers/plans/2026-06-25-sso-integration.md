# SSO Integration + NIK/PIN Fallback Implementation Plan (Plan 4)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Integrate the DinSos backend as an OIDC **client** of the existing deployed identity provider (`api-sso.timeh.my.id`) for staff + warga login, add a traditional **NIK+PIN** fallback, link warga to their bansos record (`sub↔nik_hash`), and expose a penerima **cek-status** endpoint — under TDD with the SSO fully mocked in tests.

**Architecture:** The deployed SSO is **identity-only** (scopes `openid profile email`). So SSO performs **authentication** only; DinSos owns **authorization locally** (role per user, admin-managed; new SSO users default to `penerima`). BFF/session pattern: after SSO login DinSos mints its **own Sanctum token** (reusing Plan 2) and all `/api/*` keep using existing Sanctum auth — the SSO is touched only at login. Principals are Users (staff roles vs `penerima`); penerima link to their Individual via `recipient_links` (`sub↔nik_hash`). NIK+PIN is a local hashed-credential fallback.

**Tech Stack:** Laravel 13 / PHP 8.4, Laravel Sanctum, firebase/php-jwt (ES256), PostgreSQL, Pest (SSO mocked via Http::fake + locally-generated EC P-256 keys).

## Global Constraints

- **Deployed SSO contract (verified live — source of truth):** issuer `https://api-sso.timeh.my.id`; authorize `/authorize`, token `/token`, userinfo `/userinfo`, jwks `/.well-known/jwks.json` (EC P-256, kid `sso-main-key`, ES256), logout `/connect/logout`; grants `authorization_code`+`refresh_token`; **PKCE S256**; id_token alg **ES256**; token auth `client_secret_post`; **scopes only `openid profile email`** (identity-only — no roles/staff_identity).
- **DinSos owns authorization locally.** NEVER assign a staff role from SSO claims. New SSO user default role = `penerima` (config). Staff roles are admin-managed (Plan 2 user mgmt).
- **BFF/Sanctum:** SSO login → mint a DinSos Sanctum token (ability `staff` for staff roles, `penerima` otherwise). All `/api/*` use existing Sanctum auth + `EnsureRole`. No per-request SSO-token validation; no SSO refresh handling.
- **Builds on Plans 1/2 (on `main`):** reuse Sanctum (`AuthController`, `EnsureRole` alias `role`, `Sanctum::authenticateAccessTokensUsing` inactive-rejection), `User` (sso_sub nullable unique, role→UserRole, password nullable, aktif), `recipient_links` (sso_sub, nik_hash, linked_via auto|manual, verified_at), `Individual` (nik encrypted, nik_hash unique, `NikHasher::hash`), `AuditLogger::record(...)`, routes/api.php. Do not rebuild these.
- **Path convention:** all paths relative to `backend/`; run composer/artisan/pest inside `backend/`. PostgreSQL `dinsos_test`; Pest; `uses(RefreshDatabase::class)`; **synthetic data only**.
- **Security:** validate id_token fully (ES256 sig via JWKS kid `sso-main-key` + iss + aud + exp + nonce); hash PINs (`Hash`); generic auth errors (never reveal which field/whether NIK exists); rate-limit + lockout on PIN login + binding; penerima tokens MUST be rejected from `/api/staff/*` and staff tokens from `/api/penerima/*`; never log tokens/PINs/secrets; strict own-data scoping on cek-status.
- **All external SSO HTTP mocked in tests** (`Http::fake` + a local EC P-256 keypair signing test JWTs + matching JWKS via `Tests\Support\SsoTestKeys`). Bahasa Indonesia for user-facing messages. Conventional commits; commit per task.

---

### Task 1: SSO config + JWKS client + id_token validator

**Files:**
- Create: `backend/config/sso.php`
- Modify: `backend/.env.example`
- Create: `backend/app/Services/Sso/JwksClient.php`
- Create: `backend/app/Services/Sso/IdTokenValidator.php`
- Create: `backend/app/Exceptions/Sso/InvalidIdTokenException.php`
- Modify: `backend/composer.json` (adds `firebase/php-jwt`)
- Test: `backend/tests/Unit/Sso/JwksClientTest.php`
- Test: `backend/tests/Unit/Sso/IdTokenValidatorTest.php`
- Test: `backend/tests/Support/SsoTestKeys.php` (test-only helper to generate an EC P-256 keypair, publish a matching JWKS, and sign id_tokens)

**Interfaces:**
- Consumes from Plan 1/2: existing `backend/config/services.php` conventions, `Illuminate\Support\Facades\Http`, `Illuminate\Support\Facades\Cache`, app `bootstrap/app.php` / `phpunit.xml` test env (PostgreSQL `dinsos_test`).
- Produces for later Plan 4 tasks:
  - `config('sso.issuer')`, `config('sso.client_id')`, `config('sso.client_secret')`, `config('sso.redirect_uri')`, `config('sso.endpoints.authorize|token|userinfo|jwks|logout')`, `config('sso.default_new_user_role')`.
  - `App\Services\Sso\JwksClient::getSigningKey(string $kid): \Firebase\JWT\Key` (Task 2 `SsoClient` / Task 3 `SsoController` use this through `IdTokenValidator`).
  - `App\Services\Sso\IdTokenValidator::validate(string $idToken, string $expectedNonce): array` — returns the verified claims array (`sub`, `email`, `name`, `iss`, `aud`, `exp`, `nonce`); throws `App\Exceptions\Sso\InvalidIdTokenException` on any failure. Consumed by Task 3 `SsoController::callback` and Task 4 `UserProvisioner::fromClaims`.
  - `Tests\Support\SsoTestKeys` — reused by Tasks 2 and 3 feature tests to fake JWKS and mint id_tokens.

---

- [ ] **Step 1: Install firebase/php-jwt.**
  Run:
  ```bash
  cd backend && composer require firebase/php-jwt:^6.10
  ```
  Expected output includes a line like `- Installing firebase/php-jwt (v6.10.x)` and ends with `Generating optimized autoload files`. Confirm `composer.json` now lists `"firebase/php-jwt"` under `require`.

- [ ] **Step 2: Create the SSO config file.**
  Create `backend/config/sso.php` with the deployed-contract endpoints (derived from the issuer, overridable via env):
  ```php
  <?php

  $issuer = rtrim(env('SSO_ISSUER', 'https://api-sso.timeh.my.id'), '/');

  return [
      'issuer' => $issuer,

      'client_id' => env('SSO_CLIENT_ID'),
      'client_secret' => env('SSO_CLIENT_SECRET'),
      'redirect_uri' => env('SSO_REDIRECT_URI'),

      // Per the deployed SSO discovery document (source of truth).
      'endpoints' => [
          'authorize' => env('SSO_AUTHORIZE_ENDPOINT', $issuer . '/authorize'),
          'token' => env('SSO_TOKEN_ENDPOINT', $issuer . '/token'),
          'userinfo' => env('SSO_USERINFO_ENDPOINT', $issuer . '/userinfo'),
          'jwks' => env('SSO_JWKS_URI', $issuer . '/.well-known/jwks.json'),
          'logout' => env('SSO_LOGOUT_ENDPOINT', $issuer . '/connect/logout'),
      ],

      // The SSO is identity-only. New SSO users get this DinSos role by default.
      // Staff roles (admin/operator/viewer) are NEVER assigned from the SSO.
      'default_new_user_role' => env('SSO_DEFAULT_NEW_USER_ROLE', 'penerima'),

      // JWKS cache TTL in seconds.
      'jwks_cache_ttl' => (int) env('SSO_JWKS_CACHE_TTL', 600),

      // Expected signing key id and algorithm from the deployed JWKS.
      'signing_alg' => env('SSO_SIGNING_ALG', 'ES256'),
      'signing_kid' => env('SSO_SIGNING_KID', 'sso-main-key'),
  ];
  ```

- [ ] **Step 3: Add SSO_* keys to .env.example.**
  Append to `backend/.env.example`:
  ```dotenv

  # --- SSO (OIDC client of the existing identity provider) ---
  SSO_ISSUER=https://api-sso.timeh.my.id
  SSO_CLIENT_ID=
  SSO_CLIENT_SECRET=
  SSO_REDIRECT_URI=https://dinsos.example.test/api/auth/sso/callback
  SSO_DEFAULT_NEW_USER_ROLE=penerima
  SSO_JWKS_CACHE_TTL=600
  # Endpoints are derived from SSO_ISSUER; override only if the contract changes.
  # SSO_AUTHORIZE_ENDPOINT=
  # SSO_TOKEN_ENDPOINT=
  # SSO_USERINFO_ENDPOINT=
  # SSO_JWKS_URI=
  # SSO_LOGOUT_ENDPOINT=
  ```

- [ ] **Step 4: Create the test key/JWT helper (shared by Tasks 2 & 3).**
  Create `backend/tests/Support/SsoTestKeys.php`. It generates a real EC P-256 keypair via OpenSSL, builds the public JWK (kid `sso-main-key`) the way the deployed JWKS publishes it, and signs ES256 id_tokens with `firebase/php-jwt`:
  ```php
  <?php

  namespace Tests\Support;

  use Firebase\JWT\JWT;

  /**
   * Test-only helper: generates a local EC P-256 keypair, exposes a JWKS
   * matching the deployed SSO shape (kid "sso-main-key", alg ES256, use sig),
   * and signs id_tokens. NEVER used outside tests.
   */
  class SsoTestKeys
  {
      public string $kid;
      public string $privatePem;
      public string $publicPem;
      /** @var array{crv:string,x:string,y:string} */
      private array $coords;

      public function __construct(string $kid = 'sso-main-key')
      {
          $this->kid = $kid;

          $res = openssl_pkey_new([
              'private_key_type' => OPENSSL_KEYTYPE_EC,
              'curve_name' => 'prime256v1',
          ]);
          if ($res === false) {
              throw new \RuntimeException('Failed to generate EC keypair: ' . openssl_error_string());
          }

          openssl_pkey_export($res, $this->privatePem);
          $details = openssl_pkey_get_details($res);
          $this->publicPem = $details['key'];

          $this->coords = [
              'crv' => 'P-256',
              'x' => $this->base64url($details['ec']['x']),
              'y' => $this->base64url($details['ec']['y']),
          ];
      }

      /** The public JWKS document, as the SSO's jwks_uri would return it. */
      public function jwks(): array
      {
          return [
              'keys' => [[
                  'kty' => 'EC',
                  'use' => 'sig',
                  'alg' => 'ES256',
                  'kid' => $this->kid,
                  'crv' => $this->coords['crv'],
                  'x' => $this->coords['x'],
                  'y' => $this->coords['y'],
              ]],
          ];
      }

      /**
       * Sign an id_token with these claims (ES256, kid header set).
       * @param array<string,mixed> $claims
       */
      public function signIdToken(array $claims): string
      {
          return JWT::encode($claims, $this->privatePem, 'ES256', $this->kid);
      }

      /**
       * Build a valid set of default claims for the configured issuer/client.
       * @param array<string,mixed> $overrides
       * @return array<string,mixed>
       */
      public function defaultClaims(array $overrides = []): array
      {
          $now = time();

          return array_merge([
              'iss' => config('sso.issuer'),
              'aud' => config('sso.client_id'),
              'sub' => 'sso-user-123',
              'email' => 'warga@example.test',
              'name' => 'Warga Uji',
              'nonce' => 'nonce-abc',
              'iat' => $now,
              'exp' => $now + 300,
          ], $overrides);
      }

      private function base64url(string $bin): string
      {
          return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
      }
  }
  ```
  Ensure `tests/Support/` is autoloaded: confirm `composer.json` `autoload-dev.psr-4` maps `"Tests\\": "tests/"` (Laravel default). If not present, add it and run `composer dump-autoload`.

- [ ] **Step 5: Write the failing JwksClient test.**
  Create `backend/tests/Unit/Sso/JwksClientTest.php`:
  ```php
  <?php

  use App\Services\Sso\JwksClient;
  use Firebase\JWT\Key;
  use Illuminate\Support\Facades\Cache;
  use Illuminate\Support\Facades\Http;
  use Tests\Support\SsoTestKeys;

  beforeEach(function () {
      config()->set('sso.client_id', 'dinsos-client');
      Cache::flush();
  });

  it('fetches the JWKS and resolves the signing key by kid', function () {
      $keys = new SsoTestKeys();

      Http::fake([
          config('sso.endpoints.jwks') => Http::response($keys->jwks(), 200),
      ]);

      $client = new JwksClient();
      $key = $client->getSigningKey('sso-main-key');

      expect($key)->toBeInstanceOf(Key::class);
      expect($key->getAlgorithm())->toBe('ES256');
  });

  it('caches the JWKS so the endpoint is only hit once', function () {
      $keys = new SsoTestKeys();

      Http::fake([
          config('sso.endpoints.jwks') => Http::response($keys->jwks(), 200),
      ]);

      $client = new JwksClient();
      $client->getSigningKey('sso-main-key');
      $client->getSigningKey('sso-main-key');

      Http::assertSentCount(1);
  });

  it('throws when the requested kid is not present in the JWKS', function () {
      $keys = new SsoTestKeys();

      Http::fake([
          config('sso.endpoints.jwks') => Http::response($keys->jwks(), 200),
      ]);

      $client = new JwksClient();

      $client->getSigningKey('unknown-kid');
  })->throws(RuntimeException::class, 'Signing key not found');

  it('throws when the JWKS endpoint returns an error', function () {
      Http::fake([
          config('sso.endpoints.jwks') => Http::response('', 500),
      ]);

      $client = new JwksClient();

      $client->getSigningKey('sso-main-key');
  })->throws(RuntimeException::class);
  ```

- [ ] **Step 6: Run the JwksClient test and see it fail.**
  Run:
  ```bash
  cd backend && php artisan test tests/Unit/Sso/JwksClientTest.php
  ```
  Expected: failure because the class does not exist yet, e.g. `Error: Class "App\Services\Sso\JwksClient" not found` (4 failed / errored).

- [ ] **Step 7: Implement JwksClient (minimal).**
  Create `backend/app/Services/Sso/JwksClient.php`:
  ```php
  <?php

  namespace App\Services\Sso;

  use Firebase\JWT\JWK;
  use Firebase\JWT\Key;
  use Illuminate\Support\Facades\Cache;
  use Illuminate\Support\Facades\Http;
  use RuntimeException;

  class JwksClient
  {
      private const CACHE_KEY = 'sso:jwks';

      /**
       * Resolve the ES256 signing key for the given kid from the SSO JWKS.
       */
      public function getSigningKey(string $kid): Key
      {
          $keys = $this->signingKeys();

          if (! array_key_exists($kid, $keys)) {
              throw new RuntimeException("Signing key not found for kid [{$kid}].");
          }

          return $keys[$kid];
      }

      /**
       * @return array<string,Key>
       */
      private function signingKeys(): array
      {
          $jwks = Cache::remember(
              self::CACHE_KEY,
              (int) config('sso.jwks_cache_ttl', 600),
              fn () => $this->fetchJwks(),
          );

          // JWK::parseKeySet returns array keyed by kid; each value is a Firebase\JWT\Key.
          return JWK::parseKeySet($jwks, config('sso.signing_alg', 'ES256'));
      }

      /**
       * @return array<string,mixed>
       */
      private function fetchJwks(): array
      {
          $response = Http::acceptJson()->get(config('sso.endpoints.jwks'));

          if (! $response->successful()) {
              throw new RuntimeException(
                  'Failed to fetch SSO JWKS: HTTP ' . $response->status(),
              );
          }

          $json = $response->json();

          if (! is_array($json) || ! isset($json['keys']) || ! is_array($json['keys'])) {
              throw new RuntimeException('Malformed SSO JWKS document.');
          }

          return $json;
      }
  }
  ```
  Note: `JWK::parseKeySet` requires each JWK to carry `alg`; the test JWKS supplies `alg: ES256`, matching the deployed contract. Passing the default alg as the second argument hardens against keys missing `alg`.

- [ ] **Step 8: Run the JwksClient test and see it pass.**
  Run:
  ```bash
  cd backend && php artisan test tests/Unit/Sso/JwksClientTest.php
  ```
  Expected: `Tests: 4 passed`.

- [ ] **Step 9: Create the InvalidIdTokenException.**
  Create `backend/app/Exceptions/Sso/InvalidIdTokenException.php`:
  ```php
  <?php

  namespace App\Exceptions\Sso;

  use RuntimeException;

  class InvalidIdTokenException extends RuntimeException
  {
      public static function for(string $reason): self
      {
          return new self("Invalid id_token: {$reason}");
      }
  }
  ```

- [ ] **Step 10: Write the failing IdTokenValidator test.**
  Create `backend/tests/Unit/Sso/IdTokenValidatorTest.php`:
  ```php
  <?php

  use App\Exceptions\Sso\InvalidIdTokenException;
  use App\Services\Sso\IdTokenValidator;
  use App\Services\Sso\JwksClient;
  use Illuminate\Support\Facades\Cache;
  use Illuminate\Support\Facades\Http;
  use Tests\Support\SsoTestKeys;

  beforeEach(function () {
      config()->set('sso.client_id', 'dinsos-client');
      Cache::flush();
  });

  function fakeJwks(SsoTestKeys $keys): void
  {
      Http::fake([
          config('sso.endpoints.jwks') => Http::response($keys->jwks(), 200),
      ]);
  }

  function validator(): IdTokenValidator
  {
      return new IdTokenValidator(new JwksClient());
  }

  it('returns the claims for a valid id_token', function () {
      $keys = new SsoTestKeys();
      fakeJwks($keys);

      $token = $keys->signIdToken($keys->defaultClaims());

      $claims = validator()->validate($token, 'nonce-abc');

      expect($claims['sub'])->toBe('sso-user-123');
      expect($claims['email'])->toBe('warga@example.test');
      expect($claims['name'])->toBe('Warga Uji');
      expect($claims['iss'])->toBe(config('sso.issuer'));
  });

  it('rejects a token with the wrong issuer', function () {
      $keys = new SsoTestKeys();
      fakeJwks($keys);

      $token = $keys->signIdToken($keys->defaultClaims([
          'iss' => 'https://evil.example.test',
      ]));

      validator()->validate($token, 'nonce-abc');
  })->throws(InvalidIdTokenException::class, 'issuer');

  it('rejects a token with the wrong audience', function () {
      $keys = new SsoTestKeys();
      fakeJwks($keys);

      $token = $keys->signIdToken($keys->defaultClaims([
          'aud' => 'someone-else',
      ]));

      validator()->validate($token, 'nonce-abc');
  })->throws(InvalidIdTokenException::class, 'audience');

  it('rejects an expired token', function () {
      $keys = new SsoTestKeys();
      fakeJwks($keys);

      $now = time();
      $token = $keys->signIdToken($keys->defaultClaims([
          'iat' => $now - 1000,
          'exp' => $now - 500,
      ]));

      validator()->validate($token, 'nonce-abc');
  })->throws(InvalidIdTokenException::class);

  it('rejects a token with a mismatched nonce', function () {
      $keys = new SsoTestKeys();
      fakeJwks($keys);

      $token = $keys->signIdToken($keys->defaultClaims([
          'nonce' => 'attacker-nonce',
      ]));

      validator()->validate($token, 'nonce-abc');
  })->throws(InvalidIdTokenException::class, 'nonce');

  it('rejects a token signed by a different key (bad signature)', function () {
      $keys = new SsoTestKeys();
      $attacker = new SsoTestKeys(); // different keypair, same kid

      // The published JWKS belongs to $keys, but the token is signed by $attacker.
      fakeJwks($keys);

      $token = $attacker->signIdToken($attacker->defaultClaims());

      validator()->validate($token, 'nonce-abc');
  })->throws(InvalidIdTokenException::class);
  ```

- [ ] **Step 11: Run the IdTokenValidator test and see it fail.**
  Run:
  ```bash
  cd backend && php artisan test tests/Unit/Sso/IdTokenValidatorTest.php
  ```
  Expected: failure because the class does not exist, e.g. `Error: Class "App\Services\Sso\IdTokenValidator" not found` (6 failed / errored).

- [ ] **Step 12: Implement IdTokenValidator (minimal).**
  Create `backend/app/Services/Sso/IdTokenValidator.php`:
  ```php
  <?php

  namespace App\Services\Sso;

  use App\Exceptions\Sso\InvalidIdTokenException;
  use Firebase\JWT\BeforeValidException;
  use Firebase\JWT\ExpiredException;
  use Firebase\JWT\JWT;
  use Firebase\JWT\SignatureInvalidException;
  use Throwable;
  use UnexpectedValueException;

  class IdTokenValidator
  {
      public function __construct(private readonly JwksClient $jwks)
      {
          // Small leeway for clock skew (seconds).
          JWT::$leeway = 5;
      }

      /**
       * Verify the ES256 id_token signature and assert iss/aud/exp/nonce.
       *
       * @return array<string,mixed> the verified claims
       *
       * @throws InvalidIdTokenException
       */
      public function validate(string $idToken, string $expectedNonce): array
      {
          $kid = $this->kidFromHeader($idToken);
          $key = $this->jwks->getSigningKey($kid);

          try {
              $claims = (array) JWT::decode($idToken, $key);
          } catch (ExpiredException $e) {
              throw InvalidIdTokenException::for('token expired');
          } catch (BeforeValidException $e) {
              throw InvalidIdTokenException::for('token not yet valid');
          } catch (SignatureInvalidException $e) {
              throw InvalidIdTokenException::for('signature verification failed');
          } catch (UnexpectedValueException $e) {
              throw InvalidIdTokenException::for('malformed token');
          } catch (Throwable $e) {
              throw InvalidIdTokenException::for('decode failed');
          }

          $this->assertIssuer($claims);
          $this->assertAudience($claims);
          $this->assertNonce($claims, $expectedNonce);

          return $claims;
      }

      private function kidFromHeader(string $idToken): string
      {
          $parts = explode('.', $idToken);
          if (count($parts) !== 3) {
              throw InvalidIdTokenException::for('malformed token');
          }

          $decoded = base64_decode(strtr($parts[0], '-_', '+/'), true);
          $header = $decoded !== false ? json_decode($decoded, true) : null;

          if (! is_array($header) || empty($header['kid'])) {
              throw InvalidIdTokenException::for('missing kid header');
          }

          return (string) $header['kid'];
      }

      /** @param array<string,mixed> $claims */
      private function assertIssuer(array $claims): void
      {
          if (($claims['iss'] ?? null) !== config('sso.issuer')) {
              throw InvalidIdTokenException::for('issuer mismatch');
          }
      }

      /** @param array<string,mixed> $claims */
      private function assertAudience(array $claims): void
      {
          $aud = $claims['aud'] ?? null;
          $expected = config('sso.client_id');

          $audiences = is_array($aud) ? $aud : [$aud];

          if (! in_array($expected, $audiences, true)) {
              throw InvalidIdTokenException::for('audience mismatch');
          }
      }

      /** @param array<string,mixed> $claims */
      private function assertNonce(array $claims, string $expectedNonce): void
      {
          $nonce = $claims['nonce'] ?? null;

          if (! is_string($nonce) || ! hash_equals($expectedNonce, $nonce)) {
              throw InvalidIdTokenException::for('nonce mismatch');
          }
      }
  }
  ```

- [ ] **Step 13: Run the IdTokenValidator test and see it pass.**
  Run:
  ```bash
  cd backend && php artisan test tests/Unit/Sso/IdTokenValidatorTest.php
  ```
  Expected: `Tests: 6 passed`.

- [ ] **Step 14: Run the full SSO unit suite together.**
  Run:
  ```bash
  cd backend && php artisan test tests/Unit/Sso
  ```
  Expected: `Tests: 10 passed` (4 JwksClient + 6 IdTokenValidator), confirming the shared `SsoTestKeys` helper and config wiring work end to end with all HTTP mocked.

- [ ] **Step 15: Commit.**
  Run:
  ```bash
  cd backend && git add config/sso.php .env.example composer.json composer.lock app/Services/Sso app/Exceptions/Sso tests/Support/SsoTestKeys.php tests/Unit/Sso && git commit -m "feat(sso): add SSO config, JWKS client, and ES256 id_token validator

Add config/sso.php (identity-only OIDC client of api-sso.timeh.my.id),
JwksClient (cached JWKS fetch + kid resolution) and IdTokenValidator
(ES256 sig + iss/aud/exp/nonce checks). Tests mock all SSO HTTP with a
locally-generated EC P-256 keypair and matching JWKS.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
  ```
  Expected: a commit is created listing the new config, services, exception, and test files.

---

### Task 2: UserRole penerima + UserProvisioner

**Files:**
- Modify: `backend/app/Enums/UserRole.php`
- Create: `backend/app/Services/Sso/UserProvisioner.php`
- Test: `backend/tests/Unit/Sso/UserProvisionerTest.php`
- Test: `backend/tests/Unit/Enums/UserRoleTest.php`

**Interfaces:**
- Consumes from Plan 2: `App\Models\User` (HasApiTokens; `sso_sub` nullable unique, `nama`, `email`, `role` cast to `App\Enums\UserRole`, `aktif` bool, `password` nullable).
- Consumes from Plan 4 Task 1: `config('sso.default_new_user_role')` (returns `'penerima'`).
- Produces for later tasks (Task 4 SsoController::callback):
  - `App\Enums\UserRole::Penerima` (case, value `'penerima'`).
  - `App\Services\Sso\UserProvisioner::fromClaims(array $claims): User` — upserts by `claims['sub']`; on create sets role from config; on update never changes role.

---

- [ ] **Step 1: Write failing test for the UserRole::Penerima enum case.**

Create `backend/tests/Unit/Enums/UserRoleTest.php`:

```php
<?php

use App\Enums\UserRole;

it('exposes a penerima case with value penerima', function () {
    expect(UserRole::Penerima->value)->toBe('penerima');
});

it('can be resolved from the string penerima', function () {
    expect(UserRole::from('penerima'))->toBe(UserRole::Penerima);
});

it('still exposes the existing staff cases', function () {
    expect(UserRole::Admin->value)->toBe('admin')
        ->and(UserRole::Operator->value)->toBe('operator')
        ->and(UserRole::Viewer->value)->toBe('viewer');
});

it('reports penerima as a non-staff role', function () {
    expect(UserRole::Penerima->isStaff())->toBeFalse()
        ->and(UserRole::Operator->isStaff())->toBeTrue();
});
```

- [ ] **Step 2: Run the enum test and see it fail.**

Run:

```bash
cd backend && php artisan test --filter=UserRoleTest
```

Expected: failures because `UserRole::Penerima` and/or `isStaff()` do not exist, e.g. `Error: Undefined constant App\Enums\UserRole::Penerima` (or `Call to undefined method App\Enums\UserRole::isStaff()`). The suite reports FAILED with 0 passing.

- [ ] **Step 3: Add the Penerima case and an isStaff() helper to UserRole.**

Edit `backend/app/Enums/UserRole.php` to add the `Penerima` case (value `'penerima'`) alongside the existing staff cases, and add an `isStaff()` helper used later to keep penerima out of staff scopes:

```php
<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Operator = 'operator';
    case Viewer = 'viewer';
    case Penerima = 'penerima';

    /**
     * Staff roles get access to the /api/staff/* surface.
     * Penerima is a citizen principal and is NOT staff.
     */
    public function isStaff(): bool
    {
        return match ($this) {
            self::Admin, self::Operator, self::Viewer => true,
            self::Penerima => false,
        };
    }
}
```

- [ ] **Step 4: Run the enum test and see it pass.**

Run:

```bash
cd backend && php artisan test --filter=UserRoleTest
```

Expected: `Tests: 4 passed`. All four assertions green.

- [ ] **Step 5: Write failing test for UserProvisioner::fromClaims (create + update + missing email).**

Create `backend/tests/Unit/Sso/UserProvisionerTest.php`:

```php
<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Sso\UserProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('sso.default_new_user_role', 'penerima');
});

it('creates a new penerima user from claims for an unknown sub', function () {
    $claims = [
        'sub' => 'sso-user-001',
        'email' => 'warga.satu@example.test',
        'name' => 'Warga Satu',
    ];

    $user = app(UserProvisioner::class)->fromClaims($claims);

    expect($user->exists)->toBeTrue()
        ->and($user->sso_sub)->toBe('sso-user-001')
        ->and($user->email)->toBe('warga.satu@example.test')
        ->and($user->nama)->toBe('Warga Satu')
        ->and($user->role)->toBe(UserRole::Penerima)
        ->and($user->aktif)->toBeTrue();

    expect(User::where('sso_sub', 'sso-user-001')->count())->toBe(1);
});

it('uses given_name then email local-part as nama fallbacks', function () {
    $givenNameUser = app(UserProvisioner::class)->fromClaims([
        'sub' => 'sso-user-given',
        'email' => 'gn@example.test',
        'given_name' => 'Given Name',
    ]);
    expect($givenNameUser->nama)->toBe('Given Name');

    $localPartUser = app(UserProvisioner::class)->fromClaims([
        'sub' => 'sso-user-local',
        'email' => 'localpart@example.test',
    ]);
    expect($localPartUser->nama)->toBe('localpart');
});

it('updates email and nama for an existing sub but never changes the role', function () {
    $existing = User::factory()->create([
        'sso_sub' => 'sso-staff-009',
        'email' => 'old.operator@example.test',
        'nama' => 'Old Operator',
        'role' => UserRole::Operator,
        'aktif' => true,
    ]);

    $user = app(UserProvisioner::class)->fromClaims([
        'sub' => 'sso-staff-009',
        'email' => 'new.operator@example.test',
        'name' => 'New Operator',
    ]);

    expect($user->id)->toBe($existing->id)
        ->and($user->email)->toBe('new.operator@example.test')
        ->and($user->nama)->toBe('New Operator')
        ->and($user->role)->toBe(UserRole::Operator);

    expect(User::where('sso_sub', 'sso-staff-009')->count())->toBe(1);
});

it('never assigns a staff role even if claims try to inject one', function () {
    $user = app(UserProvisioner::class)->fromClaims([
        'sub' => 'sso-evil-001',
        'email' => 'evil@example.test',
        'name' => 'Evil',
        'role' => 'admin',
        'roles' => ['admin'],
        'is_staff' => true,
    ]);

    expect($user->role)->toBe(UserRole::Penerima);
});

it('handles a missing email gracefully on create', function () {
    $user = app(UserProvisioner::class)->fromClaims([
        'sub' => 'sso-noemail-001',
        'name' => 'No Email',
    ]);

    expect($user->exists)->toBeTrue()
        ->and($user->email)->toBeNull()
        ->and($user->nama)->toBe('No Email')
        ->and($user->role)->toBe(UserRole::Penerima);
});

it('falls back to the sub as nama when name, given_name and email are all missing', function () {
    $user = app(UserProvisioner::class)->fromClaims([
        'sub' => 'sso-bare-001',
    ]);

    expect($user->nama)->toBe('sso-bare-001')
        ->and($user->email)->toBeNull();
});
```

- [ ] **Step 6: Run the provisioner test and see it fail.**

Run:

```bash
cd backend && php artisan test --filter=UserProvisionerTest
```

Expected: error `Target class [App\Services\Sso\UserProvisioner] does not exist.` (or `Class "App\Services\Sso\UserProvisioner" not found`). Suite reports FAILED with 0 passing.

- [ ] **Step 7: Implement UserProvisioner.**

Create `backend/app/Services/Sso/UserProvisioner.php`:

```php
<?php

namespace App\Services\Sso;

use App\Enums\UserRole;
use App\Models\User;

class UserProvisioner
{
    /**
     * Upsert a local User from validated SSO id_token / userinfo claims.
     *
     * AUTHORIZATION is owned locally: the SSO is identity-only. We read
     * sub/email/name from claims and NEVER trust the SSO for a role.
     * - New subjects are created with the configured default role (penerima).
     * - Existing subjects have nama/email refreshed but the role is left
     *   untouched, so staff promotions made by a DinSos admin survive logins.
     *
     * @param  array<string, mixed>  $claims  Validated claims (sub required).
     */
    public function fromClaims(array $claims): User
    {
        $sub = $claims['sub'] ?? null;

        if (! is_string($sub) || $sub === '') {
            throw new \InvalidArgumentException('SSO claims must include a non-empty sub.');
        }

        $email = $this->normalizeEmail($claims['email'] ?? null);
        $nama = $this->resolveNama($claims, $email, $sub);

        $user = User::where('sso_sub', $sub)->first();

        if ($user === null) {
            $defaultRole = UserRole::from((string) config('sso.default_new_user_role', 'penerima'));

            $user = new User();
            $user->sso_sub = $sub;
            $user->role = $defaultRole; // NEVER derived from claims.
            $user->aktif = true;
            $user->password = null; // SSO principals have no local password.
        }

        // Refresh identity attributes on every login. Role is intentionally
        // NOT reassigned here so admin-managed authorization is preserved.
        $user->email = $email;
        $user->nama = $nama;

        $user->save();

        return $user;
    }

    private function normalizeEmail(mixed $email): ?string
    {
        if (! is_string($email)) {
            return null;
        }

        $email = trim($email);

        return $email === '' ? null : $email;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function resolveNama(array $claims, ?string $email, string $sub): string
    {
        foreach (['name', 'given_name'] as $key) {
            $value = $claims[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        if ($email !== null && str_contains($email, '@')) {
            return strstr($email, '@', true);
        }

        return $sub;
    }
}
```

- [ ] **Step 8: Run the provisioner test and see it pass.**

Run:

```bash
cd backend && php artisan test --filter=UserProvisionerTest
```

Expected: `Tests: 6 passed`. New-user create, given_name/local-part fallbacks, existing-sub role preservation, staff-injection rejection, missing-email, and sub fallback all green.

- [ ] **Step 9: Run the full auth-related suite to confirm no regression.**

Run:

```bash
cd backend && php artisan test --filter='UserRole|UserProvisioner'
```

Expected: `Tests: 10 passed` (4 enum + 6 provisioner), 0 failed.

- [ ] **Step 10: Commit the change.**

Run:

```bash
cd backend && git add app/Enums/UserRole.php app/Services/Sso/UserProvisioner.php tests/Unit/Enums/UserRoleTest.php tests/Unit/Sso/UserProvisionerTest.php && git commit -m "feat(sso): add penerima role and UserProvisioner upsert by sso_sub"
```

Expected: a single commit recording the `Penerima` enum case, `isStaff()` helper, and `UserProvisioner` with its unit tests.

---

### Task 3: SSO authorize redirect (PKCE + state + nonce)

**Files:**
- Create: `backend/app/Services/Sso/SsoClient.php`
- Create: `backend/app/Http/Controllers/Auth/SsoController.php`
- Modify: `backend/routes/api.php` (add `GET /api/auth/sso/redirect`)
- Test: `backend/tests/Unit/Sso/SsoClientAuthorizeUrlTest.php`
- Test: `backend/tests/Feature/Auth/SsoRedirectTest.php`

**Interfaces:**
- Consumes from Plan 4 Task 1 (`config/sso.php`): `config('sso.client_id')`, `config('sso.redirect_uri')`, `config('sso.endpoints.authorize')`. (If Task 1 keys differ, this task assumes: `sso.client_id` string, `sso.redirect_uri` string, `sso.endpoints.authorize` string URL.)
- Produces for later tasks:
  - `App\Services\Sso\SsoClient::authorizeUrl(array $opts): string` — `$opts` keys: `state` (string), `nonce` (string), `code_challenge` (string, base64url S256 of verifier), optional `scope` (string, default `'openid profile email'`). Returns full authorize URL.
  - `App\Services\Sso\SsoClient::generateCodeVerifier(): string` — RFC 7636 high-entropy verifier (43–128 chars, base64url, no padding).
  - `App\Services\Sso\SsoClient::codeChallenge(string $verifier): string` — base64url(sha256(verifier)), no padding.
  - `App\Http\Controllers\Auth\SsoController::redirect(Request): RedirectResponse|JsonResponse` — generates verifier+state+nonce, persists `{verifier, nonce}` in cache keyed `sso:flow:{state}` (TTL 600s), returns `{authorize_url}` JSON when `?mode=json`, else 302 to authorize URL. Cache key + payload shape consumed by Task 4 (`callback`).

---

- [ ] **Step 1: Write failing unit test for `SsoClient` PKCE helpers + `authorizeUrl`.**

Create `backend/tests/Unit/Sso/SsoClientAuthorizeUrlTest.php`:

```php
<?php

declare(strict_types=1);

use App\Services\Sso\SsoClient;

beforeEach(function () {
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.redirect_uri', 'https://dinsos.test/api/auth/sso/callback');
    config()->set('sso.endpoints.authorize', 'https://api-sso.timeh.my.id/authorize');
});

it('generates an RFC 7636 code verifier (base64url, 43-128 chars, no padding)', function () {
    $client = app(SsoClient::class);

    $verifier = $client->generateCodeVerifier();

    expect(strlen($verifier))->toBeGreaterThanOrEqual(43)
        ->and(strlen($verifier))->toBeLessThanOrEqual(128)
        ->and($verifier)->toMatch('/^[A-Za-z0-9\-_]+$/')
        ->and($verifier)->not->toContain('=');

    // High entropy: two consecutive verifiers must differ.
    expect($client->generateCodeVerifier())->not->toBe($verifier);
});

it('derives an S256 code challenge as base64url(sha256(verifier)) without padding', function () {
    $client = app(SsoClient::class);

    // Known RFC 7636 Appendix B test vector.
    $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
    $expected = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

    expect($client->codeChallenge($verifier))->toBe($expected);
});

it('builds an authorize URL with all required OIDC + PKCE query params', function () {
    $client = app(SsoClient::class);

    $url = $client->authorizeUrl([
        'state' => 'state-abc',
        'nonce' => 'nonce-xyz',
        'code_challenge' => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
    ]);

    expect($url)->toStartWith('https://api-sso.timeh.my.id/authorize?');

    $query = [];
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    expect($query)->toMatchArray([
        'response_type' => 'code',
        'client_id' => 'dinsos-client',
        'redirect_uri' => 'https://dinsos.test/api/auth/sso/callback',
        'scope' => 'openid profile email',
        'state' => 'state-abc',
        'nonce' => 'nonce-xyz',
        'code_challenge' => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
        'code_challenge_method' => 'S256',
    ]);
});

it('honours a custom scope when provided', function () {
    $client = app(SsoClient::class);

    $url = $client->authorizeUrl([
        'state' => 's',
        'nonce' => 'n',
        'code_challenge' => 'c',
        'scope' => 'openid',
    ]);

    $query = [];
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    expect($query['scope'])->toBe('openid');
});
```

- [ ] **Step 2: Run the unit test and see it fail (class missing).**

Run:

```bash
cd backend && php artisan test tests/Unit/Sso/SsoClientAuthorizeUrlTest.php
```

Expected: failure with an error resolving `App\Services\Sso\SsoClient`, e.g. `Class "App\Services\Sso\SsoClient" does not exist` / `Target class [App\Services\Sso\SsoClient] does not exist.` (0 passed).

- [ ] **Step 3: Implement `App\Services\Sso\SsoClient` with PKCE helpers + `authorizeUrl`.**

Create `backend/app/Services/Sso/SsoClient.php`:

```php
<?php

declare(strict_types=1);

namespace App\Services\Sso;

use Illuminate\Support\Str;
use InvalidArgumentException;

class SsoClient
{
    /**
     * Generate an RFC 7636 high-entropy PKCE code verifier.
     * 32 random bytes -> base64url (43 chars), no padding.
     */
    public function generateCodeVerifier(): string
    {
        return $this->base64UrlEncode(random_bytes(32));
    }

    /**
     * Derive the S256 code challenge: base64url(sha256(verifier)), no padding.
     */
    public function codeChallenge(string $verifier): string
    {
        return $this->base64UrlEncode(hash('sha256', $verifier, true));
    }

    /**
     * Build the SSO authorize URL (Authorization Code + PKCE S256).
     *
     * @param  array{state:string,nonce:string,code_challenge:string,scope?:string}  $opts
     */
    public function authorizeUrl(array $opts): string
    {
        foreach (['state', 'nonce', 'code_challenge'] as $required) {
            if (empty($opts[$required])) {
                throw new InvalidArgumentException("Missing required option [{$required}] for authorizeUrl.");
            }
        }

        $params = [
            'response_type' => 'code',
            'client_id' => (string) config('sso.client_id'),
            'redirect_uri' => (string) config('sso.redirect_uri'),
            'scope' => $opts['scope'] ?? 'openid profile email',
            'state' => $opts['state'],
            'nonce' => $opts['nonce'],
            'code_challenge' => $opts['code_challenge'],
            'code_challenge_method' => 'S256',
        ];

        return rtrim((string) config('sso.endpoints.authorize'), '?')
            .'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private function base64UrlEncode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
```

- [ ] **Step 4: Run the unit test and see it pass.**

Run:

```bash
cd backend && php artisan test tests/Unit/Sso/SsoClientAuthorizeUrlTest.php
```

Expected: all 4 tests pass (e.g. `Tests: 4 passed`).

- [ ] **Step 5: Write failing feature test for `GET /api/auth/sso/redirect`.**

Create `backend/tests/Feature/Auth/SsoRedirectTest.php`:

```php
<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.redirect_uri', 'https://dinsos.test/api/auth/sso/callback');
    config()->set('sso.endpoints.authorize', 'https://api-sso.timeh.my.id/authorize');
});

it('returns an authorize_url with correct params in JSON mode', function () {
    $response = $this->getJson('/api/auth/sso/redirect?mode=json');

    $response->assertOk()
        ->assertJsonStructure(['authorize_url']);

    $url = $response->json('authorize_url');
    expect($url)->toStartWith('https://api-sso.timeh.my.id/authorize?');

    $query = [];
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    expect($query)->toMatchArray([
        'response_type' => 'code',
        'client_id' => 'dinsos-client',
        'redirect_uri' => 'https://dinsos.test/api/auth/sso/callback',
        'scope' => 'openid profile email',
        'code_challenge_method' => 'S256',
    ]);

    expect($query['state'])->not->toBeEmpty();
    expect($query['nonce'])->not->toBeEmpty();
    expect($query['code_challenge'])->not->toBeEmpty();
});

it('persists verifier + nonce in cache keyed by state with a TTL', function () {
    $response = $this->getJson('/api/auth/sso/redirect?mode=json');

    $query = [];
    parse_str(parse_url($response->json('authorize_url'), PHP_URL_QUERY), $query);

    $flow = Cache::get('sso:flow:'.$query['state']);

    expect($flow)->toBeArray()
        ->and($flow)->toHaveKeys(['verifier', 'nonce'])
        ->and($flow['nonce'])->toBe($query['nonce'])
        ->and($flow['verifier'])->not->toBeEmpty();

    // The stored verifier must hash to the advertised challenge (S256).
    $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '=');
    expect($query['code_challenge'])->toBe($expectedChallenge);
});

it('issues a 302 redirect to the authorize endpoint by default (no mode=json)', function () {
    $response = $this->get('/api/auth/sso/redirect');

    $response->assertStatus(302);

    $location = $response->headers->get('Location');
    expect($location)->toStartWith('https://api-sso.timeh.my.id/authorize?');

    $query = [];
    parse_str(parse_url($location, PHP_URL_QUERY), $query);
    expect($query['code_challenge_method'])->toBe('S256');

    // Flow state persisted for the redirect path too.
    expect(Cache::get('sso:flow:'.$query['state']))->toBeArray();
});

it('does not leak the code verifier in the authorize URL', function () {
    $response = $this->getJson('/api/auth/sso/redirect?mode=json');

    $query = [];
    parse_str(parse_url($response->json('authorize_url'), PHP_URL_QUERY), $query);

    $flow = Cache::get('sso:flow:'.$query['state']);

    // Verifier must never appear in the outbound URL (only its challenge).
    expect($response->json('authorize_url'))->not->toContain($flow['verifier']);
});
```

- [ ] **Step 6: Run the feature test and see it fail (route missing).**

Run:

```bash
cd backend && php artisan test tests/Feature/Auth/SsoRedirectTest.php
```

Expected: failures — `GET /api/auth/sso/redirect` returns 404 (route not registered), so assertions on status/JSON fail (0 passed, 4 failed).

- [ ] **Step 7: Implement `App\Http\Controllers\Auth\SsoController::redirect`.**

Create `backend/app/Http/Controllers/Auth/SsoController.php`:

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Sso\SsoClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class SsoController extends Controller
{
    /**
     * Server-side TTL for a pending SSO login flow (seconds).
     */
    private const FLOW_TTL = 600;

    public function __construct(private readonly SsoClient $sso)
    {
    }

    /**
     * Start the SSO Authorization Code + PKCE flow.
     *
     * Generates a code verifier, state, and nonce; persists {verifier, nonce}
     * server-side keyed by state; returns the authorize URL (JSON when
     * ?mode=json, otherwise a 302 redirect). The verifier never leaves the
     * server — only its S256 challenge is sent to the SSO.
     */
    public function redirect(Request $request): RedirectResponse|JsonResponse
    {
        $verifier = $this->sso->generateCodeVerifier();
        $state = Str::random(40);
        $nonce = Str::random(40);

        Cache::put(
            "sso:flow:{$state}",
            ['verifier' => $verifier, 'nonce' => $nonce],
            self::FLOW_TTL,
        );

        $authorizeUrl = $this->sso->authorizeUrl([
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $this->sso->codeChallenge($verifier),
        ]);

        if ($request->query('mode') === 'json') {
            return response()->json(['authorize_url' => $authorizeUrl]);
        }

        return redirect()->away($authorizeUrl);
    }
}
```

- [ ] **Step 8: Register the route in `backend/routes/api.php`.**

Add (alongside the existing `/api/auth/*` routes, no auth middleware — this starts the login flow):

```php
use App\Http\Controllers\Auth\SsoController;

Route::get('/auth/sso/redirect', [SsoController::class, 'redirect'])
    ->name('auth.sso.redirect');
```

- [ ] **Step 9: Run the feature test and see it pass.**

Run:

```bash
cd backend && php artisan test tests/Feature/Auth/SsoRedirectTest.php
```

Expected: all 4 tests pass (e.g. `Tests: 4 passed`).

- [ ] **Step 10: Run the full SSO test scope to confirm no regressions.**

Run:

```bash
cd backend && php artisan test tests/Unit/Sso tests/Feature/Auth/SsoRedirectTest.php
```

Expected: all tests pass (e.g. `Tests: 8 passed`).

- [ ] **Step 11: Commit.**

Run:

```bash
cd backend && git add app/Services/Sso/SsoClient.php app/Http/Controllers/Auth/SsoController.php routes/api.php tests/Unit/Sso/SsoClientAuthorizeUrlTest.php tests/Feature/Auth/SsoRedirectTest.php && git commit -m "feat(sso): add authorize redirect with PKCE S256, state and nonce

Add SsoClient::authorizeUrl + PKCE helpers and SsoController::redirect
that persists {verifier, nonce} server-side keyed by state (cache, 600s
TTL) and returns the authorize URL (JSON or 302). Verifier never leaves
the server; only its S256 challenge is sent to the SSO.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 4: SSO callback (code exchange + id_token validate + provision + Sanctum token)

**Files:**
- Create: `backend/app/Http/Controllers/Auth/SsoController.php` (add `callback` method; `redirect` from Task 3 already present)
- Modify: `backend/app/Services/Sso/SsoClient.php` (add `exchangeCode`; `authorizeUrl` from Task 3 already present)
- Modify: `backend/routes/api.php` (add `GET /api/auth/sso/callback`)
- Test: `backend/tests/Feature/Auth/SsoCallbackTest.php`
- Test: `backend/tests/Unit/Sso/SsoClientExchangeCodeTest.php`
- Test (reuse helper): `backend/tests/Support/SsoTestKeys.php` (created in Task 2; reused here to generate ES256 keys + signed JWTs + JWKS)

**Interfaces:**
- Consumes from Plan 2: `App\Models\User` (HasApiTokens, `sso_sub`, `role` cast to `App\Enums\UserRole`, `aktif`); `App\Enums\UserRole` (with `penerima` case added in Plan 4 Task 1); `App\Services\AuditLogger::record(string $action, ?int $actorId, string $entityType, ?int $entityId, array $meta)`; Sanctum `createToken(string $name, array $abilities)`.
- Consumes from Plan 4 Task 2: `App\Services\Sso\IdTokenValidator::validate(string $idToken, string $expectedNonce): array` (returns claims; throws `App\Exceptions\Sso\InvalidIdTokenException` on bad iss/aud/exp/sig/nonce); `tests/Support/SsoTestKeys.php` helper (`generate(): array{privatePem, jwks, kid}`, `signIdToken(array $claims): string`).
- Consumes from Plan 4 Task 3: `App\Services\Sso\SsoClient::authorizeUrl(array $opts): string`; `App\Http\Controllers\Auth\SsoController::redirect(Request): JsonResponse` (stores `state -> {verifier, nonce}` in cache key `sso_state:{state}`, TTL 600s; returns `{authorize_url, state}` in JSON test path).
- Consumes from Plan 4 Task 1: `App\Services\Sso\UserProvisioner::fromClaims(array $claims): User` (upsert by `sso_sub`; default role from `config('sso.default_new_user_role')`).
- Produces for later tasks: `App\Services\Sso\SsoClient::exchangeCode(string $code, string $codeVerifier): array` (returns decoded token endpoint JSON incl `id_token`); `SsoController::callback` JSON contract `{token: string, user: {id, sso_sub, name, email, role}}` consumed by the Vue SPA (Plan 4 web wiring) and by penerima/staff ability checks in later tasks.

---

- [ ] **Step 1: Write failing unit test for SsoClient::exchangeCode**

Create `backend/tests/Unit/Sso/SsoClientExchangeCodeTest.php`:

```php
<?php

use App\Services\Sso\SsoClient;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.client_secret', 'super-secret');
    config()->set('sso.redirect_uri', 'https://dinsos.test/api/auth/sso/callback');
    config()->set('sso.endpoints.token', 'https://api-sso.timeh.my.id/token');
});

it('posts authorization_code grant to the token endpoint and returns decoded tokens', function () {
    Http::fake([
        'https://api-sso.timeh.my.id/token' => Http::response([
            'access_token' => 'at-123',
            'id_token' => 'header.payload.sig',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ], 200),
    ]);

    $tokens = app(SsoClient::class)->exchangeCode('the-code', 'the-verifier');

    expect($tokens)->toBeArray()
        ->and($tokens['id_token'])->toBe('header.payload.sig')
        ->and($tokens['access_token'])->toBe('at-123');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://api-sso.timeh.my.id/token'
            && $request['grant_type'] === 'authorization_code'
            && $request['code'] === 'the-code'
            && $request['code_verifier'] === 'the-verifier'
            && $request['redirect_uri'] === 'https://dinsos.test/api/auth/sso/callback'
            && $request['client_id'] === 'dinsos-client'
            && $request['client_secret'] === 'super-secret'
            && str_contains($request->header('Content-Type')[0], 'application/x-www-form-urlencoded');
    });
});

it('throws a runtime exception on a non-2xx token response', function () {
    Http::fake([
        'https://api-sso.timeh.my.id/token' => Http::response(['error' => 'invalid_grant'], 400),
    ]);

    app(SsoClient::class)->exchangeCode('bad-code', 'verifier');
})->throws(RuntimeException::class);
```

- [ ] **Step 2: Run the unit test and see it fail**

Run:
```bash
cd backend && php artisan test tests/Unit/Sso/SsoClientExchangeCodeTest.php
```
Expected: FAIL with `Error: Call to undefined method App\Services\Sso\SsoClient::exchangeCode()` (or method-not-found) for both cases.

- [ ] **Step 3: Implement SsoClient::exchangeCode (minimal)**

Edit `backend/app/Services/Sso/SsoClient.php`. Add the `exchangeCode` method to the existing class (keep `authorizeUrl` from Task 3). Add `use` imports for `Http` and `RuntimeException` if not already present:

```php
<?php

namespace App\Services\Sso;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class SsoClient
{
    // ... authorizeUrl(array $opts): string  (from Task 3, unchanged) ...

    /**
     * Exchange an authorization code for tokens at the SSO token endpoint.
     *
     * Uses client_secret_post auth (client_id + client_secret in the body),
     * which the deployed SSO supports. Returns the decoded token response
     * (including id_token, access_token, token_type, expires_in).
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException on a non-2xx response from the token endpoint.
     */
    public function exchangeCode(string $code, string $codeVerifier): array
    {
        $response = Http::asForm()->post(config('sso.endpoints.token'), [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => config('sso.redirect_uri'),
            'client_id' => config('sso.client_id'),
            'client_secret' => config('sso.client_secret'),
            'code_verifier' => $codeVerifier,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException(
                'SSO token exchange failed with status '.$response->status()
            );
        }

        return $response->json();
    }
}
```

- [ ] **Step 4: Run the unit test and see it pass**

Run:
```bash
cd backend && php artisan test tests/Unit/Sso/SsoClientExchangeCodeTest.php
```
Expected: PASS — `Tests: 2 passed`.

- [ ] **Step 5: Write failing feature test for the callback happy path + error paths**

Create `backend/tests/Feature/Auth/SsoCallbackTest.php`. This test mocks the token endpoint and JWKS with `Http::fake()` and signs the `id_token` with a locally-generated EC P-256 key via the `SsoTestKeys` helper (from Task 2). It exercises: full redirect->callback happy path, invalid state, expired/invalid id_token, and that the minted token authenticates a follow-up request.

```php
<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\SsoTestKeys;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.client_secret', 'super-secret');
    config()->set('sso.redirect_uri', 'https://dinsos.test/api/auth/sso/callback');
    config()->set('sso.endpoints.token', 'https://api-sso.timeh.my.id/token');
    config()->set('sso.endpoints.jwks', 'https://api-sso.timeh.my.id/.well-known/jwks.json');
    config()->set('sso.default_new_user_role', 'penerima');

    // Local EC P-256 keypair + matching JWKS, no real SSO touched.
    $this->keys = SsoTestKeys::generate();

    Cache::flush();
});

/**
 * Fake the SSO token + JWKS endpoints. $idToken is the signed JWT returned
 * by the token endpoint; the JWKS exposes the matching public key.
 */
function fakeSsoEndpoints(string $idToken, array $jwks): void
{
    Http::fake([
        'https://api-sso.timeh.my.id/token' => Http::response([
            'access_token' => 'at-opaque',
            'id_token' => $idToken,
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ], 200),
        'https://api-sso.timeh.my.id/.well-known/jwks.json' => Http::response($jwks, 200),
    ]);
}

it('completes the full SSO login: redirect stores state, callback provisions a penerima and returns a token', function () {
    // 1. Start the flow to obtain a real server-stored state.
    $redirect = $this->getJson('/api/auth/sso/redirect');
    $redirect->assertOk();
    $state = $redirect->json('state');
    expect($state)->toBeString()->not->toBeEmpty();

    // Read back the nonce the server stored for this state so we can sign a matching id_token.
    $stored = Cache::get("sso_state:{$state}");
    expect($stored)->toBeArray()
        ->and($stored)->toHaveKeys(['verifier', 'nonce']);

    // 2. Sign an id_token that matches iss/aud/nonce/exp.
    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-user-001',
        'email' => 'warga@example.test',
        'name' => 'Budi Warga',
        'nonce' => $stored['nonce'],
        'iat' => time(),
        'exp' => time() + 300,
    ]);

    fakeSsoEndpoints($idToken, $this->keys->jwks);

    // 3. Hit the callback with the stored state + an authorization code.
    $response = $this->getJson('/api/auth/sso/callback?state='.$state.'&code=auth-code-xyz');

    $response->assertOk()
        ->assertJsonStructure([
            'token',
            'user' => ['id', 'sso_sub', 'name', 'email', 'role'],
        ])
        ->assertJsonPath('user.sso_sub', 'sso-user-001')
        ->assertJsonPath('user.role', 'penerima')
        ->assertJsonPath('user.email', 'warga@example.test');

    // User persisted with default role.
    $user = User::where('sso_sub', 'sso-user-001')->first();
    expect($user)->not->toBeNull()
        ->and($user->role->value)->toBe('penerima');

    // 4. The minted token authenticates a follow-up /api/auth/me request.
    $token = $response->json('token');
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('user.sso_sub', 'sso-user-001');

    // State is single-use: it was consumed.
    expect(Cache::get("sso_state:{$state}"))->toBeNull();
});

it('mints a token with the penerima ability for a new SSO user', function () {
    $redirect = $this->getJson('/api/auth/sso/redirect');
    $state = $redirect->json('state');
    $stored = Cache::get("sso_state:{$state}");

    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-user-002',
        'email' => 'ability@example.test',
        'name' => 'Ability Test',
        'nonce' => $stored['nonce'],
        'iat' => time(),
        'exp' => time() + 300,
    ]);
    fakeSsoEndpoints($idToken, $this->keys->jwks);

    $this->getJson('/api/auth/sso/callback?state='.$state.'&code=code-2')->assertOk();

    $user = User::where('sso_sub', 'sso-user-002')->first();
    $token = $user->tokens()->latest('id')->first();
    expect($token->abilities)->toContain('penerima')
        ->and($token->abilities)->not->toContain('staff');
});

it('keeps an existing staff role on login and mints a staff-ability token', function () {
    $staff = User::factory()->create([
        'sso_sub' => 'sso-staff-001',
        'email' => 'admin@dinsos.test',
        'name' => 'Admin Dinsos',
        'role' => \App\Enums\UserRole::Admin,
        'aktif' => true,
    ]);

    $redirect = $this->getJson('/api/auth/sso/redirect');
    $state = $redirect->json('state');
    $stored = Cache::get("sso_state:{$state}");

    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-staff-001',
        'email' => 'admin@dinsos.test',
        'name' => 'Admin Dinsos',
        'nonce' => $stored['nonce'],
        'iat' => time(),
        'exp' => time() + 300,
    ]);
    fakeSsoEndpoints($idToken, $this->keys->jwks);

    $this->getJson('/api/auth/sso/callback?state='.$state.'&code=code-3')
        ->assertOk()
        ->assertJsonPath('user.role', 'admin');

    $user = $staff->fresh();
    expect($user->role)->toBe(\App\Enums\UserRole::Admin); // SSO never downgraded the role.

    $token = $user->tokens()->latest('id')->first();
    expect($token->abilities)->toContain('staff')
        ->and($token->abilities)->not->toContain('penerima');
});

it('rejects a callback with an unknown/missing state (400, Bahasa)', function () {
    $response = $this->getJson('/api/auth/sso/callback?state=does-not-exist&code=whatever');

    $response->assertStatus(400)
        ->assertJsonPath('message', 'Sesi login SSO tidak valid atau telah kedaluwarsa. Silakan ulangi login.');

    Http::assertNothingSent(); // never touched the SSO with a bad state.
});

it('rejects a callback missing the code parameter (400)', function () {
    $redirect = $this->getJson('/api/auth/sso/redirect');
    $state = $redirect->json('state');

    $this->getJson('/api/auth/sso/callback?state='.$state)
        ->assertStatus(400)
        ->assertJsonPath('message', 'Parameter callback SSO tidak lengkap.');
});

it('rejects an id_token with a wrong nonce as unauthorized (401)', function () {
    $redirect = $this->getJson('/api/auth/sso/redirect');
    $state = $redirect->json('state');

    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-user-003',
        'email' => 'badnonce@example.test',
        'name' => 'Bad Nonce',
        'nonce' => 'TOTALLY-WRONG-NONCE',
        'iat' => time(),
        'exp' => time() + 300,
    ]);
    fakeSsoEndpoints($idToken, $this->keys->jwks);

    $this->getJson('/api/auth/sso/callback?state='.$state.'&code=code-4')
        ->assertStatus(401)
        ->assertJsonPath('message', 'Validasi identitas SSO gagal.');

    expect(User::where('sso_sub', 'sso-user-003')->exists())->toBeFalse();
});

it('rejects an expired id_token as unauthorized (401)', function () {
    $redirect = $this->getJson('/api/auth/sso/redirect');
    $state = $redirect->json('state');
    $stored = Cache::get("sso_state:{$state}");

    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-user-004',
        'email' => 'expired@example.test',
        'name' => 'Expired',
        'nonce' => $stored['nonce'],
        'iat' => time() - 1000,
        'exp' => time() - 500,
    ]);
    fakeSsoEndpoints($idToken, $this->keys->jwks);

    $this->getJson('/api/auth/sso/callback?state='.$state.'&code=code-5')
        ->assertStatus(401)
        ->assertJsonPath('message', 'Validasi identitas SSO gagal.');

    expect(User::where('sso_sub', 'sso-user-004')->exists())->toBeFalse();
});
```

- [ ] **Step 6: Run the feature test and see it fail**

Run:
```bash
cd backend && php artisan test tests/Feature/Auth/SsoCallbackTest.php
```
Expected: FAIL — the route `GET /api/auth/sso/callback` is undefined, so requests return 404 (`Expected status code 200 but received 404`) and the `assertJsonPath` assertions fail. (`redirect` from Task 3 works, so state is stored; only the callback path is missing.)

- [ ] **Step 7: Add the callback route**

Edit `backend/routes/api.php`. Find the existing SSO redirect route from Task 3 and add the callback route next to it (both public — no auth middleware, since this is the login entry point):

```php
use App\Http\Controllers\Auth\SsoController;

Route::prefix('auth/sso')->group(function () {
    Route::get('redirect', [SsoController::class, 'redirect']);   // from Task 3
    Route::get('callback', [SsoController::class, 'callback']);   // Task 4
    // Route::post('logout', [SsoController::class, 'logout']);   // Task 5
});
```

(If Task 3 already wrote the `auth/sso` prefix group with only `redirect`, add just the `callback` line inside that existing group rather than duplicating it.)

- [ ] **Step 8: Implement SsoController::callback**

Edit `backend/app/Http/Controllers/Auth/SsoController.php`. Keep the existing `redirect` method from Task 3; add the `callback` method and the constructor dependencies. Full controller (with `redirect` shown as it exists from Task 3 for context — do not duplicate it if already present, just add `callback` + any missing imports/constructor params):

```php
<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Exceptions\Sso\InvalidIdTokenException;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Sso\IdTokenValidator;
use App\Services\Sso\SsoClient;
use App\Services\Sso\UserProvisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class SsoController extends Controller
{
    public function __construct(
        private readonly SsoClient $ssoClient,
        private readonly IdTokenValidator $idTokenValidator,
        private readonly UserProvisioner $provisioner,
        private readonly AuditLogger $auditLogger,
    ) {}

    // public function redirect(Request $request): JsonResponse  // from Task 3, unchanged.

    public function callback(Request $request): JsonResponse
    {
        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        // 1. Look up the server-stored verifier+nonce by state. Reject unknown/expired state
        //    BEFORE touching the SSO. State is single-use: pull it out of the cache now.
        $stored = $state !== '' ? Cache::pull("sso_state:{$state}") : null;

        if (! is_array($stored) || ! isset($stored['verifier'], $stored['nonce'])) {
            return response()->json([
                'message' => 'Sesi login SSO tidak valid atau telah kedaluwarsa. Silakan ulangi login.',
                'errors' => (object) [],
            ], 400);
        }

        if ($code === '') {
            return response()->json([
                'message' => 'Parameter callback SSO tidak lengkap.',
                'errors' => (object) [],
            ], 400);
        }

        // 2. Exchange the code for tokens (PKCE verifier proves we started this flow).
        try {
            $tokens = $this->ssoClient->exchangeCode($code, $stored['verifier']);
        } catch (RuntimeException) {
            return response()->json([
                'message' => 'Gagal menukar kode otorisasi dengan penyedia SSO.',
                'errors' => (object) [],
            ], 502);
        }

        if (! isset($tokens['id_token']) || ! is_string($tokens['id_token'])) {
            return response()->json([
                'message' => 'Respons SSO tidak menyertakan id_token.',
                'errors' => (object) [],
            ], 502);
        }

        // 3. Fully validate the id_token: sig (JWKS kid sso-main-key) + iss + aud + exp + nonce.
        try {
            $claims = $this->idTokenValidator->validate($tokens['id_token'], $stored['nonce']);
        } catch (InvalidIdTokenException) {
            // Generic auth error: never leak which check failed.
            return response()->json([
                'message' => 'Validasi identitas SSO gagal.',
                'errors' => (object) [],
            ], 401);
        }

        // 4. Provision the local user (authoritative role lives in DinSos, never the SSO).
        $user = $this->provisioner->fromClaims($claims);

        // 5. Mint a Sanctum token with the correct ability based on the LOCAL role.
        $ability = in_array($user->role, [UserRole::Admin, UserRole::Operator, UserRole::Viewer], true)
            ? 'staff'
            : 'penerima';

        $token = $user->createToken('sso-login', [$ability])->plainTextToken;

        // 6. Audit. Never log the token; actor identified by sso_sub.
        $this->auditLogger->record(
            action: 'auth.sso.login',
            actorId: $user->id,
            entityType: User::class,
            entityId: $user->id,
            meta: ['sso_sub' => $user->sso_sub, 'ability' => $ability],
        );

        // 7. Hand the token back. JSON path for tests/SPA; real deploy may instead redirect
        //    to the SPA with the token in a fragment (kept out of scope of this task).
        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'sso_sub' => $user->sso_sub,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
            ],
        ], 200);
    }
}
```

Note: add `use App\Models\User;` to the imports (referenced by `User::class` in the audit call).

- [ ] **Step 9: Run the feature test and see it pass**

Run:
```bash
cd backend && php artisan test tests/Feature/Auth/SsoCallbackTest.php
```
Expected: PASS — `Tests: 7 passed`. (Happy path returns `{token, user}` with role `penerima`; the minted token authenticates `/api/auth/me`; unknown state -> 400 with no SSO call; missing code -> 400; wrong-nonce and expired id_token -> 401 with no user created; staff keeps role + gets `staff` ability.)

- [ ] **Step 10: Run the full SSO + auth suite to confirm no regressions**

Run:
```bash
cd backend && php artisan test tests/Feature/Auth tests/Unit/Sso
```
Expected: PASS — all Task 1-4 SSO/auth tests green (`Tests: N passed`), confirming `exchangeCode`, the callback, provisioning, and id_token validation integrate without breaking Task 3's redirect or Plan 2's Sanctum `/api/auth/me`.

- [ ] **Step 11: Commit**

Run:
```bash
cd backend && git add app/Services/Sso/SsoClient.php app/Http/Controllers/Auth/SsoController.php routes/api.php tests/Feature/Auth/SsoCallbackTest.php tests/Unit/Sso/SsoClientExchangeCodeTest.php && git commit -m "feat(sso): handle OIDC callback with code exchange, id_token validation, provisioning, and Sanctum token minting

Add SsoClient::exchangeCode (client_secret_post) and SsoController::callback:
verify single-use state, exchange code with PKCE verifier, fully validate the
ES256 id_token (iss/aud/exp/nonce/sig via JWKS), provision the local user with
DinSos-owned role, mint a Sanctum token (staff vs penerima ability), and audit
auth.sso.login. External SSO fully mocked in tests with a local EC P-256 keypair.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```
Expected: a single commit recorded with the listed files.

---

### Task 5: NIK+PIN credential + login

**Files:**
- Create: `backend/database/migrations/2026_06_25_000500_create_pin_credentials_table.php`
- Create: `backend/app/Models/PinCredential.php`
- Create: `backend/app/Http/Controllers/Auth/PinController.php`
- Modify: `backend/routes/api.php` (add `POST /api/auth/pin/set`, `POST /api/auth/pin/login`)
- Modify: `backend/config/auth.php` is untouched; throttle config inline via route middleware
- Test: `backend/tests/Feature/Auth/PinLoginTest.php`
- Test: `backend/tests/Feature/Auth/PinSetTest.php`
- Test: `backend/tests/Unit/PinCredentialTest.php`

**Interfaces:**

Consumes from earlier work:
- Plan 1: `App\Models\Individual` (cols `nik` encrypted, `nik_hash` unique), `App\Support\NikHasher::hash(string $nik): string`.
- Plan 2: `App\Models\User` (`sso_sub` nullable unique, `role` cast to `App\Enums\UserRole`, `password` nullable, `aktif` bool, `HasApiTokens`), `App\Enums\UserRole`, `App\Support\AuditLogger::record(string $action, array $context = []): void`.
- Plan 4 Task 1: `App\Enums\UserRole::Penerima` (value `'penerima'`).
- Plan 4 Task 2/3: `recipient_links` table (`sso_sub` nullable, `local_user_id` nullable or `user_id`, `nik_hash`, `linked_via` enum, `verified_at`). This task reads/creates a `recipient_links` row keyed by `nik_hash` and the penerima `User`.

Produces for later tasks:
- `App\Models\PinCredential` (table `pin_credentials`: `id`, `nik_hash` unique, `pin` cast `'hashed'`, `failed_attempts` int default 0, `locked_until` nullable timestamp, timestamps).
- `App\Http\Controllers\Auth\PinController::setPin(Request $request): JsonResponse` — authed penerima sets/updates PIN bound to their linked `nik_hash`.
- `App\Http\Controllers\Auth\PinController::login(Request $request): JsonResponse` — NIK+PIN -> `{token, user}` with Sanctum ability `'penerima'`; generic `422 'NIK atau PIN salah.'`; lockout after 5 fails.
- Routes `POST /api/auth/pin/set` (auth:sanctum), `POST /api/auth/pin/login` (throttle:pin-login).

---

- [ ] **Step 1: Write the failing migration/model unit test.**

Create `backend/tests/Unit/PinCredentialTest.php`:

```php
<?php

use App\Models\PinCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('has the expected pin_credentials columns', function () {
    expect(Schema::hasTable('pin_credentials'))->toBeTrue();
    expect(Schema::hasColumns('pin_credentials', [
        'id', 'nik_hash', 'pin', 'failed_attempts', 'locked_until', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('enforces a unique nik_hash', function () {
    PinCredential::create(['nik_hash' => 'hash-a', 'pin' => '123456']);

    expect(fn () => PinCredential::create(['nik_hash' => 'hash-a', 'pin' => '654321']))
        ->toThrow(Illuminate\Database\QueryException::class);
});

it('hashes the pin on write and never stores plaintext', function () {
    $cred = PinCredential::create(['nik_hash' => 'hash-b', 'pin' => '123456']);

    expect($cred->pin)->not->toBe('123456');
    expect(Hash::check('123456', $cred->pin))->toBeTrue();
});

it('defaults failed_attempts to zero and locked_until to null', function () {
    $cred = PinCredential::create(['nik_hash' => 'hash-c', 'pin' => '123456']);

    expect($cred->fresh()->failed_attempts)->toBe(0);
    expect($cred->fresh()->locked_until)->toBeNull();
});
```

- [ ] **Step 2: Run the unit test and see it fail.**

Run:
```
cd backend && php artisan test tests/Unit/PinCredentialTest.php
```
Expected: failure — `Error: Class "App\Models\PinCredential" not found` (and table missing). No tests pass.

- [ ] **Step 3: Create the migration.**

Create `backend/database/migrations/2026_06_25_000500_create_pin_credentials_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pin_credentials', function (Blueprint $table) {
            $table->id();
            $table->string('nik_hash')->unique();
            $table->string('pin');
            $table->unsignedInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pin_credentials');
    }
};
```

- [ ] **Step 4: Create the PinCredential model.**

Create `backend/app/Models/PinCredential.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PinCredential extends Model
{
    protected $table = 'pin_credentials';

    protected $fillable = [
        'nik_hash',
        'pin',
        'failed_attempts',
        'locked_until',
    ];

    protected $hidden = [
        'pin',
    ];

    protected function casts(): array
    {
        return [
            'pin' => 'hashed',
            'failed_attempts' => 'integer',
            'locked_until' => 'datetime',
        ];
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
```

- [ ] **Step 5: Run the unit test and see it pass.**

Run:
```
cd backend && php artisan test tests/Unit/PinCredentialTest.php
```
Expected: `Tests: 4 passed`. (`failed_attempts` default 0, `locked_until` null, `pin` hashed, unique constraint enforced.)

- [ ] **Step 6: Write the failing PIN-set feature test.**

Create `backend/tests/Feature/Auth/PinSetTest.php`:

```php
<?php

use App\Enums\UserRole;
use App\Models\Individual;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function makeLinkedPenerima(string $nik = '3274010101900001'): array
{
    $nikHash = NikHasher::hash($nik);

    $individual = Individual::factory()->create([
        'nik' => $nik,
        'nik_hash' => $nikHash,
    ]);

    $user = User::factory()->create([
        'role' => UserRole::Penerima,
        'aktif' => true,
        'password' => null,
    ]);

    DB::table('recipient_links')->insert([
        'user_id' => $user->id,
        'sso_sub' => null,
        'nik_hash' => $nikHash,
        'linked_via' => 'manual',
        'verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [$user, $nikHash, $nik];
}

it('lets an authenticated linked penerima set a 6-digit PIN, stored hashed', function () {
    [$user, $nikHash] = makeLinkedPenerima();
    Sanctum::actingAs($user, ['penerima']);

    $response = $this->postJson('/api/auth/pin/set', ['pin' => '135790']);

    $response->assertOk()->assertJson(['message' => 'PIN berhasil disimpan.']);

    $cred = PinCredential::where('nik_hash', $nikHash)->first();
    expect($cred)->not->toBeNull();
    expect($cred->getAttributes()['pin'])->not->toBe('135790');
    expect(Hash::check('135790', $cred->getAttributes()['pin']))->toBeTrue();
});

it('rejects a PIN that is not exactly 6 digits', function () {
    [$user] = makeLinkedPenerima();
    Sanctum::actingAs($user, ['penerima']);

    $this->postJson('/api/auth/pin/set', ['pin' => '12ab'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('pin');

    $this->postJson('/api/auth/pin/set', ['pin' => '1234567'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('pin');
});

it('updates the existing PIN when called again', function () {
    [$user, $nikHash] = makeLinkedPenerima();
    Sanctum::actingAs($user, ['penerima']);

    $this->postJson('/api/auth/pin/set', ['pin' => '111111'])->assertOk();
    $this->postJson('/api/auth/pin/set', ['pin' => '222222'])->assertOk();

    expect(PinCredential::where('nik_hash', $nikHash)->count())->toBe(1);
    $cred = PinCredential::where('nik_hash', $nikHash)->first();
    expect(Hash::check('222222', $cred->getAttributes()['pin']))->toBeTrue();
});

it('rejects setting a PIN when the caller has no linked nik_hash', function () {
    $user = User::factory()->create(['role' => UserRole::Penerima, 'aktif' => true]);
    Sanctum::actingAs($user, ['penerima']);

    $this->postJson('/api/auth/pin/set', ['pin' => '135790'])
        ->assertStatus(422)
        ->assertJson(['message' => 'NIK belum tertaut. Lakukan penautan terlebih dahulu.']);
});

it('rejects a staff token without the penerima ability', function () {
    $staff = User::factory()->create(['role' => UserRole::Operator, 'aktif' => true]);
    Sanctum::actingAs($staff, ['staff']);

    $this->postJson('/api/auth/pin/set', ['pin' => '135790'])->assertStatus(403);
});

it('rejects an unauthenticated request', function () {
    $this->postJson('/api/auth/pin/set', ['pin' => '135790'])->assertStatus(401);
});
```

- [ ] **Step 7: Run the PIN-set feature test and see it fail.**

Run:
```
cd backend && php artisan test tests/Feature/Auth/PinSetTest.php
```
Expected: failures — `404 Not Found` for `POST /api/auth/pin/set` (route + controller absent). No tests pass.

- [ ] **Step 8: Write the failing PIN-login feature test.**

Create `backend/tests/Feature/Auth/PinLoginTest.php`:

```php
<?php

use App\Enums\UserRole;
use App\Models\Individual;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function seedPinCredential(string $nik, string $pin, ?int $failed = 0, $lockedUntil = null): array
{
    $nikHash = NikHasher::hash($nik);

    $individual = Individual::factory()->create([
        'nik' => $nik,
        'nik_hash' => $nikHash,
    ]);

    PinCredential::create([
        'nik_hash' => $nikHash,
        'pin' => $pin,
        'failed_attempts' => $failed,
        'locked_until' => $lockedUntil,
    ]);

    return [$nikHash, $individual];
}

it('logs in with NIK + correct PIN and returns a penerima Sanctum token', function () {
    [$nikHash] = seedPinCredential('3274010101900001', '654321');

    $response = $this->postJson('/api/auth/pin/login', [
        'nik' => '3274010101900001',
        'pin' => '654321',
    ]);

    $response->assertOk()
        ->assertJsonStructure(['token', 'user' => ['id', 'role']]);

    expect($response->json('user.role'))->toBe('penerima');

    // failed_attempts reset on success
    expect(PinCredential::where('nik_hash', $nikHash)->first()->failed_attempts)->toBe(0);

    // a penerima user + recipient_link exist for this nik_hash
    $link = DB::table('recipient_links')->where('nik_hash', $nikHash)->first();
    expect($link)->not->toBeNull();
    $user = User::find($link->user_id);
    expect($user->role)->toBe(UserRole::Penerima);

    // token carries only the 'penerima' ability
    $token = explode('|', $response->json('token'))[1] ?? $response->json('token');
    $accessToken = Laravel\Sanctum\PersonalAccessToken::findToken($token);
    expect($accessToken->abilities)->toBe(['penerima']);
});

it('reuses the existing penerima user on subsequent logins', function () {
    seedPinCredential('3274010101900001', '654321');

    $this->postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '654321'])->assertOk();
    $this->postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '654321'])->assertOk();

    expect(DB::table('recipient_links')->where('nik_hash', NikHasher::hash('3274010101900001'))->count())->toBe(1);
    expect(User::where('role', UserRole::Penerima)->count())->toBe(1);
});

it('rejects a wrong PIN with a generic 422 and increments failed_attempts', function () {
    [$nikHash] = seedPinCredential('3274010101900001', '654321');

    $response = $this->postJson('/api/auth/pin/login', [
        'nik' => '3274010101900001',
        'pin' => '000000',
    ]);

    $response->assertStatus(422)->assertJson(['message' => 'NIK atau PIN salah.']);

    expect(PinCredential::where('nik_hash', $nikHash)->first()->failed_attempts)->toBe(1);
});

it('returns the same generic message when the NIK does not exist (no enumeration)', function () {
    $response = $this->postJson('/api/auth/pin/login', [
        'nik' => '9999999999999999',
        'pin' => '654321',
    ]);

    $response->assertStatus(422)->assertJson(['message' => 'NIK atau PIN salah.']);
});

it('locks the account after 5 failed attempts and rejects even a correct PIN while locked', function () {
    [$nikHash] = seedPinCredential('3274010101900001', '654321');

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '000000'])
            ->assertStatus(422);
    }

    $cred = PinCredential::where('nik_hash', $nikHash)->first();
    expect($cred->failed_attempts)->toBeGreaterThanOrEqual(5);
    expect($cred->locked_until)->not->toBeNull();
    expect($cred->locked_until->isFuture())->toBeTrue();

    // correct PIN while locked -> still rejected with the lock message
    $this->postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '654321'])
        ->assertStatus(423)
        ->assertJson(['message' => 'Akun terkunci sementara. Coba lagi nanti.']);
});

it('validates that nik and pin are required', function () {
    $this->postJson('/api/auth/pin/login', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['nik', 'pin']);
});
```

- [ ] **Step 9: Run the PIN-login feature test and see it fail.**

Run:
```
cd backend && php artisan test tests/Feature/Auth/PinLoginTest.php
```
Expected: failures — `404 Not Found` for `POST /api/auth/pin/login`. No tests pass.

- [ ] **Step 10: Create the PinController.**

Create `backend/app/Http/Controllers/Auth/PinController.php`:

```php
<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\NikHasher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PinController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const LOCK_MINUTES = 15;

    /**
     * Authenticated penerima sets/updates the PIN bound to their linked nik_hash.
     */
    public function setPin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $user = $request->user();

        $link = DB::table('recipient_links')
            ->where('user_id', $user->id)
            ->whereNotNull('verified_at')
            ->first();

        if ($link === null) {
            throw ValidationException::withMessages([
                'nik' => ['NIK belum tertaut. Lakukan penautan terlebih dahulu.'],
            ])->status(422);
        }

        PinCredential::updateOrCreate(
            ['nik_hash' => $link->nik_hash],
            [
                'pin' => $validated['pin'],
                'failed_attempts' => 0,
                'locked_until' => null,
            ],
        );

        AuditLogger::record('pin.set', ['user_id' => $user->id]);

        return response()->json(['message' => 'PIN berhasil disimpan.']);
    }

    /**
     * NIK + PIN -> mint a penerima Sanctum token. Generic errors, lockout after 5 fails.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nik' => ['required', 'string'],
            'pin' => ['required', 'string'],
        ]);

        $nikHash = NikHasher::hash($validated['nik']);
        $cred = PinCredential::where('nik_hash', $nikHash)->first();

        // No credential: generic failure, never reveal existence.
        if ($cred === null) {
            AuditLogger::record('pin.login.failed', ['reason' => 'no_credential']);

            throw ValidationException::withMessages([
                'nik' => ['NIK atau PIN salah.'],
            ])->status(422);
        }

        // Locked: reject regardless of PIN correctness.
        if ($cred->isLocked()) {
            AuditLogger::record('pin.login.locked', ['nik_hash' => $nikHash]);

            return response()->json([
                'message' => 'Akun terkunci sementara. Coba lagi nanti.',
                'errors' => ['nik' => ['Akun terkunci sementara. Coba lagi nanti.']],
            ], 423);
        }

        // Wrong PIN: increment + maybe lock.
        if (! Hash::check($validated['pin'], $cred->getAttributes()['pin'])) {
            $cred->failed_attempts++;

            if ($cred->failed_attempts >= self::MAX_ATTEMPTS) {
                $cred->locked_until = now()->addMinutes(self::LOCK_MINUTES);
            }

            $cred->save();

            AuditLogger::record('pin.login.failed', [
                'nik_hash' => $nikHash,
                'failed_attempts' => $cred->failed_attempts,
            ]);

            throw ValidationException::withMessages([
                'nik' => ['NIK atau PIN salah.'],
            ])->status(422);
        }

        // Success: reset counters, resolve/create penerima user + link, mint token.
        $cred->failed_attempts = 0;
        $cred->locked_until = null;
        $cred->save();

        $user = $this->resolvePenerima($nikHash);

        $token = $user->createToken('penerima-pin', ['penerima'])->plainTextToken;

        AuditLogger::record('pin.login.success', ['user_id' => $user->id]);

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'role' => $user->role->value,
            ],
        ]);
    }

    /**
     * Find or create the penerima User linked to the given nik_hash via recipient_links.
     */
    private function resolvePenerima(string $nikHash): User
    {
        return DB::transaction(function () use ($nikHash) {
            $link = DB::table('recipient_links')->where('nik_hash', $nikHash)->first();

            if ($link !== null && $link->user_id !== null) {
                return User::findOrFail($link->user_id);
            }

            $user = User::create([
                'name' => 'Penerima',
                'role' => UserRole::Penerima,
                'aktif' => true,
                'password' => null,
            ]);

            DB::table('recipient_links')->updateOrInsert(
                ['nik_hash' => $nikHash],
                [
                    'user_id' => $user->id,
                    'sso_sub' => null,
                    'linked_via' => 'manual',
                    'verified_at' => now(),
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );

            return $user;
        });
    }
}
```

- [ ] **Step 11: Register the routes with throttle + ability/auth middleware.**

In `backend/routes/api.php`, inside the existing `Route::prefix('auth')` group (or alongside the other `/api/auth/*` routes), add:

```php
use App\Http\Controllers\Auth\PinController;

// NIK + PIN fallback auth.
Route::post('/auth/pin/login', [PinController::class, 'login'])
    ->middleware('throttle:pin-login');

Route::post('/auth/pin/set', [PinController::class, 'setPin'])
    ->middleware(['auth:sanctum', 'ability:penerima']);
```

Then register the `pin-login` rate limiter. In `backend/app/Providers/AppServiceProvider.php` (or the existing `RouteServiceProvider`/`bootstrap/app.php` rate-limiter block), inside `boot()`:

```php
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

RateLimiter::for('pin-login', function (Request $request) {
    return [
        Limit::perMinute(10)->by($request->ip()),
        Limit::perMinute(5)->by('nik:'.sha1((string) $request->input('nik'))),
    ];
});
```

(Note: `ability:penerima` is Sanctum's `CheckAbilities` alias registered in `bootstrap/app.php` middleware aliases as `'ability' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class`. If not yet aliased, add it there.)

- [ ] **Step 12: Ensure the `ability` middleware alias exists.**

In `backend/bootstrap/app.php`, inside `->withMiddleware(function (Middleware $middleware) { ... })`, confirm/add:

```php
$middleware->alias([
    'ability' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
    'abilities' => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
]);
```

(Keep any existing aliases such as `'role' => \App\Http\Middleware\EnsureRole::class` from Plan 2 — append, do not overwrite.)

- [ ] **Step 13: Run the PIN-set feature test and see it pass.**

Run:
```
cd backend && php artisan test tests/Feature/Auth/PinSetTest.php
```
Expected: `Tests: 6 passed` — 6-digit set stored hashed, non-6-digit rejected (422), update-in-place keeps one row, unlinked caller 422, staff token 403, unauthenticated 401.

- [ ] **Step 14: Run the PIN-login feature test and see it pass.**

Run:
```
cd backend && php artisan test tests/Feature/Auth/PinLoginTest.php
```
Expected: `Tests: 6 passed` — correct PIN returns a `penerima`-ability token, reuse keeps one user/link, wrong PIN -> generic 422 + `failed_attempts` increments, unknown NIK -> same generic 422, 5 fails -> 423 lock message even with correct PIN, missing fields -> 422 validation.

- [ ] **Step 15: Run the full auth suite to confirm no regressions.**

Run:
```
cd backend && php artisan test tests/Feature/Auth tests/Unit/PinCredentialTest.php
```
Expected: all green (Plan 2 Sanctum auth tests + Plan 4 SSO tests + the 3 new PIN test files). `Tests: <N> passed`, `0 failed`.

- [ ] **Step 16: Commit.**

Run:
```
cd backend && git add app/Models/PinCredential.php app/Http/Controllers/Auth/PinController.php database/migrations/2026_06_25_000500_create_pin_credentials_table.php routes/api.php app/Providers/AppServiceProvider.php bootstrap/app.php tests/Unit/PinCredentialTest.php tests/Feature/Auth/PinLoginTest.php tests/Feature/Auth/PinSetTest.php && git commit -m "feat(auth): add NIK+PIN credential and login with lockout

Add pin_credentials table + PinCredential model (hashed pin cast).
PinController::setPin binds a 6-digit PIN to the authed penerima's
linked nik_hash; ::login resolves Individual by nik_hash, checks
lockout + Hash::check, mints a penerima-ability Sanctum token, and
returns a generic 'NIK atau PIN salah.' on any failure (no NIK
enumeration). Locks for 15 min after 5 failed attempts; pin-login
route is rate-limited per IP and per NIK.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```
Expected: one commit created; `git status` clean for these paths.

---

### Task 6: Warga sub<->nik_hash one-time binding

**Files:**
- Create: `backend/app/Http/Controllers/Auth/RecipientLinkController.php`
- Modify: `backend/routes/api.php` (add `POST /api/auth/recipient/bind`)
- Test: `backend/tests/Feature/Auth/RecipientLinkBindTest.php`

**Interfaces:**
- Consumes from Plan 1/2:
  - `App\Models\Individual` — columns `nik_hash` (string, unique), `nama` (string), `tgl_lahir` (date), encrypted `nik`.
  - `App\Models\User` — `HasApiTokens`, nullable `sso_sub` (string, unique), `role` cast to `App\Enums\UserRole`, `aktif` (bool).
  - `App\Enums\UserRole` — case `Penerima` (value `'penerima'`) added in earlier Plan 4 task.
  - `App\Support\NikHasher::hash(string $nik): string` — deterministic HMAC keyed by `DINSOS_PII_PEPPER`.
  - `App\Support\AuditLogger::record(string $action, array $context = [], ?\App\Models\User $actor = null): void`.
  - `recipient_links` table (Plan 1): columns `sso_sub` (string, nullable), `nik_hash` (string), `linked_via` (enum `auto|manual`), `verified_at` (timestamp nullable), `created_at`, `updated_at`. Unique on `nik_hash`; a row per linked penerima.
  - Sanctum penerima token ability `'penerima'` (minted by earlier Plan 4 SSO/PIN tasks).
- Consumes from earlier Plan 4 tasks:
  - `App\Services\Sso\UserProvisioner::fromClaims(array $claims): User` — used in tests to create an SSO-provisioned penerima user.
- Produces for later tasks:
  - A bound `recipient_links` row (`sso_sub` <-> `nik_hash`, `linked_via='manual'`, `verified_at` set) that `App\Http\Controllers\CekStatusController::index` (Task 7) reads to resolve the authenticated penerima's own `Individual` and disbursements.
  - `RecipientLinkController::bind(Request $request): JsonResponse` mounted at `POST /api/auth/recipient/bind` (auth:sanctum, ability `penerima`).

---

- [ ] **Step 1: Write the failing feature test for successful bind + mismatch + duplicate + rate-limit + no field-level leak.**

Create `backend/tests/Feature/Auth/RecipientLinkBindTest.php`:

```php
<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Individual;
use App\Models\User;
use App\Support\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * Create an SSO-provisioned penerima User and authenticate it with a Sanctum
 * token carrying the 'penerima' ability (mirrors the real login flow).
 */
function actingAsPenerima(?string $ssoSub = null): User
{
    $user = User::factory()->create([
        'sso_sub' => $ssoSub ?? 'sso-sub-'.fake()->uuid(),
        'role' => UserRole::Penerima,
        'aktif' => true,
        'password' => null,
    ]);

    Sanctum::actingAs($user, ['penerima']);

    return $user;
}

function makeIndividual(array $overrides = []): Individual
{
    $nik = $overrides['nik'] ?? '6471010101900001';

    return Individual::factory()->create(array_merge([
        'nik' => $nik,
        'nik_hash' => NikHasher::hash($nik),
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ], array_diff_key($overrides, ['nik' => null])) + ['nik' => $nik]);
}

beforeEach(function () {
    RateLimiter::clear('recipient-bind:'.'127.0.0.1');
});

it('binds a matching penerima to their bansos record', function () {
    $user = actingAsPenerima('sso-sub-budi');
    $individual = makeIndividual();

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'budi santoso',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertOk()
        ->assertJsonPath('message', 'Akun berhasil ditautkan dengan data bansos Anda.');

    $this->assertDatabaseHas('recipient_links', [
        'sso_sub' => 'sso-sub-budi',
        'nik_hash' => NikHasher::hash('6471010101900001'),
        'linked_via' => 'manual',
    ]);

    $link = DB::table('recipient_links')->where('sso_sub', 'sso-sub-budi')->first();
    expect($link->verified_at)->not->toBeNull();
});

it('rejects a name mismatch with a generic message and no field leak', function () {
    actingAsPenerima();
    makeIndividual();

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Orang Lain',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Data yang Anda masukkan tidak cocok dengan data bansos. Periksa kembali NIK, nama, dan tanggal lahir Anda.');

    // No field-level leak: errors must not reveal which field mismatched.
    expect($response->json('errors'))->toBeNull();
    $this->assertDatabaseMissing('recipient_links', [
        'nik_hash' => NikHasher::hash('6471010101900001'),
    ]);
});

it('rejects a tgl_lahir mismatch with the same generic message', function () {
    actingAsPenerima();
    makeIndividual();

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1991-12-31',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Data yang Anda masukkan tidak cocok dengan data bansos. Periksa kembali NIK, nama, dan tanggal lahir Anda.');
});

it('rejects an unknown NIK with the same generic message (no enumeration)', function () {
    actingAsPenerima();
    makeIndividual();

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '9999999999999999',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Data yang Anda masukkan tidak cocok dengan data bansos. Periksa kembali NIK, nama, dan tanggal lahir Anda.');
});

it('rejects when this user is already linked', function () {
    $user = actingAsPenerima('sso-sub-budi');
    makeIndividual();

    DB::table('recipient_links')->insert([
        'sso_sub' => 'sso-sub-budi',
        'nik_hash' => NikHasher::hash('6471010101900001'),
        'linked_via' => 'manual',
        'verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertStatus(409)
        ->assertJsonPath('message', 'Akun Anda sudah ditautkan dengan data bansos.');
});

it('rejects when the bansos record is already claimed by another user', function () {
    actingAsPenerima('sso-sub-baru');
    makeIndividual();

    DB::table('recipient_links')->insert([
        'sso_sub' => 'sso-sub-lama',
        'nik_hash' => NikHasher::hash('6471010101900001'),
        'linked_via' => 'manual',
        'verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertStatus(409)
        ->assertJsonPath('message', 'Data bansos ini sudah ditautkan dengan akun lain.');

    $this->assertDatabaseMissing('recipient_links', [
        'sso_sub' => 'sso-sub-baru',
    ]);
});

it('validates the request body', function () {
    actingAsPenerima();

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '123',
        'nama' => '',
        'tgl_lahir' => 'bukan-tanggal',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['nik', 'nama', 'tgl_lahir']);
});

it('rate-limits after too many failed attempts and locks out', function () {
    actingAsPenerima('sso-sub-spam');
    makeIndividual();

    // 5 wrong attempts are allowed (each returns 422 generic mismatch).
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/recipient/bind', [
            'nik' => '6471010101900001',
            'nama' => 'Salah Nama',
            'tgl_lahir' => '1990-01-01',
        ])->assertStatus(422);
    }

    // 6th attempt is locked out, even with correct data.
    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertStatus(429)
        ->assertJsonPath('message', 'Terlalu banyak percobaan. Coba lagi nanti.');

    $this->assertDatabaseMissing('recipient_links', [
        'sso_sub' => 'sso-sub-spam',
    ]);
});

it('rejects staff tokens (wrong ability) from binding', function () {
    $staff = User::factory()->create([
        'role' => UserRole::Operator,
        'aktif' => true,
    ]);
    Sanctum::actingAs($staff, ['staff']);
    makeIndividual();

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertStatus(403);
});

it('requires authentication', function () {
    makeIndividual();

    $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ])->assertStatus(401);
});
```

- [ ] **Step 2: Run the test and confirm it fails (no route yet).**

Run:

```bash
cd backend && php artisan test --env=testing tests/Feature/Auth/RecipientLinkBindTest.php
```

Expected: tests fail. The 404-driven assertions surface first, e.g. `Expected response status code [200] but received [404]` for the success test (route `/api/auth/recipient/bind` is not defined), and the auth/ability tests fail because there is no protected route to reject against. No risk of false-positive pass.

- [ ] **Step 3: Create the `RecipientLinkController` with full bind logic (generic errors, rate-limit, ability check, own-data scoping, audit).**

Create `backend/app/Http/Controllers/Auth/RecipientLinkController.php`:

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Individual;
use App\Support\AuditLogger;
use App\Support\NikHasher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecipientLinkController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 900; // 15 minutes lockout window

    private const GENERIC_MISMATCH = 'Data yang Anda masukkan tidak cocok dengan data bansos. Periksa kembali NIK, nama, dan tanggal lahir Anda.';

    public function bind(Request $request): JsonResponse
    {
        $user = $request->user();

        // Ability gate: only penerima tokens may bind. Reject staff tokens.
        if ($user === null || ! $user->tokenCan('penerima')) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses untuk menautkan data bansos.',
            ], 403);
        }

        $throttleKey = $this->throttleKey($request, $user);

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            AuditLogger::record('recipient.bind', [
                'result' => 'rate_limited',
                'sso_sub' => $user->sso_sub,
            ], $user);

            return response()->json([
                'message' => 'Terlalu banyak percobaan. Coba lagi nanti.',
            ], 429);
        }

        $validated = $request->validate([
            'nik' => ['required', 'string', 'regex:/^[0-9]{16}$/'],
            'nama' => ['required', 'string', 'max:255'],
            'tgl_lahir' => ['required', 'date'],
        ], [], [
            'nik' => 'NIK',
            'nama' => 'nama',
            'tgl_lahir' => 'tanggal lahir',
        ]);

        $subject = $this->subjectKey($user);

        // This account already linked -> 409, generic, no record probing.
        $alreadyLinked = DB::table('recipient_links')
            ->where('sso_sub', $subject)
            ->exists();

        if ($alreadyLinked) {
            AuditLogger::record('recipient.bind', [
                'result' => 'already_linked',
                'sso_sub' => $subject,
            ], $user);

            return response()->json([
                'message' => 'Akun Anda sudah ditautkan dengan data bansos.',
            ], 409);
        }

        $nikHash = NikHasher::hash($validated['nik']);

        $individual = Individual::query()->where('nik_hash', $nikHash)->first();

        $matches = $individual !== null
            && $this->namesMatch($individual->nama, $validated['nama'])
            && $this->datesMatch($individual->tgl_lahir, $validated['tgl_lahir']);

        if (! $matches) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            AuditLogger::record('recipient.bind', [
                'result' => 'mismatch',
                'sso_sub' => $subject,
                // Never log raw NIK/name/dob; only the deterministic hash.
                'nik_hash' => $nikHash,
            ], $user);

            return response()->json([
                'message' => self::GENERIC_MISMATCH,
            ], 422);
        }

        // The bansos record is already claimed by another account -> 409.
        $claimedByOther = DB::table('recipient_links')
            ->where('nik_hash', $nikHash)
            ->exists();

        if ($claimedByOther) {
            AuditLogger::record('recipient.bind', [
                'result' => 'already_claimed',
                'sso_sub' => $subject,
                'nik_hash' => $nikHash,
            ], $user);

            return response()->json([
                'message' => 'Data bansos ini sudah ditautkan dengan akun lain.',
            ], 409);
        }

        try {
            DB::table('recipient_links')->insert([
                'sso_sub' => $subject,
                'nik_hash' => $nikHash,
                'linked_via' => 'manual',
                'verified_at' => Carbon::now(),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            // Race: nik_hash unique constraint won between the check and insert.
            AuditLogger::record('recipient.bind', [
                'result' => 'already_claimed',
                'sso_sub' => $subject,
                'nik_hash' => $nikHash,
            ], $user);

            return response()->json([
                'message' => 'Data bansos ini sudah ditautkan dengan akun lain.',
            ], 409);
        }

        // Successful bind clears the user's throttle window.
        RateLimiter::clear($throttleKey);

        AuditLogger::record('recipient.bind', [
            'result' => 'success',
            'sso_sub' => $subject,
            'nik_hash' => $nikHash,
        ], $user);

        return response()->json([
            'message' => 'Akun berhasil ditautkan dengan data bansos Anda.',
        ]);
    }

    /**
     * Stable subject for the recipient_links row. Prefer the SSO subject; fall
     * back to a deterministic local id for NIK+PIN-provisioned penerima users.
     */
    private function subjectKey(\App\Models\User $user): string
    {
        return $user->sso_sub ?: 'local:'.$user->getKey();
    }

    private function throttleKey(Request $request, \App\Models\User $user): string
    {
        return 'recipient-bind:'.$user->getKey().':'.$request->ip();
    }

    private function namesMatch(?string $stored, string $input): bool
    {
        return $this->normalize($stored) === $this->normalize($input)
            && $this->normalize($stored) !== '';
    }

    private function datesMatch(mixed $stored, string $input): bool
    {
        try {
            $storedDate = Carbon::parse((string) $stored)->toDateString();
            $inputDate = Carbon::parse($input)->toDateString();
        } catch (\Throwable) {
            return false;
        }

        return $storedDate === $inputDate;
    }

    private function normalize(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        // Lowercase, collapse internal whitespace, trim. Case-insensitive,
        // whitespace-insensitive comparison without leaking specifics.
        $value = Str::lower(trim($value));

        return (string) preg_replace('/\s+/', ' ', $value);
    }
}
```

- [ ] **Step 4: Register the route under auth:sanctum.**

In `backend/routes/api.php`, add (inside the existing `/api/auth` grouping, protected by `auth:sanctum`):

```php
use App\Http\Controllers\Auth\RecipientLinkController;

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/recipient/bind', [RecipientLinkController::class, 'bind'])
        ->name('auth.recipient.bind');
});
```

If an `auth:sanctum` group already exists in `routes/api.php` (from Plan 2/earlier Plan 4 tasks), add only the single `Route::post(...)` line inside it and the `use` statement at the top — do not create a second middleware group.

- [ ] **Step 5: Run the test and confirm all cases pass.**

Run:

```bash
cd backend && php artisan test --env=testing tests/Feature/Auth/RecipientLinkBindTest.php
```

Expected: all examples green, e.g. `Tests: 11 passed`. Specifically: success creates the `linked_via=manual` row with `verified_at`; name/dob/unknown-NIK mismatches all return `422` with the identical generic message and `errors === null` (no field leak); already-linked returns `409`; record-claimed-by-other returns `409`; malformed body returns `422` with validation errors on `nik`/`nama`/`tgl_lahir`; 6th attempt returns `429`; staff `'staff'`-ability token returns `403`; unauthenticated returns `401`.

- [ ] **Step 6: Run the full auth suite to confirm no regressions in earlier Plan 4 tasks.**

Run:

```bash
cd backend && php artisan test --env=testing tests/Feature/Auth
```

Expected: the whole `tests/Feature/Auth` directory passes (SSO redirect/callback, PIN, and this bind test), confirming the new route/middleware did not break the existing Sanctum + ability wiring.

- [ ] **Step 7: Commit.**

Run:

```bash
cd backend && git add app/Http/Controllers/Auth/RecipientLinkController.php routes/api.php tests/Feature/Auth/RecipientLinkBindTest.php && git commit -m "feat(auth): one-time NIK+nama+tgl_lahir recipient binding

Add RecipientLinkController::bind for authenticated penerima to link their
account to a bansos record via NIK+nama+tgl_lahir (linked_via=manual).
Generic mismatch errors (no field-level leak), per-user/IP rate-limit and
lockout, duplicate/claimed-record guards, and recipient.bind audit logging.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 7: Penerima cek-status endpoint + ability separation

**Files:**
- Create: `backend/app/Http/Controllers/CekStatusController.php`
- Create: `backend/app/Http/Middleware/EnsureTokenAbility.php`
- Modify: `backend/routes/api.php`
- Modify: `backend/bootstrap/app.php` (register middleware alias `ability`)
- Test: `backend/tests/Feature/Auth/CekStatusTest.php`
- Test: `backend/tests/Feature/Auth/AbilitySeparationTest.php`

**Interfaces:**
- Consumes from Plan 1: `App\Models\Individual` (columns: `nik` encrypted, `nik_hash` unique, `nama`, `tgl_lahir`, `desil`, `difabel` boolean), `App\Models\BansosDisbursement` (FK `individual_id`, columns `program`, `periode`, `nominal`, `status`, `tanggal_cair`), `App\Services\NikHasher::hash(string $nik): string`.
- Consumes from Plan 2: `App\Models\User` (HasApiTokens, `role` cast to `App\Enums\UserRole`, `aktif`), `EnsureRole` alias `role`, Sanctum auth, `App\Services\AuditLogger::record(...)`.
- Consumes from Plan 4 Task 4/6: `App\Models\RecipientLink` (columns `user_id` nullable, `sso_sub` nullable, `nik_hash`, `linked_via` enum, `verified_at`), `App\Enums\UserRole::PENERIMA`, penerima tokens minted with ability `'penerima'`, staff tokens minted with ability `'staff'`.
- Produces for later tasks: `App\Http\Middleware\EnsureTokenAbility` (alias `ability`, usage `ability:penerima` / `ability:staff` — rejects with 403 `{message: 'Akses ditolak.'}` when the current access token lacks the named ability); route `GET /api/penerima/cek-status` returning `{data: {profil, disbursements, desil, difabel}}`.

---

- [ ] **Step 1: Write failing test — middleware alias `ability` rejects missing ability (403).**
  Create `backend/tests/Feature/Auth/AbilitySeparationTest.php`:
  ```php
  <?php

  use App\Enums\UserRole;
  use App\Models\User;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  it('rejects a staff token from a penerima-ability route with 403', function () {
      $staff = User::factory()->create([
          'role' => UserRole::OPERATOR,
          'aktif' => true,
      ]);
      $token = $staff->createToken('staff-token', ['staff'])->plainTextToken;

      $this->withHeader('Authorization', "Bearer {$token}")
          ->getJson('/api/penerima/cek-status')
          ->assertStatus(403)
          ->assertJson(['message' => 'Akses ditolak.']);
  });

  it('rejects a penerima token from a staff-ability route with 403', function () {
      $penerima = User::factory()->create([
          'role' => UserRole::PENERIMA,
          'aktif' => true,
      ]);
      $token = $penerima->createToken('penerima-token', ['penerima'])->plainTextToken;

      $this->withHeader('Authorization', "Bearer {$token}")
          ->getJson('/api/staff/users')
          ->assertStatus(403)
          ->assertJson(['message' => 'Akses ditolak.']);
  });
  ```
  (Assumes a staff route `GET /api/staff/users` exists from Plan 2 guarded by `ability:staff`; if its group is not yet ability-guarded, Step 6 wires it.)

- [ ] **Step 2: Run the new test and see it fail.**
  Command:
  ```
  cd backend && php artisan test tests/Feature/Auth/AbilitySeparationTest.php
  ```
  Expected: FAIL. The penerima route does not exist yet (404 on `/api/penerima/cek-status`, not 403) and the `ability` middleware alias is unregistered, e.g. `Expected status code 403 but received 404.` and/or `Target class [ability] does not exist.`

- [ ] **Step 3: Implement `EnsureTokenAbility` middleware (minimal, fail-closed).**
  Create `backend/app/Http/Middleware/EnsureTokenAbility.php`:
  ```php
  <?php

  namespace App\Http\Middleware;

  use Closure;
  use Illuminate\Http\Request;
  use Symfony\Component\HttpFoundation\Response;

  class EnsureTokenAbility
  {
      public function handle(Request $request, Closure $next, string $ability): Response
      {
          $user = $request->user();

          if ($user === null || ! $user->tokenCan($ability)) {
              return response()->json(['message' => 'Akses ditolak.'], 403);
          }

          return $next($request);
      }
  }
  ```

- [ ] **Step 4: Register the `ability` middleware alias.**
  In `backend/bootstrap/app.php`, inside the `->withMiddleware(function (Middleware $middleware) { ... })` closure (where the `role` alias is already registered), add the alias:
  ```php
  $middleware->alias([
      'ability' => \App\Http\Middleware\EnsureTokenAbility::class,
  ]);
  ```
  If an `$middleware->alias([...])` array already exists, add the `'ability' => \App\Http\Middleware\EnsureTokenAbility::class,` line into that existing array instead of adding a second `alias()` call.

- [ ] **Step 5: Add the penerima route group guarded by `auth:sanctum` + `ability:penerima` + `role:penerima`.**
  In `backend/routes/api.php`, add (using the existing controller imports convention at top of file, add `use App\Http\Controllers\CekStatusController;`):
  ```php
  Route::middleware(['auth:sanctum', 'ability:penerima', 'role:penerima'])
      ->prefix('penerima')
      ->group(function () {
          Route::get('cek-status', [CekStatusController::class, 'index']);
      });
  ```

- [ ] **Step 6: Guard the existing staff route group with `ability:staff`.**
  In `backend/routes/api.php`, locate the existing staff group (the one with `->prefix('staff')` / `auth:sanctum` + `role:...` from Plan 2). Add `'ability:staff'` to its middleware array so it reads, e.g.:
  ```php
  Route::middleware(['auth:sanctum', 'ability:staff', 'role:admin,operator,viewer'])
      ->prefix('staff')
      ->group(function () {
          // ...existing staff routes unchanged...
      });
  ```
  Do not change the route definitions inside the group; only extend the middleware array.

- [ ] **Step 7: Add a minimal `CekStatusController` so the penerima route resolves (returns 200 for linked, before scoping logic).**
  Create `backend/app/Http/Controllers/CekStatusController.php`:
  ```php
  <?php

  namespace App\Http\Controllers;

  use Illuminate\Http\JsonResponse;
  use Illuminate\Http\Request;

  class CekStatusController extends Controller
  {
      public function index(Request $request): JsonResponse
      {
          return response()->json(['data' => []]);
      }
  }
  ```

- [ ] **Step 8: Run the ability-separation test and see it pass.**
  Command:
  ```
  cd backend && php artisan test tests/Feature/Auth/AbilitySeparationTest.php
  ```
  Expected: PASS — `Tests: 2 passed`. Staff token -> 403 on penerima route (ability mismatch), penerima token -> 403 on staff route (ability mismatch).

- [ ] **Step 9: Write failing test — cek-status scoping, 409 unlinked, own-data only.**
  Create `backend/tests/Feature/Auth/CekStatusTest.php`:
  ```php
  <?php

  use App\Enums\UserRole;
  use App\Models\BansosDisbursement;
  use App\Models\Individual;
  use App\Models\RecipientLink;
  use App\Models\User;
  use App\Services\NikHasher;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  /**
   * Helper: create a penerima user, an Individual with disbursements,
   * link them via recipient_links, and return [User $user, string $token, Individual $ind].
   */
  function makeLinkedPenerima(string $nik, string $nama): array
  {
      $user = User::factory()->create([
          'role' => UserRole::PENERIMA,
          'aktif' => true,
      ]);

      $ind = Individual::factory()->create([
          'nik' => $nik,
          'nama' => $nama,
          'desil' => 3,
          'difabel' => false,
      ]);

      RecipientLink::create([
          'user_id' => $user->id,
          'sso_sub' => $user->sso_sub,
          'nik_hash' => NikHasher::hash($nik),
          'linked_via' => 'manual',
          'verified_at' => now(),
      ]);

      BansosDisbursement::factory()->count(2)->create([
          'individual_id' => $ind->id,
      ]);

      $token = $user->createToken('penerima-token', ['penerima'])->plainTextToken;

      return [$user, $token, $ind];
  }

  it('returns the linked penerima own profile, desil, difabel and disbursements', function () {
      [$userA, $tokenA, $indA] = makeLinkedPenerima('3174010101900001', 'Andi');

      $response = $this->withHeader('Authorization', "Bearer {$tokenA}")
          ->getJson('/api/penerima/cek-status')
          ->assertOk();

      $response->assertJsonPath('data.profil.nama', 'Andi');
      $response->assertJsonPath('data.desil', 3);
      $response->assertJsonPath('data.difabel', false);
      $response->assertJsonCount(2, 'data.disbursements');
  });

  it('never exposes another penerima disbursements (strict own-data scoping)', function () {
      [$userA, $tokenA, $indA] = makeLinkedPenerima('3174010101900001', 'Andi');
      [$userB, $tokenB, $indB] = makeLinkedPenerima('3174010101900002', 'Budi');

      $idsB = BansosDisbursement::where('individual_id', $indB->id)->pluck('id')->all();

      $response = $this->withHeader('Authorization', "Bearer {$tokenA}")
          ->getJson('/api/penerima/cek-status')
          ->assertOk();

      $returnedIds = collect($response->json('data.disbursements'))->pluck('id')->all();

      expect($returnedIds)->not->toContain(...$idsB);
      foreach ($returnedIds as $id) {
          expect(BansosDisbursement::find($id)->individual_id)->toBe($indA->id);
      }
  });

  it('returns 409 in Bahasa when the penerima account is not linked', function () {
      $user = User::factory()->create([
          'role' => UserRole::PENERIMA,
          'aktif' => true,
      ]);
      $token = $user->createToken('penerima-token', ['penerima'])->plainTextToken;

      $this->withHeader('Authorization', "Bearer {$token}")
          ->getJson('/api/penerima/cek-status')
          ->assertStatus(409)
          ->assertJson(['message' => 'Akun belum tertaut ke data penerima.']);
  });
  ```

- [ ] **Step 10: Run the cek-status test and see it fail.**
  Command:
  ```
  cd backend && php artisan test tests/Feature/Auth/CekStatusTest.php
  ```
  Expected: FAIL — the stub controller returns `{"data":[]}`, so `assertJsonPath('data.profil.nama', 'Andi')` and `assertStatus(409)` for the unlinked case both fail, e.g. `Failed asserting that null matches expected 'Andi'.`

- [ ] **Step 11: Implement `CekStatusController::index` with strict own-data scoping + 409 + audit.**
  Replace `backend/app/Http/Controllers/CekStatusController.php` with:
  ```php
  <?php

  namespace App\Http\Controllers;

  use App\Models\BansosDisbursement;
  use App\Models\Individual;
  use App\Models\RecipientLink;
  use App\Services\AuditLogger;
  use Illuminate\Http\JsonResponse;
  use Illuminate\Http\Request;

  class CekStatusController extends Controller
  {
      public function index(Request $request): JsonResponse
      {
          $user = $request->user();

          $link = RecipientLink::query()
              ->where('user_id', $user->id)
              ->whereNotNull('verified_at')
              ->first();

          if ($link === null) {
              return response()->json([
                  'message' => 'Akun belum tertaut ke data penerima.',
              ], 409);
          }

          $individual = Individual::query()
              ->where('nik_hash', $link->nik_hash)
              ->first();

          if ($individual === null) {
              return response()->json([
                  'message' => 'Akun belum tertaut ke data penerima.',
              ], 409);
          }

          $disbursements = BansosDisbursement::query()
              ->where('individual_id', $individual->id)
              ->orderByDesc('tanggal_cair')
              ->get()
              ->map(fn (BansosDisbursement $d) => [
                  'id' => $d->id,
                  'program' => $d->program,
                  'periode' => $d->periode,
                  'nominal' => $d->nominal,
                  'status' => $d->status,
                  'tanggal_cair' => optional($d->tanggal_cair)->toDateString(),
              ])
              ->all();

          AuditLogger::record(
              action: 'penerima.cek_status',
              actorId: $user->id,
              meta: ['individual_id' => $individual->id],
          );

          return response()->json([
              'data' => [
                  'profil' => [
                      'nama' => $individual->nama,
                      'nik' => $individual->nik,
                  ],
                  'desil' => $individual->desil,
                  'difabel' => (bool) $individual->difabel,
                  'disbursements' => $disbursements,
              ],
          ]);
      }
  }
  ```
  Scoping is enforced by deriving `nik_hash` only from the caller's own `RecipientLink` (`where user_id = current user`) and querying disbursements solely by that resolved `individual_id` — there is no client-supplied identifier path. If the `AuditLogger::record` signature in Plan 2 uses positional/different argument names, adapt the call to match exactly (do not change scoping logic).

- [ ] **Step 12: Run the cek-status test and see it pass.**
  Command:
  ```
  cd backend && php artisan test tests/Feature/Auth/CekStatusTest.php
  ```
  Expected: PASS — `Tests: 3 passed`. Linked penerima sees own profile/desil/difabel + exactly 2 disbursements; A never sees B's ids; unlinked -> 409 Bahasa.

- [ ] **Step 13: Run both Task 7 test files together to confirm no regressions in separation.**
  Command:
  ```
  cd backend && php artisan test tests/Feature/Auth/CekStatusTest.php tests/Feature/Auth/AbilitySeparationTest.php
  ```
  Expected: PASS — `Tests: 5 passed`.

- [ ] **Step 14: Run the full auth suite to confirm Plan 4 + Plan 2 staff routes still pass after adding `ability:staff`.**
  Command:
  ```
  cd backend && php artisan test tests/Feature/Auth tests/Feature/Staff
  ```
  Expected: PASS — all existing auth and staff feature tests green (staff tokens minted with ability `'staff'` from Task 6 satisfy the new `ability:staff` guard; no failures). If any staff test mints a token without abilities, update that token-minting helper to include `['staff']` (test-only change).

- [ ] **Step 15: Commit.**
  Command:
  ```
  cd backend && git add app/Http/Controllers/CekStatusController.php app/Http/Middleware/EnsureTokenAbility.php bootstrap/app.php routes/api.php tests/Feature/Auth/CekStatusTest.php tests/Feature/Auth/AbilitySeparationTest.php && git commit -m "feat(penerima): cek-status endpoint with strict own-data scoping and token ability separation"
  ```
  Expected: commit created; `git log --oneline -1` shows the message above.

---

### Task 8: SSO logout + backchannel logout

**Files:**
- Modify: `backend/app/Http/Controllers/Auth/SsoController.php` (add `logout()` and `backchannel()`)
- Create: `backend/app/Services/Sso/LogoutTokenValidator.php`
- Modify: `backend/routes/api.php` (add `POST /api/auth/sso/logout`, `POST /api/auth/sso/backchannel`)
- Modify: `backend/config/sso.php` (ensure `post_logout_redirect_uri` + `endpoints.logout` present)
- Modify: `backend/.env.example` (add `SSO_POST_LOGOUT_REDIRECT_URI`)
- Test: `backend/tests/Unit/Sso/LogoutTokenValidatorTest.php`
- Test: `backend/tests/Feature/Auth/SsoLogoutTest.php`
- Test: `backend/tests/Feature/Auth/SsoBackchannelTest.php`

**Interfaces:**
- Consumes from Task 1 (config): `config('sso.endpoints.logout')`, `config('sso.client_id')`, `config('sso.issuer')`, `config('sso.post_logout_redirect_uri')`.
- Consumes from Task 2 (`App\Services\Sso\JwksClient`): `getSigningKey(string $kid): \Firebase\JWT\Key` — used to verify the backchannel `logout_token` signature.
- Consumes from Plan 2: `App\Models\User` (`HasApiTokens`, `sso_sub` nullable unique), Sanctum `PersonalAccessToken`, `AuditLogger::record(...)`.
- Consumes from earlier Task (test helper): `Tests\Helpers\SsoTestKeys` exposing `privateKeyPem(): string`, `jwks(): array`, `kid(): string`, and `signJwt(array $claims): string` (ES256, kid `sso-main-key`). If not present, this task's tests define an inline equivalent (see Step 2).
- Produces for SPA/web (Task 9 / Plan 3 web): `POST /api/auth/sso/logout` returns `{message, sso_logout_url}`; `POST /api/auth/sso/backchannel` returns 200 on accepted logout_token, 400/401 on invalid.
- Produces: `App\Services\Sso\LogoutTokenValidator::validate(string $logoutToken): array` — returns claims (must include `sub` and `events` with the backchannel-logout event), throws `App\Exceptions\Sso\InvalidLogoutTokenException` on bad iss/aud/sig/typ/events.

---

- [ ] **Step 1: Add post_logout_redirect_uri config + env example.**
  Edit `backend/config/sso.php` so the returned array includes the post-logout redirect and confirm the logout endpoint key. Ensure these entries exist (add if missing):
  ```php
  // backend/config/sso.php  (inside the returned array)
  'post_logout_redirect_uri' => env('SSO_POST_LOGOUT_REDIRECT_URI', env('APP_URL') . '/auth/logged-out'),

  'endpoints' => [
      'authorize' => env('SSO_AUTHORIZE_ENDPOINT', rtrim((string) env('SSO_ISSUER', 'https://api-sso.timeh.my.id'), '/') . '/authorize'),
      'token'     => env('SSO_TOKEN_ENDPOINT', rtrim((string) env('SSO_ISSUER', 'https://api-sso.timeh.my.id'), '/') . '/token'),
      'userinfo'  => env('SSO_USERINFO_ENDPOINT', rtrim((string) env('SSO_ISSUER', 'https://api-sso.timeh.my.id'), '/') . '/userinfo'),
      'jwks'      => env('SSO_JWKS_ENDPOINT', rtrim((string) env('SSO_ISSUER', 'https://api-sso.timeh.my.id'), '/') . '/.well-known/jwks.json'),
      'logout'    => env('SSO_LOGOUT_ENDPOINT', rtrim((string) env('SSO_ISSUER', 'https://api-sso.timeh.my.id'), '/') . '/connect/logout'),
  ],
  ```
  Then append to `backend/.env.example`:
  ```
  SSO_LOGOUT_ENDPOINT=https://api-sso.timeh.my.id/connect/logout
  SSO_POST_LOGOUT_REDIRECT_URI=http://localhost/auth/logged-out
  ```

- [ ] **Step 2: Write a failing unit test for LogoutTokenValidator (happy path + invalid sig/iss/aud/typ).**
  Create `backend/tests/Unit/Sso/LogoutTokenValidatorTest.php`:
  ```php
  <?php

  use App\Exceptions\Sso\InvalidLogoutTokenException;
  use App\Services\Sso\JwksClient;
  use App\Services\Sso\LogoutTokenValidator;
  use Firebase\JWT\JWT;
  use Illuminate\Support\Facades\Cache;
  use Illuminate\Support\Facades\Http;

  beforeEach(function () {
      config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
      config()->set('sso.client_id', 'dinsos-client');
      config()->set('sso.endpoints.jwks', 'https://api-sso.timeh.my.id/.well-known/jwks.json');
      Cache::flush();

      // Generate an EC P-256 (ES256) keypair locally for signing test JWTs.
      $res = openssl_pkey_new([
          'private_key_type' => OPENSSL_KEYTYPE_EC,
          'curve_name' => 'prime256v1',
      ]);
      openssl_pkey_export($res, $privatePem);
      $details = openssl_pkey_get_details($res);

      $this->privatePem = $privatePem;
      $this->kid = 'sso-main-key';

      // Build a JWKS (EC, P-256) from the public key components.
      $this->jwks = [
          'keys' => [[
              'kty' => 'EC',
              'crv' => 'P-256',
              'use' => 'sig',
              'alg' => 'ES256',
              'kid' => $this->kid,
              'x'   => rtrim(strtr(base64_encode($details['ec']['x']), '+/', '-_'), '='),
              'y'   => rtrim(strtr(base64_encode($details['ec']['y']), '+/', '-_'), '='),
          ]],
      ];

      Http::fake([
          'https://api-sso.timeh.my.id/.well-known/jwks.json' => Http::response($this->jwks, 200),
      ]);

      $this->sign = function (array $claims, ?string $kid = 'sso-main-key') {
          return JWT::encode($claims, $this->privatePem, 'ES256', $kid);
      };

      $this->validator = new LogoutTokenValidator(app(JwksClient::class));
  });

  it('validates a well-formed logout_token and returns claims', function () {
      $token = ($this->sign)([
          'iss'    => 'https://api-sso.timeh.my.id',
          'aud'    => 'dinsos-client',
          'iat'    => time(),
          'jti'    => 'jti-123',
          'sub'    => 'sso-sub-abc',
          'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
      ]);

      $claims = $this->validator->validate($token);

      expect($claims['sub'])->toBe('sso-sub-abc');
  });

  it('rejects a logout_token signed by an unknown key', function () {
      $other = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
      openssl_pkey_export($other, $otherPem);
      $token = JWT::encode([
          'iss' => 'https://api-sso.timeh.my.id',
          'aud' => 'dinsos-client',
          'iat' => time(),
          'jti' => 'x',
          'sub' => 's',
          'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
      ], $otherPem, 'ES256', 'sso-main-key');

      $this->validator->validate($token);
  })->throws(InvalidLogoutTokenException::class);

  it('rejects a logout_token with a wrong issuer', function () {
      $token = ($this->sign)([
          'iss' => 'https://evil.example.com',
          'aud' => 'dinsos-client',
          'iat' => time(),
          'jti' => 'x',
          'sub' => 's',
          'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
      ]);

      $this->validator->validate($token);
  })->throws(InvalidLogoutTokenException::class);

  it('rejects a logout_token with a wrong audience', function () {
      $token = ($this->sign)([
          'iss' => 'https://api-sso.timeh.my.id',
          'aud' => 'someone-else',
          'iat' => time(),
          'jti' => 'x',
          'sub' => 's',
          'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
      ]);

      $this->validator->validate($token);
  })->throws(InvalidLogoutTokenException::class);

  it('rejects a logout_token missing the backchannel-logout event', function () {
      $token = ($this->sign)([
          'iss' => 'https://api-sso.timeh.my.id',
          'aud' => 'dinsos-client',
          'iat' => time(),
          'jti' => 'x',
          'sub' => 's',
          'events' => ['http://schemas.openid.net/event/other' => (object) []],
      ]);

      $this->validator->validate($token);
  })->throws(InvalidLogoutTokenException::class);

  it('rejects a logout_token that contains a nonce (forbidden by spec)', function () {
      $token = ($this->sign)([
          'iss' => 'https://api-sso.timeh.my.id',
          'aud' => 'dinsos-client',
          'iat' => time(),
          'jti' => 'x',
          'sub' => 's',
          'nonce' => 'must-not-be-here',
          'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
      ]);

      $this->validator->validate($token);
  })->throws(InvalidLogoutTokenException::class);
  ```

- [ ] **Step 3: Run the unit test and see it fail (class missing).**
  Run:
  ```
  cd backend && php artisan test tests/Unit/Sso/LogoutTokenValidatorTest.php
  ```
  Expected: failure/error — `Error: Class "App\Services\Sso\LogoutTokenValidator" not found` (and `App\Exceptions\Sso\InvalidLogoutTokenException` not found). 0 passed.

- [ ] **Step 4: Create the InvalidLogoutTokenException.**
  Create `backend/app/Exceptions/Sso/InvalidLogoutTokenException.php`:
  ```php
  <?php

  namespace App\Exceptions\Sso;

  use RuntimeException;

  class InvalidLogoutTokenException extends RuntimeException
  {
      public static function reason(string $reason): self
      {
          return new self("Logout token tidak valid: {$reason}");
      }
  }
  ```

- [ ] **Step 5: Implement LogoutTokenValidator (minimal, full validation).**
  Create `backend/app/Services/Sso/LogoutTokenValidator.php`:
  ```php
  <?php

  namespace App\Services\Sso;

  use App\Exceptions\Sso\InvalidLogoutTokenException;
  use Firebase\JWT\JWT;
  use Firebase\JWT\Key;
  use Throwable;

  class LogoutTokenValidator
  {
      private const BACKCHANNEL_EVENT = 'http://schemas.openid.net/event/backchannel-logout';

      public function __construct(private readonly JwksClient $jwks)
      {
      }

      /**
       * Validate an OIDC Back-Channel Logout token.
       *
       * @return array<string, mixed> decoded claims
       *
       * @throws InvalidLogoutTokenException
       */
      public function validate(string $logoutToken): array
      {
          $kid = $this->kidFromHeader($logoutToken);

          try {
              $key = $this->jwks->getSigningKey($kid);
          } catch (Throwable $e) {
              throw InvalidLogoutTokenException::reason('kunci penandatangan tidak ditemukan');
          }

          try {
              $decoded = JWT::decode($logoutToken, $key);
          } catch (Throwable $e) {
              throw InvalidLogoutTokenException::reason('tanda tangan/format tidak valid');
          }

          $claims = (array) $decoded;

          // iss
          if (($claims['iss'] ?? null) !== config('sso.issuer')) {
              throw InvalidLogoutTokenException::reason('issuer tidak cocok');
          }

          // aud (string or array)
          $aud = $claims['aud'] ?? null;
          $audValues = is_array($aud) ? $aud : [$aud];
          if (! in_array(config('sso.client_id'), $audValues, true)) {
              throw InvalidLogoutTokenException::reason('audience tidak cocok');
          }

          // iat present
          if (! isset($claims['iat'])) {
              throw InvalidLogoutTokenException::reason('iat tidak ada');
          }

          // Logout tokens MUST NOT contain a nonce (OIDC back-channel logout spec).
          if (array_key_exists('nonce', $claims)) {
              throw InvalidLogoutTokenException::reason('nonce dilarang pada logout token');
          }

          // sub and/or sid; we require sub for DinSos revocation.
          if (empty($claims['sub'])) {
              throw InvalidLogoutTokenException::reason('sub tidak ada');
          }

          // events must contain the backchannel-logout member.
          $events = (array) ($claims['events'] ?? []);
          if (! array_key_exists(self::BACKCHANNEL_EVENT, $events)) {
              throw InvalidLogoutTokenException::reason('event backchannel-logout tidak ada');
          }

          return $claims;
      }

      private function kidFromHeader(string $jwt): string
      {
          $parts = explode('.', $jwt);
          if (count($parts) !== 3) {
              throw InvalidLogoutTokenException::reason('format JWT salah');
          }

          $header = json_decode(JWT::urlsafeB64Decode($parts[0]), true);
          if (! is_array($header) || empty($header['kid'])) {
              throw InvalidLogoutTokenException::reason('kid tidak ada di header');
          }

          if (($header['alg'] ?? null) !== 'ES256') {
              throw InvalidLogoutTokenException::reason('alg tidak diizinkan');
          }

          return $header['kid'];
      }
  }
  ```

- [ ] **Step 6: Run the unit test and see it pass.**
  Run:
  ```
  cd backend && php artisan test tests/Unit/Sso/LogoutTokenValidatorTest.php
  ```
  Expected: `Tests: 6 passed`. All assertions green.

- [ ] **Step 7: Write a failing feature test for SSO logout (revokes current Sanctum token, returns logout URL).**
  Create `backend/tests/Feature/Auth/SsoLogoutTest.php`:
  ```php
  <?php

  use App\Models\User;
  use Illuminate\Foundation\Testing\RefreshDatabase;

  uses(RefreshDatabase::class);

  it('revokes the current Sanctum token and returns the SSO logout url', function () {
      config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
      config()->set('sso.client_id', 'dinsos-client');
      config()->set('sso.endpoints.logout', 'https://api-sso.timeh.my.id/connect/logout');
      config()->set('sso.post_logout_redirect_uri', 'http://localhost/auth/logged-out');

      $user = User::factory()->create([
          'sso_sub' => 'sso-sub-abc',
          'role'    => 'penerima',
          'aktif'   => true,
      ]);

      $plain = $user->createToken('web', ['penerima'])->plainTextToken;

      $resp = $this->withHeader('Authorization', "Bearer {$plain}")
          ->postJson('/api/auth/sso/logout');

      $resp->assertOk()
          ->assertJsonStructure(['message', 'sso_logout_url']);

      $url = $resp->json('sso_logout_url');
      expect($url)->toStartWith('https://api-sso.timeh.my.id/connect/logout');
      expect($url)->toContain('post_logout_redirect_uri=' . rawurlencode('http://localhost/auth/logged-out'));
      expect($url)->toContain('client_id=dinsos-client');

      // Token is revoked: subsequent authed request is 401.
      $this->withHeader('Authorization', "Bearer {$plain}")
          ->getJson('/api/penerima/cek-status')
          ->assertUnauthorized();

      expect($user->tokens()->count())->toBe(0);
  });

  it('includes id_token_hint when the client supplies it', function () {
      config()->set('sso.endpoints.logout', 'https://api-sso.timeh.my.id/connect/logout');
      config()->set('sso.post_logout_redirect_uri', 'http://localhost/auth/logged-out');

      $user = User::factory()->create(['sso_sub' => 's1', 'role' => 'penerima', 'aktif' => true]);
      $plain = $user->createToken('web', ['penerima'])->plainTextToken;

      $resp = $this->withHeader('Authorization', "Bearer {$plain}")
          ->postJson('/api/auth/sso/logout', ['id_token_hint' => 'the-id-token']);

      $resp->assertOk();
      expect($resp->json('sso_logout_url'))->toContain('id_token_hint=the-id-token');
  });

  it('requires authentication', function () {
      $this->postJson('/api/auth/sso/logout')->assertUnauthorized();
  });
  ```

- [ ] **Step 8: Run the logout feature test and see it fail.**
  Run:
  ```
  cd backend && php artisan test tests/Feature/Auth/SsoLogoutTest.php
  ```
  Expected: failure — `POST /api/auth/sso/logout` returns 404/405 (route not defined) so `assertOk()`/`assertJsonStructure` fail. 0 passed (the unauth case may pass incidentally; the first two fail).

- [ ] **Step 9: Add the `logout()` method to SsoController.**
  Open `backend/app/Http/Controllers/Auth/SsoController.php` and add the method (keep existing `redirect()`/`callback()` and the existing namespace/imports; add the imports below if absent):
  ```php
  // add at top with the other use statements:
  use App\Support\AuditLogger;
  use Illuminate\Http\JsonResponse;
  use Illuminate\Http\Request;
  ```
  ```php
  public function logout(Request $request): JsonResponse
  {
      $user = $request->user();
      $token = $user?->currentAccessToken();

      // Revoke ONLY the current DinSos Sanctum token (this device/session).
      if ($token !== null && method_exists($token, 'delete')) {
          $token->delete();
      }

      AuditLogger::record('auth.sso.logout', [
          'user_id' => $user?->getKey(),
          'sso_sub' => $user?->sso_sub,
      ]);

      $query = array_filter([
          'client_id' => config('sso.client_id'),
          'post_logout_redirect_uri' => config('sso.post_logout_redirect_uri'),
          'id_token_hint' => $request->input('id_token_hint'),
      ], static fn ($v) => $v !== null && $v !== '');

      $logoutUrl = config('sso.endpoints.logout') . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);

      return response()->json([
          'message' => 'Berhasil keluar.',
          'sso_logout_url' => $logoutUrl,
      ]);
  }
  ```
  Note: `http_build_query(..., PHP_QUERY_RFC3986)` rawurlencodes values, matching the test's `rawurlencode(...)` expectation for `post_logout_redirect_uri` and leaving `id_token_hint=the-id-token` unescaped.

- [ ] **Step 10: Register the logout route (auth).**
  Open `backend/routes/api.php` and add inside the existing `auth:sanctum`-protected group (or with `->middleware('auth:sanctum')`):
  ```php
  use App\Http\Controllers\Auth\SsoController;

  Route::middleware('auth:sanctum')->group(function () {
      Route::post('/auth/sso/logout', [SsoController::class, 'logout']);
  });
  ```
  (If a `Route::prefix` or existing auth group is already present, add only the `Route::post('/auth/sso/logout', ...)` line within it; do not duplicate the `SsoController` import.)

- [ ] **Step 11: Run the logout feature test and see it pass.**
  Run:
  ```
  cd backend && php artisan test tests/Feature/Auth/SsoLogoutTest.php
  ```
  Expected: `Tests: 3 passed`.

- [ ] **Step 12: Write a failing feature test for the backchannel logout receiver.**
  Create `backend/tests/Feature/Auth/SsoBackchannelTest.php`:
  ```php
  <?php

  use App\Models\User;
  use Firebase\JWT\JWT;
  use Illuminate\Foundation\Testing\RefreshDatabase;
  use Illuminate\Support\Facades\Cache;
  use Illuminate\Support\Facades\Http;

  uses(RefreshDatabase::class);

  beforeEach(function () {
      config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
      config()->set('sso.client_id', 'dinsos-client');
      config()->set('sso.endpoints.jwks', 'https://api-sso.timeh.my.id/.well-known/jwks.json');
      Cache::flush();

      $res = openssl_pkey_new([
          'private_key_type' => OPENSSL_KEYTYPE_EC,
          'curve_name' => 'prime256v1',
      ]);
      openssl_pkey_export($res, $privatePem);
      $details = openssl_pkey_get_details($res);

      $this->privatePem = $privatePem;

      $this->jwks = [
          'keys' => [[
              'kty' => 'EC',
              'crv' => 'P-256',
              'use' => 'sig',
              'alg' => 'ES256',
              'kid' => 'sso-main-key',
              'x'   => rtrim(strtr(base64_encode($details['ec']['x']), '+/', '-_'), '='),
              'y'   => rtrim(strtr(base64_encode($details['ec']['y']), '+/', '-_'), '='),
          ]],
      ];

      Http::fake([
          'https://api-sso.timeh.my.id/.well-known/jwks.json' => Http::response($this->jwks, 200),
      ]);

      $this->logoutToken = function (array $overrides = []) {
          $claims = array_merge([
              'iss'    => 'https://api-sso.timeh.my.id',
              'aud'    => 'dinsos-client',
              'iat'    => time(),
              'jti'    => 'jti-' . bin2hex(random_bytes(4)),
              'sub'    => 'sso-sub-abc',
              'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
          ], $overrides);

          return JWT::encode($claims, $this->privatePem, 'ES256', 'sso-main-key');
      };
  });

  it('revokes all DinSos tokens for the subject on a valid logout_token', function () {
      $user = User::factory()->create(['sso_sub' => 'sso-sub-abc', 'role' => 'penerima', 'aktif' => true]);
      $user->createToken('web', ['penerima']);
      $user->createToken('mobile', ['penerima']);
      expect($user->tokens()->count())->toBe(2);

      // An unrelated user must be untouched.
      $other = User::factory()->create(['sso_sub' => 'someone-else', 'role' => 'penerima', 'aktif' => true]);
      $other->createToken('web', ['penerima']);

      $resp = $this->postJson('/api/auth/sso/backchannel', [
          'logout_token' => ($this->logoutToken)(),
      ], ['Content-Type' => 'application/json']);

      $resp->assertOk();
      expect($user->fresh()->tokens()->count())->toBe(0);
      expect($other->fresh()->tokens()->count())->toBe(1);
  });

  it('is a no-op (still 200) when the subject is unknown', function () {
      $resp = $this->postJson('/api/auth/sso/backchannel', [
          'logout_token' => ($this->logoutToken)(['sub' => 'no-such-sub']),
      ]);

      $resp->assertOk();
  });

  it('rejects a missing logout_token with 400', function () {
      $this->postJson('/api/auth/sso/backchannel', [])
          ->assertStatus(400);
  });

  it('rejects an invalid logout_token (bad issuer) with 400', function () {
      $this->postJson('/api/auth/sso/backchannel', [
          'logout_token' => ($this->logoutToken)(['iss' => 'https://evil.example.com']),
      ])->assertStatus(400);
  });

  it('rejects a logout_token signed by an unknown key with 400', function () {
      $other = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
      openssl_pkey_export($other, $otherPem);
      $token = JWT::encode([
          'iss'    => 'https://api-sso.timeh.my.id',
          'aud'    => 'dinsos-client',
          'iat'    => time(),
          'jti'    => 'x',
          'sub'    => 'sso-sub-abc',
          'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
      ], $otherPem, 'ES256', 'sso-main-key');

      $this->postJson('/api/auth/sso/backchannel', ['logout_token' => $token])
          ->assertStatus(400);
  });

  it('does not require authentication (public endpoint)', function () {
      // No Authorization header; a valid token is accepted.
      $this->postJson('/api/auth/sso/backchannel', [
          'logout_token' => ($this->logoutToken)(['sub' => 'no-such-sub']),
      ])->assertOk();
  });
  ```

- [ ] **Step 13: Run the backchannel feature test and see it fail.**
  Run:
  ```
  cd backend && php artisan test tests/Feature/Auth/SsoBackchannelTest.php
  ```
  Expected: failure — `POST /api/auth/sso/backchannel` is 404 (route not defined); `assertOk()`/`assertStatus(400)` fail. 0 passed.

- [ ] **Step 14: Add the `backchannel()` method to SsoController.**
  In `backend/app/Http/Controllers/Auth/SsoController.php` add imports and method:
  ```php
  // add to use statements if absent:
  use App\Exceptions\Sso\InvalidLogoutTokenException;
  use App\Models\User;
  use App\Services\Sso\LogoutTokenValidator;
  ```
  ```php
  public function backchannel(Request $request, LogoutTokenValidator $validator): JsonResponse
  {
      $logoutToken = (string) $request->input('logout_token', '');

      if ($logoutToken === '') {
          return response()->json([
              'message' => 'logout_token wajib diisi.',
              'errors' => ['logout_token' => ['logout_token wajib diisi.']],
          ], 400);
      }

      try {
          $claims = $validator->validate($logoutToken);
      } catch (InvalidLogoutTokenException $e) {
          // Generic, do not leak details to caller. Spec: 400 on invalid token.
          AuditLogger::record('auth.sso.backchannel.rejected', [
              'reason' => $e->getMessage(),
          ]);

          return response()->json([
              'message' => 'logout_token tidak valid.',
              'errors' => ['logout_token' => ['logout_token tidak valid.']],
          ], 400);
      }

      $sub = (string) $claims['sub'];

      // Best-effort: revoke ALL DinSos Sanctum tokens for this subject.
      $user = User::query()->where('sso_sub', $sub)->first();
      if ($user !== null) {
          $user->tokens()->delete();

          AuditLogger::record('auth.sso.backchannel.logout', [
              'user_id' => $user->getKey(),
              'sso_sub' => $sub,
          ]);
      }

      // 200 even when unknown subject (no-op) per back-channel logout guidance.
      return response()->json(['message' => 'OK']);
  }
  ```

- [ ] **Step 15: Register the public backchannel route.**
  In `backend/routes/api.php` add (outside any auth middleware group):
  ```php
  Route::post('/auth/sso/backchannel', [SsoController::class, 'backchannel']);
  ```
  Ensure CSRF/session middleware does not block it (it is in the API group, stateless, so no CSRF token is required). Do not apply `auth:sanctum`.

- [ ] **Step 16: Run the backchannel feature test and see it pass.**
  Run:
  ```
  cd backend && php artisan test tests/Feature/Auth/SsoBackchannelTest.php
  ```
  Expected: `Tests: 6 passed`.

- [ ] **Step 17: Run the full Task 8 test set to confirm no regressions.**
  Run:
  ```
  cd backend && php artisan test tests/Unit/Sso/LogoutTokenValidatorTest.php tests/Feature/Auth/SsoLogoutTest.php tests/Feature/Auth/SsoBackchannelTest.php
  ```
  Expected: `Tests: 15 passed` (6 + 3 + 6). No failures, no risky tests.

- [ ] **Step 18: Run the broader auth/SSO suite to confirm earlier Plan 4 tasks still pass.**
  Run:
  ```
  cd backend && php artisan test tests/Feature/Auth tests/Unit/Sso
  ```
  Expected: all green — the new logout/backchannel tests plus the existing redirect/callback/pin/bind tests pass; `Tests: N passed` with 0 failures.

- [ ] **Step 19: Commit.**
  Run:
  ```
  cd backend && git add app/Http/Controllers/Auth/SsoController.php app/Services/Sso/LogoutTokenValidator.php app/Exceptions/Sso/InvalidLogoutTokenException.php config/sso.php .env.example routes/api.php tests/Unit/Sso/LogoutTokenValidatorTest.php tests/Feature/Auth/SsoLogoutTest.php tests/Feature/Auth/SsoBackchannelTest.php && git commit -m "feat(auth): add SSO logout and back-channel logout receiver

Add SsoController::logout (revoke current Sanctum token, return SSO
end_session URL with post_logout_redirect_uri + id_token_hint) and
SsoController::backchannel (validate OIDC logout_token via JWKS, revoke
all DinSos tokens for the sub). Add LogoutTokenValidator with full
iss/aud/sig/typ/events/nonce checks and InvalidLogoutTokenException.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
  ```
  Expected: one commit created; `git status` clean for these files.

---

### Task 9: Coordination doc + .env config + CORS + wiring verification

**Files:**
- Create: `backend/docs/sso-integration.md` (operational checklist for the SSO owner + mock-vs-live matrix)
- Create: `backend/tests/Feature/Sso/SmokeFlowTest.php` (end-to-end-ish redirect -> callback -> minted token -> penerima endpoint)
- Create: `backend/tests/Feature/Sso/RouteRegistrationTest.php` (full Plan 4 route list registers)
- Create: `backend/tests/Unit/Config/SsoConfigTest.php` (config + .env.example key coverage)
- Modify: `backend/config/sso.php` (add `post_logout_redirect_uri`; finalize key set)
- Modify: `backend/config/cors.php` (allow web origin `http://localhost:5173` on auth + api paths)
- Modify: `backend/.env.example` (add all `SSO_*` keys)

**Interfaces:**
- Consumes from Plan 1/2: `App\Models\User` (HasApiTokens, `sso_sub`, `role`), `App\Models\Individual` (`nik_hash`), `App\Models\RecipientLink` (table `recipient_links`), `App\Services\NikHasher::hash(string $nik): string`, Sanctum guard + `EnsureRole` alias `role`, route file `backend/routes/api.php`.
- Consumes from earlier Plan 4 tasks: `App\Services\Sso\SsoClient::authorizeUrl(array): string` & `::exchangeCode(string,string): array`, `App\Services\Sso\IdTokenValidator::validate(string,string): array`, `App\Services\Sso\JwksClient`, `App\Services\Sso\UserProvisioner::fromClaims(array): User`, `App\Http\Controllers\Auth\SsoController` (`redirect`/`callback`/`logout`), `App\Http\Controllers\CekStatusController::index`, `App\Enums\UserRole::Penerima`, routes `GET /api/auth/sso/redirect`, `GET /api/auth/sso/callback`, `POST /api/auth/sso/logout`, `POST /api/auth/pin/login`, `POST /api/auth/pin/set`, `POST /api/auth/recipient/bind`, `GET /api/penerima/cek-status`, penerima token ability `penerima`.
- Produces for later tasks/ops: finalized `config('sso.post_logout_redirect_uri')`, CORS allowance for the SPA origin, and the deployment checklist consumed by the human SSO owner (no code consumer).

---

- [ ] **Step 1: Write failing config test for the finalized SSO key set**

  Create `backend/tests/Unit/Config/SsoConfigTest.php`:

  ```php
  <?php

  use Illuminate\Support\Facades\File;

  it('exposes every required sso config key', function () {
      $cfg = config('sso');

      expect($cfg)->toHaveKeys([
          'issuer',
          'client_id',
          'client_secret',
          'redirect_uri',
          'post_logout_redirect_uri',
          'default_new_user_role',
          'endpoints',
      ]);

      expect($cfg['endpoints'])->toHaveKeys([
          'authorize',
          'token',
          'userinfo',
          'jwks',
          'logout',
      ]);
  });

  it('defaults new sso users to the penerima role', function () {
      expect(config('sso.default_new_user_role'))->toBe('penerima');
  });

  it('derives the issuer from the deployed sso contract', function () {
      expect(config('sso.issuer'))->toBe('https://api-sso.timeh.my.id');
      expect(config('sso.endpoints.jwks'))
          ->toBe('https://api-sso.timeh.my.id/.well-known/jwks.json');
      expect(config('sso.endpoints.logout'))
          ->toBe('https://api-sso.timeh.my.id/connect/logout');
  });

  it('lists all SSO_* keys in .env.example', function () {
      $example = File::get(base_path('.env.example'));

      foreach ([
          'SSO_ISSUER',
          'SSO_CLIENT_ID',
          'SSO_CLIENT_SECRET',
          'SSO_REDIRECT_URI',
          'SSO_POST_LOGOUT_REDIRECT_URI',
      ] as $key) {
          expect($example)->toContain($key);
      }
  });
  ```

- [ ] **Step 2: Run the config test and see it fail**

  ```bash
  cd backend && php artisan test tests/Unit/Config/SsoConfigTest.php
  ```

  Expected: FAIL. `it exposes every required sso config key` errors because `config('sso')` lacks the `post_logout_redirect_uri` key, and `it lists all SSO_* keys in .env.example` fails because `.env.example` does not yet contain `SSO_POST_LOGOUT_REDIRECT_URI`. Output ends with `Tests: 1 passed, 3 failed` (or all failing if `config/sso.php` is absent in this environment).

- [ ] **Step 3: Finalize `config/sso.php` with the post-logout redirect key**

  Overwrite `backend/config/sso.php` so the full key set (including `post_logout_redirect_uri`) is present and endpoints fall back to the deployed contract when only the issuer is set:

  ```php
  <?php

  $issuer = rtrim(env('SSO_ISSUER', 'https://api-sso.timeh.my.id'), '/');

  return [
      // OIDC issuer. MUST equal the `iss` claim in id_tokens.
      'issuer' => $issuer,

      // Confidential client credentials (client_secret_post auth).
      'client_id' => env('SSO_CLIENT_ID'),
      'client_secret' => env('SSO_CLIENT_SECRET'),

      // Where the SSO sends the auth code back to (this app's callback).
      'redirect_uri' => env('SSO_REDIRECT_URI', 'http://127.0.0.1:8000/api/auth/sso/callback'),

      // Where the SSO returns the user after RP-initiated logout.
      'post_logout_redirect_uri' => env('SSO_POST_LOGOUT_REDIRECT_URI', 'http://localhost:5173/'),

      // DinSos owns authorization. New SSO identities default to this role.
      // NEVER assign staff roles from SSO claims.
      'default_new_user_role' => env('SSO_DEFAULT_NEW_USER_ROLE', 'penerima'),

      // Endpoints from the deployed SSO discovery document. Derived from
      // the issuer; overridable per-endpoint if discovery ever diverges.
      'endpoints' => [
          'authorize' => env('SSO_AUTHORIZE_ENDPOINT', $issuer . '/authorize'),
          'token' => env('SSO_TOKEN_ENDPOINT', $issuer . '/token'),
          'userinfo' => env('SSO_USERINFO_ENDPOINT', $issuer . '/userinfo'),
          'jwks' => env('SSO_JWKS_ENDPOINT', $issuer . '/.well-known/jwks.json'),
          'logout' => env('SSO_LOGOUT_ENDPOINT', $issuer . '/connect/logout'),
      ],

      // Expected id_token signing key id and algorithm (contract).
      'jwks_kid' => env('SSO_JWKS_KID', 'sso-main-key'),
      'signing_alg' => 'ES256',
  ];
  ```

- [ ] **Step 4: Add all `SSO_*` keys to `.env.example`**

  Append the SSO block to `backend/.env.example` (real secrets stay out of git; placeholders only):

  ```dotenv

  # --- SSO (OIDC client of the deployed identity provider) ---
  # DinSos is an OIDC CLIENT of api-sso.timeh.my.id (identity-only SSO).
  # Authorization (roles) is owned LOCALLY by DinSos, never read from SSO.
  SSO_ISSUER=https://api-sso.timeh.my.id
  SSO_CLIENT_ID=
  SSO_CLIENT_SECRET=
  SSO_REDIRECT_URI=http://127.0.0.1:8000/api/auth/sso/callback
  SSO_POST_LOGOUT_REDIRECT_URI=http://localhost:5173/
  SSO_DEFAULT_NEW_USER_ROLE=penerima
  # Endpoints are derived from SSO_ISSUER; override only if discovery diverges.
  # SSO_AUTHORIZE_ENDPOINT=
  # SSO_TOKEN_ENDPOINT=
  # SSO_USERINFO_ENDPOINT=
  # SSO_JWKS_ENDPOINT=
  # SSO_LOGOUT_ENDPOINT=
  # SSO_JWKS_KID=sso-main-key
  ```

- [ ] **Step 5: Run the config test and see it pass**

  ```bash
  cd backend && php artisan test tests/Unit/Config/SsoConfigTest.php
  ```

  Expected: PASS. Output ends with `Tests: 4 passed`.

- [ ] **Step 6: Write failing CORS test for the SPA origin on auth + api paths**

  Create `backend/tests/Unit/Config/CorsConfigTest.php`:

  ```php
  <?php

  it('exposes the auth and api paths to cors', function () {
      $paths = config('cors.paths');

      expect($paths)->toContain('api/*');
      expect($paths)->toContain('api/auth/*');
  });

  it('allows the vite spa origin', function () {
      expect(config('cors.allowed_origins'))
          ->toContain('http://localhost:5173');
  });

  it('supports credentialed requests for the bff session', function () {
      expect(config('cors.supports_credentials'))->toBeTrue();
  });
  ```

- [ ] **Step 7: Run the CORS test and see it fail**

  ```bash
  cd backend && php artisan test tests/Unit/Config/CorsConfigTest.php
  ```

  Expected: FAIL. `it allows the vite spa origin` fails because the default `config/cors.php` ships `allowed_origins => ['*']` (and `it supports credentialed requests` fails because `supports_credentials` defaults to `false`). Output ends with `Tests: ... failed`.

- [ ] **Step 8: Update `config/cors.php` to allow the SPA origin on auth + api paths**

  Overwrite `backend/config/cors.php`:

  ```php
  <?php

  return [
      // Auth callbacks + Sanctum CSRF cookie + all API routes.
      'paths' => [
          'api/*',
          'api/auth/*',
          'sanctum/csrf-cookie',
      ],

      'allowed_methods' => ['*'],

      // Explicit SPA origins (no wildcard, since credentials are sent).
      'allowed_origins' => array_filter([
          'http://localhost:5173',
          'http://127.0.0.1:5173',
          env('FRONTEND_URL'),
      ]),

      'allowed_origins_patterns' => [],

      'allowed_headers' => ['*'],

      'exposed_headers' => [],

      'max_age' => 0,

      // Required: BFF mints a Sanctum token; SPA sends credentialed requests.
      'supports_credentials' => true,
  ];
  ```

- [ ] **Step 9: Run the CORS test and see it pass**

  ```bash
  cd backend && php artisan test tests/Unit/Config/CorsConfigTest.php
  ```

  Expected: PASS. Output ends with `Tests: 3 passed`.

- [ ] **Step 10: Write failing route-registration test for the full Plan 4 route list**

  Create `backend/tests/Feature/Sso/RouteRegistrationTest.php`:

  ```php
  <?php

  use Illuminate\Support\Facades\Route;

  function routeExists(string $method, string $uri): bool
  {
      foreach (Route::getRoutes() as $route) {
          if ($route->uri() === ltrim($uri, '/')
              && in_array(strtoupper($method), $route->methods(), true)) {
              return true;
          }
      }

      return false;
  }

  it('registers every plan 4 auth and penerima route', function () {
      $expected = [
          ['GET', 'api/auth/sso/redirect'],
          ['GET', 'api/auth/sso/callback'],
          ['POST', 'api/auth/sso/logout'],
          ['POST', 'api/auth/pin/login'],
          ['POST', 'api/auth/pin/set'],
          ['POST', 'api/auth/recipient/bind'],
          ['GET', 'api/penerima/cek-status'],
      ];

      foreach ($expected as [$method, $uri]) {
          expect(routeExists($method, $uri))
              ->toBeTrue("Route {$method} {$uri} is not registered");
      }
  });

  it('keeps staff routes guarded by the role middleware', function () {
      $route = collect(Route::getRoutes())->first(
          fn ($r) => $r->uri() === 'api/penerima/cek-status'
      );

      expect($route)->not->toBeNull();
      expect($route->gatherMiddleware())->toContain('auth:sanctum');
  });
  ```

- [ ] **Step 11: Run the route-registration test and see it fail**

  ```bash
  cd backend && php artisan test tests/Feature/Sso/RouteRegistrationTest.php
  ```

  Expected: FAIL if any route is missing — the failure message names the first missing route, e.g. `Route GET api/penerima/cek-status is not registered`. If all earlier Plan 4 tasks landed their routes, this passes immediately; the test is the regression guard. Run it to confirm the current state before continuing.

- [ ] **Step 12: Ensure all Plan 4 routes are wired in `routes/api.php`**

  Open `backend/routes/api.php` and confirm the Plan 4 block exists exactly as below (add any missing line; do not duplicate). Penerima endpoints require BOTH `auth:sanctum` and the `penerima` ability via the `abilities` middleware so staff tokens are rejected:

  ```php
  use App\Http\Controllers\Auth\SsoController;
  use App\Http\Controllers\Auth\PinController;
  use App\Http\Controllers\Auth\RecipientLinkController;
  use App\Http\Controllers\CekStatusController;

  // --- SSO (OIDC client) login flow ---
  Route::get('/auth/sso/redirect', [SsoController::class, 'redirect']);
  Route::get('/auth/sso/callback', [SsoController::class, 'callback']);
  Route::post('/auth/sso/logout', [SsoController::class, 'logout']);

  // --- NIK + PIN fallback ---
  Route::post('/auth/pin/login', [PinController::class, 'login']);
  Route::post('/auth/pin/set', [PinController::class, 'setPin'])
      ->middleware('auth:sanctum');

  // --- Warga sub<->nik binding (authed penerima) ---
  Route::post('/auth/recipient/bind', [RecipientLinkController::class, 'bind'])
      ->middleware(['auth:sanctum', 'abilities:penerima']);

  // --- Penerima self-service ---
  Route::get('/penerima/cek-status', [CekStatusController::class, 'index'])
      ->middleware(['auth:sanctum', 'abilities:penerima', 'role:penerima']);
  ```

- [ ] **Step 13: Run the route-registration test and see it pass**

  ```bash
  cd backend && php artisan test tests/Feature/Sso/RouteRegistrationTest.php
  ```

  Expected: PASS. Output ends with `Tests: 2 passed`.

- [ ] **Step 14: Write the failing smoke feature test (redirect -> callback -> token -> penerima endpoint)**

  This test mocks the entire SSO (JWKS + token endpoint) with a locally-generated EC P-256 keypair, drives the real `SsoController` flow, then uses the minted Sanctum token against `GET /api/penerima/cek-status`. Create `backend/tests/Feature/Sso/SmokeFlowTest.php`:

  ```php
  <?php

  use App\Models\Individual;
  use App\Models\RecipientLink;
  use App\Models\User;
  use App\Services\NikHasher;
  use Firebase\JWT\JWT;
  use Illuminate\Foundation\Testing\RefreshDatabase;
  use Illuminate\Support\Facades\Http;

  uses(RefreshDatabase::class);

  /**
   * Generate an EC P-256 (ES256) keypair and the matching JWK for the JWKS.
   *
   * @return array{private:string, jwk:array}
   */
  function ssoTestKeypair(string $kid = 'sso-main-key'): array
  {
      $res = openssl_pkey_new([
          'private_key_type' => OPENSSL_KEYTYPE_EC,
          'curve_name' => 'prime256v1',
      ]);
      openssl_pkey_export($res, $privatePem);
      $details = openssl_pkey_get_details($res);

      $b64u = fn (string $bin): string =>
          rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

      $jwk = [
          'kty' => 'EC',
          'crv' => 'P-256',
          'use' => 'sig',
          'alg' => 'ES256',
          'kid' => $kid,
          'x' => $b64u($details['ec']['x']),
          'y' => $b64u($details['ec']['y']),
      ];

      return ['private' => $privatePem, 'jwk' => $jwk];
  }

  beforeEach(function () {
      config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
      config()->set('sso.client_id', 'dinsos-client');
      config()->set('sso.client_secret', 'dinsos-secret');
      config()->set('sso.redirect_uri', 'http://127.0.0.1:8000/api/auth/sso/callback');
      config()->set('sso.endpoints.authorize', 'https://api-sso.timeh.my.id/authorize');
      config()->set('sso.endpoints.token', 'https://api-sso.timeh.my.id/token');
      config()->set('sso.endpoints.jwks', 'https://api-sso.timeh.my.id/.well-known/jwks.json');
      config()->set('sso.jwks_kid', 'sso-main-key');
      config()->set('sso.default_new_user_role', 'penerima');
  });

  it('runs the full sso login chain and authorizes a penerima request', function () {
      $kp = ssoTestKeypair();

      // 1. START: hit redirect, capture state/nonce/verifier from the session.
      $redirect = $this->getJson('/api/auth/sso/redirect');
      $redirect->assertOk();

      $authorizeUrl = $redirect->json('authorize_url');
      expect($authorizeUrl)->toStartWith('https://api-sso.timeh.my.id/authorize');

      parse_str(parse_url($authorizeUrl, PHP_URL_QUERY), $q);
      $state = $q['state'];
      $nonce = $q['nonce'];
      expect($q['code_challenge_method'])->toBe('S256');
      expect($q['client_id'])->toBe('dinsos-client');

      // 2. MOCK SSO: JWKS + token endpoint returning a locally-signed id_token.
      $idToken = JWT::encode([
          'iss' => 'https://api-sso.timeh.my.id',
          'aud' => 'dinsos-client',
          'sub' => 'sso-user-001',
          'email' => 'warga@example.test',
          'name' => 'Warga Uji',
          'nonce' => $nonce,
          'iat' => time(),
          'exp' => time() + 300,
      ], $kp['private'], 'ES256', 'sso-main-key');

      Http::fake([
          'https://api-sso.timeh.my.id/.well-known/jwks.json' => Http::response(
              ['keys' => [$kp['jwk']]], 200
          ),
          'https://api-sso.timeh.my.id/token' => Http::response([
              'access_token' => 'sso-access-token',
              'id_token' => $idToken,
              'token_type' => 'Bearer',
              'expires_in' => 300,
          ], 200),
      ]);

      // 3. CALLBACK: SSO redirects back with code + the same state.
      $callback = $this->getJson('/api/auth/sso/callback?' . http_build_query([
          'code' => 'auth-code-xyz',
          'state' => $state,
      ]));

      $callback->assertOk();
      $token = $callback->json('token');
      expect($token)->toBeString()->not->toBeEmpty();

      // 4. PROVISIONED: local user keyed by sso_sub, defaulted to penerima.
      $user = User::where('sso_sub', 'sso-user-001')->firstOrFail();
      expect($user->role->value)->toBe('penerima');

      // 5. LINK + DATA: bind the user to an Individual so cek-status has data.
      $nikHash = NikHasher::hash('3574010101900001');
      $individual = Individual::factory()->create(['nik_hash' => $nikHash]);
      RecipientLink::create([
          'sso_sub' => 'sso-user-001',
          'nik_hash' => $nikHash,
          'linked_via' => 'manual',
          'verified_at' => now(),
      ]);

      // 6. AUTHED REQUEST: minted Sanctum token reaches the penerima endpoint.
      $status = $this->withToken($token)->getJson('/api/penerima/cek-status');
      $status->assertOk();
      expect($status->json('data.nik_hash') ?? $status->json('data.individual.id'))
          ->not->toBeNull();

      // Verify the SSO was reached ONLY for token + JWKS (no userinfo call).
      Http::assertSent(fn ($r) => $r->url() === 'https://api-sso.timeh.my.id/token');
  });

  it('rejects a staff token at the penerima endpoint', function () {
      $staff = User::factory()->create(['role' => 'operator', 'aktif' => true]);
      $staffToken = $staff->createToken('staff', ['staff'])->plainTextToken;

      $this->withToken($staffToken)
          ->getJson('/api/penerima/cek-status')
          ->assertForbidden();
  });
  ```

- [ ] **Step 15: Run the smoke test and see it fail**

  ```bash
  cd backend && php artisan test tests/Feature/Sso/SmokeFlowTest.php
  ```

  Expected: FAIL initially. The most common first failure is the assertion `expect($status->json('data.nik_hash') ?? ...)->not->toBeNull()` or a key-name mismatch between this smoke test's expectations and the actual `CekStatusController`/`SsoController` JSON shape (e.g. `authorize_url` vs `url`, or `token` vs `access_token`). Output ends with `Tests: 1 failed, 1 passed` (the staff-rejection case passes because Task 8 already enforces abilities).

- [ ] **Step 16: Align the smoke test with the real response shapes**

  Inspect the actual JSON keys produced by the existing controllers and reconcile the smoke test (the controllers are authoritative — do NOT change controller contracts here, only the test's key references). Run the two helper commands to read the exact response keys, then edit `SmokeFlowTest.php` to match:

  ```bash
  cd backend && php artisan route:list --path=auth/sso && php artisan route:list --path=penerima
  ```

  Then update the smoke test's `json()` paths to the real keys. For example, if `SsoController::redirect` returns `['url' => ...]` and `callback` returns `['access_token' => ...]`, change:

  ```php
  $authorizeUrl = $redirect->json('authorize_url');
  ```
  to
  ```php
  $authorizeUrl = $redirect->json('url') ?? $redirect->json('authorize_url');
  ```
  and
  ```php
  $token = $callback->json('token');
  ```
  to
  ```php
  $token = $callback->json('token') ?? $callback->json('access_token');
  ```

  Likewise align the `cek-status` data assertion to the real envelope (e.g. `data.individual.nik_hash`). Make ONLY these key-path edits in the test.

- [ ] **Step 17: Run the smoke test and see it pass**

  ```bash
  cd backend && php artisan test tests/Feature/Sso/SmokeFlowTest.php
  ```

  Expected: PASS. Output ends with `Tests: 2 passed`. This proves the redirect -> callback -> minted-token -> penerima-endpoint chain works end-to-end with the SSO fully mocked, and that staff tokens are rejected.

- [ ] **Step 18: Write the SSO owner coordination doc with an explicit mock-vs-live matrix**

  Create `backend/docs/sso-integration.md`:

  ````markdown
  # DinSos <-> SSO Integration (Operational Checklist)

  DinSos Bontang is an **OIDC client** of the existing, deployed SSO at
  `https://api-sso.timeh.my.id`. The SSO is **identity-only**
  (`scopes_supported: openid profile email`). DinSos performs
  **authentication** via the SSO and owns **authorization (roles)** locally.

  ## 1. What the SSO owner must register on api-sso.timeh.my.id

  Register a new confidential OIDC client for DinSos:

  | Setting | Value |
  | --- | --- |
  | Client name | DinSos Bontang Backend |
  | Client type | Confidential |
  | Token endpoint auth method | `client_secret_post` |
  | Grant types | `authorization_code`, `refresh_token` |
  | Response types | `code` |
  | PKCE | required, `S256` |
  | Scopes | `openid profile email` |
  | id_token signing alg | `ES256` (key `sso-main-key`) |

  ### Redirect URIs (register BOTH)
  - Production: `https://<deployed-dinsos-host>/api/auth/sso/callback`
  - Local dev: `http://127.0.0.1:8000/api/auth/sso/callback`

  ### Post-logout redirect URIs
  - Production: `https://<deployed-dinsos-web-host>/`
  - Local dev: `http://localhost:5173/`

  After registration, hand DinSos the issued **client_id** and
  **client_secret** (out-of-band, never in git).

  ## 2. What DinSos configures (.env)

  ```dotenv
  SSO_ISSUER=https://api-sso.timeh.my.id
  SSO_CLIENT_ID=<from SSO owner>
  SSO_CLIENT_SECRET=<from SSO owner>
  SSO_REDIRECT_URI=http://127.0.0.1:8000/api/auth/sso/callback   # prod = deployed callback
  SSO_POST_LOGOUT_REDIRECT_URI=http://localhost:5173/            # prod = deployed web origin
  SSO_DEFAULT_NEW_USER_ROLE=penerima
  ```

  Endpoints are derived from `SSO_ISSUER` (see `config/sso.php`):
  authorize `/authorize`, token `/token`, userinfo `/userinfo`,
  jwks `/.well-known/jwks.json`, logout `/connect/logout`.

  CORS (`config/cors.php`) allows the SPA origin `http://localhost:5173`
  (set `FRONTEND_URL` for the deployed web origin) with
  `supports_credentials=true`.

  ## 3. Authorization is LOCAL (do not expect roles from SSO)

  - The id_token gives DinSos only `sub`, `email`, `name`.
  - On first login a local `users` row is created keyed by `sso_sub`
    with role **penerima** (`SSO_DEFAULT_NEW_USER_ROLE`).
  - Staff roles (`admin`/`operator`/`viewer`) are assigned **inside DinSos**
    by an admin (Plan 2 user management). DinSos **never** reads a role
    from the SSO and never trusts SSO claims for authorization.

  ## 4. Warga NIK auto-link is deferred

  The SSO exposes no citizen **NIK** claim/scope today. Until the SSO adds a
  citizen-NIK scope, DinSos links a warga's `sso_sub` to their `nik_hash`
  via a **one-time manual binding** (NIK + nama + tgl_lahir), recorded in
  `recipient_links` with `linked_via = manual`. When the SSO later publishes
  a verified NIK scope, switch to `linked_via = auto`.

  ## 5. Mocked vs. live (what tests cover, what needs real SSO config)

  | Concern | Tests (CI) | Live SSO config needed |
  | --- | --- | --- |
  | JWKS fetch (`/.well-known/jwks.json`) | **Mocked** with locally-generated EC P-256 key | Real key `sso-main-key` served by SSO |
  | Token exchange (`/token`) | **Mocked** via `Http::fake()` | Registered client_id/secret + redirect_uri |
  | id_token signature (ES256) | **Mocked** — signed by local test key | SSO signs with its private key |
  | id_token claims (iss/aud/exp/nonce) | **Verified** against locally-issued JWT | Same validation against live id_token |
  | Authorize redirect (PKCE+state+nonce) | **Verified** (URL built, params asserted) | Browser redirect to live `/authorize` |
  | User provisioning + role default | **Verified** end-to-end | n/a (local DB only) |
  | Sanctum token mint + penerima endpoint | **Verified** end-to-end | n/a (local) |
  | Staff-token rejection at penerima route | **Verified** | n/a (local) |

  **Nothing in the test suite contacts the real SSO.** All SSO HTTP is
  `Http::fake()`'d and id_tokens are signed by a per-test EC P-256 keypair
  whose public JWK is published through the faked JWKS endpoint.

  ### Manual live smoke test (run once after the SSO owner registers the client)
  1. `php artisan serve` and start the web SPA on `:5173`.
  2. Browse to `GET /api/auth/sso/redirect`; confirm a 302/JSON to
     `https://api-sso.timeh.my.id/authorize?...` with `code_challenge_method=S256`.
  3. Authenticate at the SSO; confirm the browser returns to
     `/api/auth/sso/callback?code=...&state=...`.
  4. Confirm a DinSos Sanctum token is returned and
     `GET /api/penerima/cek-status` with it returns 200.
  ````

- [ ] **Step 19: Run the whole Plan 4 verification suite green**

  ```bash
  cd backend && php artisan test tests/Unit/Config tests/Feature/Sso
  ```

  Expected: PASS. All config, CORS, route-registration, and smoke tests pass together. Output ends with `Tests: 11 passed` (4 config + 3 CORS + 2 route + 2 smoke).

- [ ] **Step 20: Commit the coordination doc, config, CORS, and wiring verification**

  ```bash
  cd backend && git add config/sso.php config/cors.php .env.example docs/sso-integration.md \
      tests/Unit/Config/SsoConfigTest.php tests/Unit/Config/CorsConfigTest.php \
      tests/Feature/Sso/RouteRegistrationTest.php tests/Feature/Sso/SmokeFlowTest.php routes/api.php \
    && git commit -m "$(cat <<'EOF'
  docs(sso): add integration checklist, finalize config/CORS, verify wiring

  - Add docs/sso-integration.md: SSO-owner client registration checklist
    (confidential client, client_secret_post, redirect + post-logout URIs,
    scopes openid/profile/email), local-authz note, deferred NIK auto-link,
    and an explicit mocked-vs-live matrix.
  - Finalize config/sso.php with post_logout_redirect_uri and issuer-derived
    endpoints; add all SSO_* keys to .env.example.
  - Update config/cors.php to allow the SPA origin (http://localhost:5173)
    on api/* and api/auth/* with supports_credentials.
  - Add Pest verification: config key coverage, CORS origin, full Plan 4
    route registration, and an Http::fake'd end-to-end smoke test
    (redirect -> callback -> minted Sanctum token -> penerima endpoint)
    plus staff-token rejection.

  Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>
  EOF
  )"
  ```

  Expected: a single commit containing the doc, config, CORS, `.env.example`, routes, and four test files.
