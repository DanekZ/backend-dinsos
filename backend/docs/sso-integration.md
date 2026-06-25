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

## 3. DinSos auth endpoints

All routes are prefixed with `/api`:

| Method | Path | Auth | Purpose |
| --- | --- | --- | --- |
| GET | `/api/auth/sso/redirect` | none | Start SSO PKCE flow; returns authorize URL |
| GET | `/api/auth/sso/callback` | none | Receive auth code, mint Sanctum token |
| POST | `/api/auth/sso/logout` | sanctum | Revoke token, return SSO end_session URL |
| POST | `/api/auth/sso/backchannel` | none | SSO back-channel logout receiver |
| POST | `/api/auth/pin/login` | none | NIK+PIN fallback login (penerima) |
| POST | `/api/auth/pin/set` | sanctum | Set PIN for penerima account |
| POST | `/api/auth/recipient/bind` | sanctum+penerima | Bind sso_sub to nik_hash |
| GET | `/api/penerima/cek-status` | sanctum+penerima | Check bansos eligibility status |

## 4. Authorization is LOCAL (do not expect roles from SSO)

- The id_token gives DinSos only `sub`, `email`, `name`.
- On first login a local `users` row is created keyed by `sso_sub`
  with role **penerima** (`SSO_DEFAULT_NEW_USER_ROLE`).
- Staff roles (`admin`/`operator`/`viewer`) are assigned **inside DinSos**
  by an admin (Plan 2 user management). DinSos **never** reads a role
  from the SSO and never trusts SSO claims for authorization.

## 5. Warga NIK auto-link is deferred

The SSO exposes no citizen **NIK** claim/scope today. Until the SSO adds a
citizen-NIK scope, DinSos links a warga's `sso_sub` to their `nik_hash`
via a **one-time manual binding** (NIK + nama + tgl_lahir), recorded in
`recipient_links` with `linked_via = manual`. When the SSO later publishes
a verified NIK scope, switch to `linked_via = auto`.

## 6. Mocked vs. live (what tests cover, what needs real SSO config)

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
2. Browse to `GET /api/auth/sso/redirect`; confirm a 302 to
   `https://api-sso.timeh.my.id/authorize?...` with `code_challenge_method=S256`.
3. Authenticate at the SSO; confirm the browser returns to
   `/api/auth/sso/callback?code=...&state=...`.
4. Confirm a DinSos Sanctum token is returned and
   `GET /api/penerima/cek-status` with it returns 200.
