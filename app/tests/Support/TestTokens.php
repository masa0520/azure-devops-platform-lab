<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Auth\AuthConfig;
use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * An offline stand-in for Entra ID: RSA key pairs generated at test time
 * (never committed), their JWKS, and tokens signed with them.
 */
final class TestTokens
{
    public const ISSUER = 'https://login.microsoftonline.com/11111111-1111-1111-1111-111111111111/v2.0';
    public const AUDIENCE = 'api://adpl-api-test';
    public const CLIENT_ID = '22222222-2222-2222-2222-222222222222';

    /** @var array<string, array{private: string, jwk: array<string, string>}> */
    private static array $pairs = [];

    public static function config(): AuthConfig
    {
        return AuthConfig::fromArray([
            'APP_ENV' => 'test',
            'AUTH_ISSUER' => self::ISSUER,
            'AUTH_AUDIENCE' => self::AUDIENCE . ',33333333-3333-3333-3333-333333333333',
            'AUTH_JWKS_FILE' => '/unused-in-unit-tests',
        ]);
    }

    /**
     * @param list<string> $kids
     *
     * @return array{keys: list<array<string, string>>}
     */
    public static function jwks(array $kids = ['key-1']): array
    {
        return ['keys' => array_map(static fn (string $kid): array => self::pair($kid)['jwk'], $kids)];
    }

    /**
     * @param list<string>         $roles
     * @param array<string, mixed> $overrides claims to replace; null removes a claim
     */
    public static function token(array $roles = ['Items.Read', 'Items.Write'], array $overrides = [], string $kid = 'key-1'): string
    {
        $now = time();
        $claims = [
            'iss' => self::ISSUER,
            'aud' => self::AUDIENCE,
            'azp' => self::CLIENT_ID,
            'sub' => self::CLIENT_ID,
            'roles' => $roles,
            'idtyp' => 'app',
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + 3600,
            'ver' => '2.0',
        ];
        foreach ($overrides as $claim => $value) {
            if ($value === null) {
                unset($claims[$claim]);
            } else {
                $claims[$claim] = $value;
            }
        }

        return JWT::encode($claims, self::pair($kid)['private'], 'RS256', $kid);
    }

    /**
     * Hand-assembled token, for headers php-jwt refuses to produce.
     *
     * @param array<string, mixed> $header
     * @param array<string, mixed> $claims
     */
    public static function raw(array $header, array $claims, string $signature = 'c2ln'): string
    {
        return JWT::urlsafeB64Encode(json_encode($header, JSON_THROW_ON_ERROR))
            . '.' . JWT::urlsafeB64Encode(json_encode($claims, JSON_THROW_ON_ERROR))
            . '.' . $signature;
    }

    /** PEM of a key pair's public key (to build key-confusion attacks). */
    public static function publicPem(string $kid = 'key-1'): string
    {
        $key = openssl_pkey_get_private(self::pair($kid)['private']);
        if (!$key instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('bad test key');
        }
        $details = openssl_pkey_get_details($key);
        if ($details === false || !is_string($details['key'] ?? null)) {
            throw new RuntimeException('bad test key');
        }

        return $details['key'];
    }

    /**
     * @return array{private: string, jwk: array<string, string>}
     */
    private static function pair(string $kid): array
    {
        if (!isset(self::$pairs[$kid])) {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
            if (!$key instanceof OpenSSLAsymmetricKey || !openssl_pkey_export($key, $private) || !is_string($private)) {
                throw new RuntimeException('could not generate a test key pair');
            }
            $details = openssl_pkey_get_details($key);
            $rsa = $details === false ? null : ($details['rsa'] ?? null);
            $n = is_array($rsa) ? ($rsa['n'] ?? null) : null;
            $e = is_array($rsa) ? ($rsa['e'] ?? null) : null;
            if (!is_string($n) || !is_string($e)) {
                throw new RuntimeException('could not read the test key pair');
            }
            self::$pairs[$kid] = [
                'private' => $private,
                'jwk' => [
                    'kty' => 'RSA',
                    'use' => 'sig',
                    'kid' => $kid,
                    'n' => JWT::urlsafeB64Encode($n),
                    'e' => JWT::urlsafeB64Encode($e),
                ],
            ];
        }

        return self::$pairs[$kid];
    }
}
