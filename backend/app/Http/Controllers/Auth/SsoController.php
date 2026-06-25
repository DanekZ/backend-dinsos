<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Exceptions\Sso\InvalidIdTokenException;
use App\Exceptions\Sso\InvalidLogoutTokenException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Sso\IdTokenValidator;
use App\Services\Sso\LogoutTokenValidator;
use App\Services\Sso\SsoClient;
use App\Services\Sso\UserProvisioner;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SsoController extends Controller
{
    /**
     * Server-side TTL for a pending SSO login flow (seconds).
     */
    private const FLOW_TTL = 600;

    public function __construct(
        private readonly SsoClient $sso,
        private readonly IdTokenValidator $idTokenValidator,
        private readonly UserProvisioner $provisioner,
    ) {}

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
        $state = bin2hex(random_bytes(20));
        $nonce = bin2hex(random_bytes(20));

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

    /**
     * Handle the SSO callback: exchange code, validate id_token, provision user,
     * mint a Sanctum token, and return JSON {token, user} OR redirect to the SPA.
     *
     * Security: state is single-use (Cache::pull), full ES256 id_token validation,
     * client_secret never in logs, token never in audit log or redirect URL logs.
     */
    public function callback(Request $request): JsonResponse|RedirectResponse
    {
        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        // 1. Validate state: look up and atomically consume the server-stored
        //    {verifier, nonce}. Reject unknown/expired state BEFORE touching the SSO.
        //    Cache::pull deletes the entry immediately — prevents replay.
        $stored = $state !== '' ? Cache::pull("sso:flow:{$state}") : null;

        if (! is_array($stored) || ! isset($stored['verifier'], $stored['nonce'])) {
            return response()->json([
                'message' => 'Sesi login SSO tidak valid atau telah kedaluwarsa. Silakan ulangi login.',
                'errors' => (object) [],
            ], 400);
        }

        // 2. Require the code parameter (state was consumed — issue the error now).
        if ($code === '') {
            return response()->json([
                'message' => 'Parameter callback SSO tidak lengkap.',
                'errors' => (object) [],
            ], 400);
        }

        // 3. Exchange the code for tokens (PKCE verifier proves we started this flow).
        try {
            $tokens = $this->sso->exchangeCode($code, $stored['verifier']);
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

        // 4. Fully validate the id_token: sig (JWKS) + iss + aud + exp + nonce.
        //    Generic 401 on any failure — never reveal which check failed.
        try {
            $claims = $this->idTokenValidator->validate($tokens['id_token'], $stored['nonce']);
        } catch (InvalidIdTokenException) {
            return response()->json([
                'message' => 'Validasi identitas SSO gagal.',
                'errors' => (object) [],
            ], 401);
        }

        // 5. Provision the local user (authoritative role lives in DinSos, never the SSO).
        $user = $this->provisioner->fromClaims($claims);

        // 6. Mint a Sanctum token with the correct ability based on the LOCAL role.
        $ability = $user->role->isStaff() ? 'staff' : 'penerima';
        $token = $user->createToken('sso-login', [$ability])->plainTextToken;

        // 7. Audit. Never log the token or client_secret; actor identified by sso_sub.
        AuditLogger::record(
            action: 'auth.sso.login',
            entity: User::class,
            entityId: $user->id,
            before: [],
            after: ['sso_sub' => $user->sso_sub, 'ability' => $ability],
        );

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
    }

    /**
     * Logout: revoke the caller's current Sanctum token and return the SSO
     * end_session URL for the SPA to optionally redirect the user to.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        // Revoke ONLY the current DinSos Sanctum token (this device/session).
        if ($token !== null && method_exists($token, 'delete')) {
            $token->delete();
        }

        // Reset the in-memory auth guard cache so any subsequent check (e.g., in tests
        // or via middleware on the same kernel instance) re-authenticates from the DB.
        app('auth')->forgetGuards();

        AuditLogger::record(
            action: 'auth.sso.logout',
            entity: User::class,
            entityId: $user?->getKey(),
            before: [],
            after: ['sso_sub' => $user?->sso_sub],
        );

        $query = array_filter([
            'client_id'               => config('sso.client_id'),
            'post_logout_redirect_uri' => config('sso.post_logout_redirect_uri'),
            'id_token_hint'           => $request->input('id_token_hint'),
        ], static fn ($v) => $v !== null && $v !== '');

        $logoutUrl = config('sso.endpoints.logout') . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return response()->json([
            'message'      => 'Berhasil keluar.',
            'sso_logout_url' => $logoutUrl,
        ]);
    }

    /**
     * Back-channel logout receiver: receive an OIDC logout_token from the SSO,
     * validate it fully, and revoke all Sanctum tokens for the matching user.
     * Public endpoint — no auth middleware.
     */
    public function backchannel(Request $request, LogoutTokenValidator $validator): JsonResponse
    {
        $logoutToken = (string) $request->input('logout_token', '');

        if ($logoutToken === '') {
            return response()->json([
                'message' => 'logout_token wajib diisi.',
                'errors'  => ['logout_token' => ['logout_token wajib diisi.']],
            ], 400);
        }

        try {
            $claims = $validator->validate($logoutToken);
        } catch (InvalidLogoutTokenException $e) {
            // Generic — do not leak validation details to caller. Spec: 400 on invalid token.
            Log::debug('SSO backchannel logout token rejected', ['detail' => $e->getMessage()]);
            AuditLogger::record(
                action: 'auth.sso.backchannel.rejected',
                entity: User::class,
                entityId: null,
                before: [],
                after: ['reason' => 'invalid_logout_token'],
            );

            return response()->json([
                'message' => 'logout_token tidak valid.',
                'errors'  => ['logout_token' => ['logout_token tidak valid.']],
            ], 400);
        }

        $sub = (string) $claims['sub'];

        // Best-effort: revoke ALL DinSos Sanctum tokens for this subject.
        $user = User::query()->where('sso_sub', $sub)->first();
        if ($user !== null) {
            $user->tokens()->delete();

            AuditLogger::record(
                action: 'auth.sso.backchannel.logout',
                entity: User::class,
                entityId: $user->getKey(),
                before: [],
                after: ['sso_sub' => $sub],
            );
        }

        // 200 even when unknown subject (no-op) per back-channel logout guidance.
        return response()->json(['message' => 'OK']);
    }
}
