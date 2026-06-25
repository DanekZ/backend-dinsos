<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Exceptions\Sso\InvalidIdTokenException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Sso\IdTokenValidator;
use App\Services\Sso\SsoClient;
use App\Services\Sso\UserProvisioner;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
     * mint a Sanctum token, and return JSON {token, user}.
     *
     * Security: state is single-use (Cache::pull), full ES256 id_token validation,
     * client_secret never in logs, token never in audit log.
     */
    public function callback(Request $request): JsonResponse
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

        // 8. Return token + non-PII user summary.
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
}
