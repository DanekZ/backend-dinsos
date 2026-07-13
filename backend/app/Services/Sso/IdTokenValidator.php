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
        $claims = $this->decodeWithKey($idToken, $kid, retryOnSignatureFailure: true);

        $this->assertExpPresent($claims);
        $this->assertSubPresent($claims);
        $this->assertIssuer($claims);
        $this->assertAudience($claims);
        $this->assertNonce($claims, $expectedNonce);

        return $claims;
    }

    /**
     * Decode the JWT, busting the JWKS cache and retrying once on signature failure
     * to handle SSO key-rotation (same kid, new key material).
     *
     * @return array<string,mixed>
     */
    private function decodeWithKey(string $idToken, string $kid, bool $retryOnSignatureFailure): array
    {
        try {
            return $this->decodeJwt($idToken, $kid);
        } catch (ExpiredException) {
            throw InvalidIdTokenException::for('token expired');
        } catch (BeforeValidException) {
            throw InvalidIdTokenException::for('token not yet valid');
        } catch (SignatureInvalidException) {
            return $this->retryAfterSignatureFailure($idToken, $kid, $retryOnSignatureFailure);
        } catch (UnexpectedValueException) {
            throw InvalidIdTokenException::for('malformed token');
        } catch (Throwable) {
            throw InvalidIdTokenException::for('decode failed');
        }
    }

    /** @return array<string,mixed> */
    private function decodeJwt(string $idToken, string $kid): array
    {
        return (array) JWT::decode($idToken, $this->jwks->getSigningKey($kid));
    }

    /** @return array<string,mixed> */
    private function retryAfterSignatureFailure(string $idToken, string $kid, bool $shouldRetry): array
    {
        if (! $shouldRetry) {
            throw InvalidIdTokenException::for('signature verification failed');
        }

        $this->jwks->bustCache();

        return $this->decodeWithKey($idToken, $kid, retryOnSignatureFailure: false);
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

    /**
     * OIDC requires `exp`. firebase/php-jwt only checks expiry when `exp` is present,
     * so a validly-signed token without `exp` would never expire. Reject such tokens.
     *
     * @param  array<string,mixed>  $claims
     */
    private function assertExpPresent(array $claims): void
    {
        if (! array_key_exists('exp', $claims)) {
            throw InvalidIdTokenException::for('klaim exp tidak ada (wajib menurut OIDC)');
        }
    }

    /**
     * `sub` is the identity key the app provisions against. A validly-signed
     * token missing it would otherwise blow up inside provisioning as a 500.
     *
     * @param array<string,mixed> $claims
     */
    private function assertSubPresent(array $claims): void
    {
        $sub = $claims['sub'] ?? null;

        if (! is_string($sub) || $sub === '') {
            throw InvalidIdTokenException::for('klaim sub tidak ada');
        }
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
