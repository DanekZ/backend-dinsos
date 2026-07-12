<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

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
        $flow = $this->startSsoFlow();

        $authorizeUrl = $this->sso->authorizeUrl([
            'state' => $flow['state'],
            'nonce' => $flow['nonce'],
            'code_challenge' => $this->sso->codeChallenge($flow['verifier']),
        ]);

        if ($request->query('mode') === 'json') {
            return response()->json(['authorize_url' => $authorizeUrl]);
        }

        return redirect()->away($authorizeUrl);
    }

    private function startSsoFlow(): array
    {
        $verifier = $this->sso->generateCodeVerifier();
        $state = bin2hex(random_bytes(20));
        $nonce = bin2hex(random_bytes(20));

        Cache::put("sso:flow:{$state}", ['verifier' => $verifier, 'nonce' => $nonce], self::FLOW_TTL);

        return compact('verifier', 'state', 'nonce');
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
        $flow = $this->callbackFlow($request);
        if ($flow instanceof JsonResponse) {
            return $flow;
        }
        $tokens = $this->callbackTokens($flow['code'], $flow['verifier']);
        if ($tokens instanceof JsonResponse) {
            return $tokens;
        }
        $claims = $this->callbackClaims($tokens['id_token'], $flow['nonce']);
        if ($claims instanceof JsonResponse) {
            return $claims;
        }
        return $this->completeLogin($request, $claims);
    }

    /**
     * Provision the user, mint the token, audit, and return the JSON/redirect.
     *
     * @param  array<string, mixed>  $claims
     */
    private function completeLogin(Request $request, array $claims): JsonResponse|RedirectResponse
    {
        $user = $this->provisionUser($claims);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        [$ability, $token] = $this->issueSsoToken($user);
        $this->auditSsoLogin($user, $ability);

        return $request->expectsJson() ? $this->callbackJson($user, $token) : $this->callbackRedirect($token);
    }

    private function callbackFlow(Request $request): array|JsonResponse
    {
        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');
        $stored = $state !== '' ? Cache::pull("sso:flow:{$state}") : null;

        if (! is_array($stored) || ! isset($stored['verifier'], $stored['nonce'])) {
            return $this->invalidSsoStateResponse();
        }

        return $code === ''
            ? $this->missingSsoCodeResponse()
            : ['code' => $code, 'verifier' => $stored['verifier'], 'nonce' => $stored['nonce']];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function provisionUser(array $claims): User|JsonResponse
    {
        try {
            // Guard DB/uniqueness failures (e.g. two subjects sharing an email
            // that hits the users.email unique index) so this can't 500.
            return $this->provisioner->fromClaims($claims);
        } catch (\Throwable) {
            return $this->ssoExchangeFailedResponse();
        }
    }

    private function callbackTokens(string $code, string $verifier): array|JsonResponse
    {
        try {
            $tokens = $this->sso->exchangeCode($code, $verifier);
        } catch (\Throwable) {
            // Any failure talking to the SSO token endpoint (non-2xx, timeout,
            // non-JSON body) is an upstream problem — 502, not a 500.
            return $this->ssoExchangeFailedResponse();
        }

        return isset($tokens['id_token']) && is_string($tokens['id_token'])
            ? $tokens
            : $this->missingIdTokenResponse();
    }

    private function callbackClaims(string $idToken, string $nonce): array|JsonResponse
    {
        try {
            return $this->idTokenValidator->validate($idToken, $nonce);
        } catch (InvalidIdTokenException) {
            return $this->invalidIdTokenResponse();
        }
    }

    private function issueSsoToken(User $user): array
    {
        $ability = $user->role->isStaff() ? 'staff' : 'penerima';

        return [$ability, $user->createToken('sso-login', [$ability])->plainTextToken];
    }

    private function auditSsoLogin(User $user, string $ability): void
    {
        auth()->setUser($user);
        AuditLogger::record('auth.sso.login', User::class, $user->id, [], [
            'sso_sub' => $user->sso_sub,
            'ability' => $ability,
        ]);
    }

    private function callbackJson(User $user, string $token): JsonResponse
    {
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

    private function callbackRedirect(string $token): RedirectResponse
    {
        $url = (string) config('sso.spa_callback_url');
        $separator = str_contains($url, '?') ? '&' : '?';
        $query = http_build_query(['token' => $token], '', '&', PHP_QUERY_RFC3986);

        return redirect()->away($url.$separator.$query);
    }

    private function invalidSsoStateResponse(): JsonResponse
    {
        return $this->callbackError('Sesi login SSO tidak valid atau telah kedaluwarsa. Silakan ulangi login.', 400);
    }

    private function missingSsoCodeResponse(): JsonResponse
    {
        return $this->callbackError('Parameter callback SSO tidak lengkap.', 400);
    }

    private function ssoExchangeFailedResponse(): JsonResponse
    {
        return $this->callbackError('Gagal menukar kode otorisasi dengan penyedia SSO.', 502);
    }

    private function missingIdTokenResponse(): JsonResponse
    {
        return $this->callbackError('Respons SSO tidak menyertakan id_token.', 502);
    }

    private function invalidIdTokenResponse(): JsonResponse
    {
        return $this->callbackError('Validasi identitas SSO gagal.', 401);
    }

    private function callbackError(string $message, int $status): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => (object) []], $status);
    }

    /**
     * Logout: revoke the caller's current Sanctum token and return the SSO
     * end_session URL for the SPA to optionally redirect the user to.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->revokeCurrentToken($user);
        $this->auditSsoLogout($user);

        return response()->json([
            'message' => 'Berhasil keluar.',
            'sso_logout_url' => $this->ssoLogoutUrl($request),
        ]);
    }

    private function revokeCurrentToken(?User $user): void
    {
        $token = $user?->currentAccessToken();
        if ($token !== null && method_exists($token, 'delete')) {
            $token->delete();
        }
        app('auth')->forgetGuards();
    }

    private function auditSsoLogout(?User $user): void
    {
        AuditLogger::record('auth.sso.logout', User::class, $user?->getKey(), [], [
            'sso_sub' => $user?->sso_sub,
        ]);
    }

    private function ssoLogoutUrl(Request $request): string
    {
        return config('sso.endpoints.logout').'?'.http_build_query(
            $this->ssoLogoutQuery($request),
            '',
            '&',
            PHP_QUERY_RFC3986,
        );
    }

    private function ssoLogoutQuery(Request $request): array
    {
        return array_filter([
            'client_id' => config('sso.client_id'),
            'post_logout_redirect_uri' => config('sso.post_logout_redirect_uri'),
            'id_token_hint' => $request->input('id_token_hint'),
        ], static fn ($v) => $v !== null && $v !== '');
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
            return $this->logoutTokenRequiredResponse();
        }

        try {
            $claims = $validator->validate($logoutToken);
        } catch (InvalidLogoutTokenException $e) {
            return $this->invalidLogoutTokenResponse($e);
        }

        $this->revokeSubjectTokens((string) $claims['sub']);

        return response()->json(['message' => 'OK']);
    }

    private function logoutTokenRequiredResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'logout_token wajib diisi.',
            'errors' => ['logout_token' => ['logout_token wajib diisi.']],
        ], 400);
    }

    private function invalidLogoutTokenResponse(InvalidLogoutTokenException $e): JsonResponse
    {
        Log::debug('SSO backchannel logout token rejected', ['detail' => $e->getMessage()]);
        AuditLogger::record('auth.sso.backchannel.rejected', User::class, null, [], [
            'reason' => 'invalid_logout_token',
        ]);

        return response()->json([
            'message' => 'logout_token tidak valid.',
            'errors' => ['logout_token' => ['logout_token tidak valid.']],
        ], 400);
    }

    private function revokeSubjectTokens(string $sub): void
    {
        $user = User::query()->where('sso_sub', $sub)->first();
        if ($user === null) {
            return;
        }

        $user->tokens()->delete();
        AuditLogger::record('auth.sso.backchannel.logout', User::class, $user->getKey(), [], [
            'sso_sub' => $sub,
        ]);
    }
}
