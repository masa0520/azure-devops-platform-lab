<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;

/**
 * Runtime configuration, read once from environment variables.
 *
 * Defaults are secure: TLS to the database is required unless explicitly
 * disabled (local Compose only).
 */
final readonly class Config
{
    private const SSL_MODES = ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'];
    private const LOG_LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    public function __construct(
        public string $appEnv,
        public string $dbHost,
        public int $dbPort,
        public string $dbName,
        public string $dbUser,
        public string $dbPassword,
        public string $dbSslMode,
        public string $logLevel,
    ) {
    }

    /**
     * @param array<string, string> $env
     */
    public static function fromArray(array $env): self
    {
        $port = $env['DB_PORT'] ?? '5432';
        if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            throw new InvalidArgumentException('DB_PORT must be an integer between 1 and 65535');
        }

        $sslMode = $env['DB_SSLMODE'] ?? 'require';
        if (!in_array($sslMode, self::SSL_MODES, true)) {
            throw new InvalidArgumentException('DB_SSLMODE is not a valid libpq sslmode');
        }

        $logLevel = strtolower($env['LOG_LEVEL'] ?? 'info');
        if (!in_array($logLevel, self::LOG_LEVELS, true)) {
            throw new InvalidArgumentException('LOG_LEVEL is not a valid PSR-3 level');
        }

        return new self(
            appEnv: $env['APP_ENV'] ?? 'prod',
            dbHost: self::required($env, 'DB_HOST'),
            dbPort: (int) $port,
            dbName: self::required($env, 'DB_NAME'),
            dbUser: self::required($env, 'DB_USER'),
            dbPassword: self::required($env, 'DB_PASSWORD'),
            dbSslMode: $sslMode,
            logLevel: $logLevel,
        );
    }

    /**
     * @param array<string, string> $env
     */
    private static function required(array $env, string $key): string
    {
        $value = $env[$key] ?? '';
        if ($value === '') {
            throw new InvalidArgumentException(sprintf('Missing required environment variable %s', $key));
        }

        return $value;
    }
}
