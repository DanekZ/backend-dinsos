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

        // iat present and not stale (replay-guard: must be within 300 s of now).
        if (! isset($claims['iat'])) {
            throw InvalidLogoutTokenException::reason('iat tidak ada');
        }
        if ((int) $claims['iat'] < (time() - 300)) {
            throw InvalidLogoutTokenException::reason('iat kedaluwarsa (token terlalu lama)');
        }

        // exp: if present, must not be in the past.
        if (isset($claims['exp']) && (int) $claims['exp'] < time()) {
            throw InvalidLogoutTokenException::reason('token sudah kedaluwarsa (exp)');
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
