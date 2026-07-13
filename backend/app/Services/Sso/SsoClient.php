<?php

declare(strict_types=1);

namespace App\Services\Sso;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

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
        $this->assertAuthorizeOptions($opts);

        return rtrim((string) config('sso.endpoints.authorize'), '?')
            .'?'.http_build_query($this->authorizeParams($opts), '', '&', PHP_QUERY_RFC3986);
    }

    private function assertAuthorizeOptions(array $opts): void
    {
        foreach (['state', 'nonce', 'code_challenge'] as $required) {
            if (! isset($opts[$required]) || $opts[$required] === '') {
                throw new InvalidArgumentException("Missing required option [{$required}] for authorizeUrl.");
            }
        }
    }

    private function authorizeParams(array $opts): array
    {
        return [
            'response_type' => 'code',
            'client_id' => (string) config('sso.client_id'),
            'redirect_uri' => (string) config('sso.redirect_uri'),
            'scope' => $opts['scope'] ?? 'openid profile email',
            'state' => $opts['state'],
            'nonce' => $opts['nonce'],
            'code_challenge' => $opts['code_challenge'],
            'code_challenge_method' => 'S256',
        ];
    }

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

        return $this->decodeTokenResponse($response);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws RuntimeException on a non-2xx or non-JSON token response.
     */
    private function decodeTokenResponse(\Illuminate\Http\Client\Response $response): array
    {
        if (! $response->successful()) {
            throw new RuntimeException('SSO token exchange failed with status '.$response->status());
        }

        // A 2xx with an empty or non-JSON body yields null; the ': array' return
        // type would turn that into a TypeError (→ 500). Fail as RuntimeException.
        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException('SSO token endpoint returned a non-JSON body.');
        }

        return $data;
    }

    private function base64UrlEncode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
