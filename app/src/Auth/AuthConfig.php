<?php

declare(strict_types=1);

namespace App\Auth;

use InvalidArgumentException;

/**
 * Access-token validation settings. There is deliberately no "auth off"
 * switch: every environment validates real signatures, locally against a
 * generated key pair, in Azure against Microsoft Entra ID.
 */
final readonly class AuthConfig
{
    /** Environments allowed to load signing keys from a local file. */
    private const FILE_KEY_ENVS = ['local', 'test'];

    /**
     * @param non-empty-list<string> $audiences
     */
    public function __construct(
        public string $issuer,
        public array $audiences,
        public ?string $jwksUri,
        public ?string $jwksFile,
        public int $leewaySeconds,
        public int $jwksCacheSeconds,
    ) {
    }

    /**
     * @param array<string, string> $env
     */
    public static function fromArray(array $env): self
    {
        $issuer = $env['AUTH_ISSUER'] ?? '';
        if (!self::isHttpsUrl($issuer)) {
            throw new InvalidArgumentException('AUTH_ISSUER must be an https URL');
        }

        $audiences = array_values(array_filter(
            array_map(trim(...), explode(',', $env['AUTH_AUDIENCE'] ?? '')),
            static fn (string $audience): bool => $audience !== '',
        ));
        if ($audiences === []) {
            throw new InvalidArgumentException('AUTH_AUDIENCE must list at least one audience');
        }

        $uri = ($env['AUTH_JWKS_URI'] ?? '') !== '' ? $env['AUTH_JWKS_URI'] : null;
        $file = ($env['AUTH_JWKS_FILE'] ?? '') !== '' ? $env['AUTH_JWKS_FILE'] : null;
        if (($uri === null) === ($file === null)) {
            throw new InvalidArgumentException('Set exactly one of AUTH_JWKS_URI and AUTH_JWKS_FILE');
        }
        if ($uri !== null && !self::isHttpsUrl($uri)) {
            throw new InvalidArgumentException('AUTH_JWKS_URI must be an https URL');
        }
        if ($file !== null && !in_array($env['APP_ENV'] ?? 'prod', self::FILE_KEY_ENVS, true)) {
            throw new InvalidArgumentException('AUTH_JWKS_FILE is only allowed when APP_ENV is local or test');
        }

        return new self(
            issuer: $issuer,
            audiences: $audiences,
            jwksUri: $uri,
            jwksFile: $file,
            leewaySeconds: self::intInRange($env, 'AUTH_LEEWAY_SECONDS', 60, 0, 300),
            jwksCacheSeconds: self::intInRange($env, 'AUTH_JWKS_CACHE_SECONDS', 3600, 60, 86400),
        );
    }

    private static function isHttpsUrl(string $value): bool
    {
        return parse_url($value, PHP_URL_SCHEME) === 'https' && (string) parse_url($value, PHP_URL_HOST) !== '';
    }

    /**
     * @param array<string, string> $env
     */
    private static function intInRange(array $env, string $key, int $default, int $min, int $max): int
    {
        $value = $env[$key] ?? (string) $default;
        if (!ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
            throw new InvalidArgumentException(sprintf('%s must be an integer between %d and %d', $key, $min, $max));
        }

        return (int) $value;
    }
}
