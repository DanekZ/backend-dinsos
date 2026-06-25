<?php

namespace App\Services\Sso;

use App\Exceptions\Sso\InvalidIdTokenException;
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

        $key = $keys[$kid];
        $expectedAlg = config('sso.signing_alg', 'ES256');

        if ($key->getAlgorithm() !== $expectedAlg) {
            throw InvalidIdTokenException::for(
                "algoritma kunci JWKS tidak sesuai: diharapkan {$expectedAlg}, ditemukan {$key->getAlgorithm()}"
            );
        }

        return $key;
    }

    /**
     * Bust the cached JWKS so the next call to getSigningKey() refetches.
     */
    public function bustCache(): void
    {
        Cache::forget(self::CACHE_KEY);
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
