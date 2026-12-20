<?php

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\AuthConfig;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AuthConfigTest extends TestCase
{
    private const ENTRA = [
        'AUTH_ISSUER' => 'https://login.microsoftonline.com/11111111-1111-1111-1111-111111111111/v2.0',
        'AUTH_AUDIENCE' => 'api://adpl-api, 33333333-3333-3333-3333-333333333333',
        'AUTH_JWKS_URI' => 'https://login.microsoftonline.com/11111111-1111-1111-1111-111111111111/discovery/v2.0/keys',
    ];

    public function testEntraSettings(): void
    {
        $config = AuthConfig::fromArray(self::ENTRA);

        self::assertSame(['api://adpl-api', '33333333-3333-3333-3333-333333333333'], $config->audiences);
        self::assertNull($config->jwksFile);
        self::assertSame(60, $config->leewaySeconds);
        self::assertSame(3600, $config->jwksCacheSeconds);
    }

    public function testLocalFileKeys(): void
    {
        $config = AuthConfig::fromArray(['APP_ENV' => 'local', 'AUTH_JWKS_URI' => '', 'AUTH_JWKS_FILE' => '/run/auth/jwks.json'] + self::ENTRA);

        self::assertSame('/run/auth/jwks.json', $config->jwksFile);
        self::assertNull($config->jwksUri);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function invalid(): iterable
    {
        yield 'no issuer' => [['AUTH_ISSUER' => ''] + self::ENTRA];
        yield 'http issuer' => [['AUTH_ISSUER' => 'http://login.microsoftonline.com/x/v2.0'] + self::ENTRA];
        yield 'no audience' => [['AUTH_AUDIENCE' => ' , '] + self::ENTRA];
        yield 'no key source' => [['AUTH_JWKS_URI' => ''] + self::ENTRA];
        yield 'both key sources' => [['APP_ENV' => 'local', 'AUTH_JWKS_FILE' => '/x'] + self::ENTRA];
        yield 'http jwks' => [['AUTH_JWKS_URI' => 'http://login.microsoftonline.com/keys'] + self::ENTRA];
        yield 'file keys in prod' => [['AUTH_JWKS_URI' => '', 'AUTH_JWKS_FILE' => '/x'] + self::ENTRA];
        yield 'file keys by default env' => [['APP_ENV' => 'dev', 'AUTH_JWKS_URI' => '', 'AUTH_JWKS_FILE' => '/x'] + self::ENTRA];
        yield 'leeway too large' => [['AUTH_LEEWAY_SECONDS' => '3600'] + self::ENTRA];
        yield 'cache too short' => [['AUTH_JWKS_CACHE_SECONDS' => '5'] + self::ENTRA];
    }

    /**
     * @param array<string, string> $env
     */
    #[DataProvider('invalid')]
    public function testRejects(array $env): void
    {
        $this->expectException(InvalidArgumentException::class);
        AuthConfig::fromArray($env);
    }
}
