<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Sso\SsoClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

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
}
