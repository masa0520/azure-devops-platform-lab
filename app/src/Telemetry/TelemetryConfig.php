<?php

declare(strict_types=1);

namespace App\Telemetry;

use InvalidArgumentException;

/**
 * Tracing settings, read from the standard OTEL_* variable names so they look
 * familiar to operators. Tracing is off unless an OTLP endpoint is set.
 */
final readonly class TelemetryConfig
{
    public const SAMPLERS = [
        'always_on', 'always_off', 'traceidratio',
        'parentbased_always_on', 'parentbased_always_off', 'parentbased_traceidratio',
    ];

    public function __construct(
        public ?string $otlpEndpoint,
        public string $serviceName,
        public string $serviceVersion,
        public string $environment,
        public string $sampler,
        public float $sampleRatio,
        public int $exportTimeoutMs,
    ) {
    }

    /**
     * @param array<string, string> $env
     */
    public static function fromArray(array $env): self
    {
        $disabled = strtolower($env['OTEL_SDK_DISABLED'] ?? 'false') === 'true';
        $endpoint = $env['OTEL_EXPORTER_OTLP_ENDPOINT'] ?? '';

        if (!$disabled && $endpoint !== '') {
            $scheme = parse_url($endpoint, PHP_URL_SCHEME);
            if (!in_array($scheme, ['http', 'https'], true) || parse_url($endpoint, PHP_URL_HOST) === null) {
                throw new InvalidArgumentException('OTEL_EXPORTER_OTLP_ENDPOINT must be an http(s) URL');
            }
        }

        $ratio = $env['OTEL_TRACES_SAMPLER_ARG'] ?? '1.0';
        if (!is_numeric($ratio) || (float) $ratio < 0.0 || (float) $ratio > 1.0) {
            throw new InvalidArgumentException('OTEL_TRACES_SAMPLER_ARG must be a number between 0 and 1');
        }

        $sampler = strtolower(($env['OTEL_TRACES_SAMPLER'] ?? '') !== '' ? $env['OTEL_TRACES_SAMPLER'] : 'parentbased_traceidratio');
        if (!in_array($sampler, self::SAMPLERS, true)) {
            throw new InvalidArgumentException('OTEL_TRACES_SAMPLER must be one of ' . implode(', ', self::SAMPLERS));
        }

        // Short by default: export runs after the response is sent, but it still
        // occupies the php-fpm worker until it finishes or times out.
        $timeout = $env['OTEL_EXPORTER_OTLP_TIMEOUT'] ?? '1000';
        if (!ctype_digit($timeout) || (int) $timeout < 1 || (int) $timeout > 30000) {
            throw new InvalidArgumentException('OTEL_EXPORTER_OTLP_TIMEOUT must be 1-30000 milliseconds');
        }

        return new self(
            otlpEndpoint: $disabled || $endpoint === '' ? null : rtrim($endpoint, '/'),
            serviceName: ($env['OTEL_SERVICE_NAME'] ?? '') !== '' ? $env['OTEL_SERVICE_NAME'] : 'adpl-api',
            serviceVersion: ($env['SERVICE_VERSION'] ?? '') !== '' ? $env['SERVICE_VERSION'] : 'dev',
            environment: ($env['APP_ENV'] ?? '') !== '' ? $env['APP_ENV'] : 'prod',
            sampler: $sampler,
            sampleRatio: (float) $ratio,
            exportTimeoutMs: (int) $timeout,
        );
    }
}
