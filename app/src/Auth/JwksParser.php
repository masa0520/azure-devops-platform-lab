<?php

declare(strict_types=1);

namespace App\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\Key;
use Throwable;

/**
 * Turns a JWKS document into verification keys, keeping only RSA signing
 * keys usable with RS256. Anything else in the set is ignored, so a key with
 * another algorithm can never be selected for verification.
 */
final class JwksParser
{
    /**
     * @param array<mixed> $jwks
     *
     * @return array<string, Key>
     *
     * @throws KeySetUnavailable
     */
    public static function parse(array $jwks): array
    {
        $usable = [];
        foreach (is_array($jwks['keys'] ?? null) ? $jwks['keys'] : [] as $jwk) {
            if (
                is_array($jwk)
                && ($jwk['kty'] ?? null) === 'RSA'
                && in_array($jwk['use'] ?? 'sig', ['sig'], true)
                && in_array($jwk['alg'] ?? 'RS256', ['RS256'], true)
                && is_string($jwk['kid'] ?? null) && $jwk['kid'] !== ''
            ) {
                $usable[] = $jwk;
            }
        }

        try {
            $keys = $usable === [] ? [] : JWK::parseKeySet(['keys' => $usable], 'RS256');
        } catch (Throwable $e) {
            throw new KeySetUnavailable('JWKS could not be parsed', 0, $e);
        }
        if ($keys === []) {
            throw new KeySetUnavailable('JWKS contains no usable RS256 signing keys');
        }

        return $keys;
    }
}
