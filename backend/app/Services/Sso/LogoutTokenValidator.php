<?php

namespace App\Services\Sso;

use App\Exceptions\Sso\InvalidLogoutTokenException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Throwable;

class LogoutTokenValidator
{
    private const BACKCHANNEL_EVENT = 'http://schemas.openid.net/event/backchannel-logout';

    public function __construct(private readonly JwksClient $jwks) {}

    /**
     * Validate an OIDC Back-Channel Logout token.
     *
     * @return array<string, mixed> decoded claims
     *
     * @throws InvalidLogoutTokenException
     */
    public function validate(string $logoutToken): array
    {
        $claims = $this->decode($logoutToken);

        $this->assertIssuer($claims);
        $this->assertAudience($claims);
        $this->assertIssuedRecently($claims);
        $this->assertNotExpired($claims);
        $this->assertNoNonce($claims);
        $this->assertSub($claims);
        $this->assertBackchannelEvent($claims);

        return $claims;
    }

    /** @return array<string, mixed> */
    private function decode(string $logoutToken): array
    {
        try {
            $key = $this->jwks->getSigningKey($this->kidFromHeader($logoutToken));
        } catch (Throwable $e) {
            throw InvalidLogoutTokenException::reason('kunci penandatangan tidak ditemukan');
        }

        return $this->decodeWithKey($logoutToken, $key);
    }

    /** @return array<string, mixed> */
    private function decodeWithKey(string $logoutToken, Key $key): array
    {
        try {
            return (array) JWT::decode($logoutToken, $key);
        } catch (Throwable $e) {
            throw InvalidLogoutTokenException::reason('tanda tangan/format tidak valid');
        }
    }

    /** @param array<string, mixed> $claims */
    private function assertIssuer(array $claims): void
    {
        if (($claims['iss'] ?? null) !== config('sso.issuer')) {
            throw InvalidLogoutTokenException::reason('issuer tidak cocok');
        }
    }

    /** @param array<string, mixed> $claims */
    private function assertAudience(array $claims): void
    {
        $aud = $claims['aud'] ?? null;
        $audValues = is_array($aud) ? $aud : [$aud];

        if (! in_array(config('sso.client_id'), $audValues, true)) {
            throw InvalidLogoutTokenException::reason('audience tidak cocok');
        }
    }

    /** @param array<string, mixed> $claims */
    private function assertIssuedRecently(array $claims): void
    {
        if (! isset($claims['iat'])) {
            throw InvalidLogoutTokenException::reason('iat tidak ada');
        }

        if ((int) $claims['iat'] < (time() - 300)) {
            throw InvalidLogoutTokenException::reason('iat kedaluwarsa (token terlalu lama)');
        }
    }

    /** @param array<string, mixed> $claims */
    private function assertNotExpired(array $claims): void
    {
        if (isset($claims['exp']) && (int) $claims['exp'] < time()) {
            throw InvalidLogoutTokenException::reason('token sudah kedaluwarsa (exp)');
        }
    }

    /** @param array<string, mixed> $claims */
    private function assertNoNonce(array $claims): void
    {
        if (array_key_exists('nonce', $claims)) {
            throw InvalidLogoutTokenException::reason('nonce dilarang pada logout token');
        }
    }

    /** @param array<string, mixed> $claims */
    private function assertSub(array $claims): void
    {
        if (empty($claims['sub'])) {
            throw InvalidLogoutTokenException::reason('sub tidak ada');
        }
    }

    /** @param array<string, mixed> $claims */
    private function assertBackchannelEvent(array $claims): void
    {
        $events = (array) ($claims['events'] ?? []);

        if (! array_key_exists(self::BACKCHANNEL_EVENT, $events)) {
            throw InvalidLogoutTokenException::reason('event backchannel-logout tidak ada');
        }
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
