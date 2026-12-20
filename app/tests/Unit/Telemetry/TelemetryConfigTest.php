<?php

declare(strict_types=1);

namespace App\Tests\Unit\Telemetry;

use App\Telemetry\TelemetryConfig;
use App\Telemetry\TracerProviderFactory;
use InvalidArgumentException;
use OpenTelemetry\SDK\Trace\NoopTracerProvider;
use OpenTelemetry\SDK\Trace\TracerProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TelemetryConfigTest extends TestCase
{
    public function testTracingIsOffWithoutAnEndpoint(): void
    {
        $config = TelemetryConfig::fromArray([]);

        self::assertNull($config->otlpEndpoint);
        self::assertInstanceOf(NoopTracerProvider::class, TracerProviderFactory::create($config));
    }

    public function testReadsStandardVariables(): void
    {
        $config = TelemetryConfig::fromArray([
            'OTEL_EXPORTER_OTLP_ENDPOINT' => 'http://otel-collector:4318/',
            'OTEL_SERVICE_NAME' => 'svc',
            'SERVICE_VERSION' => '1.2.3',
            'APP_ENV' => 'dev',
            'OTEL_TRACES_SAMPLER_ARG' => '0.2',
            'OTEL_EXPORTER_OTLP_TIMEOUT' => '500',
        ]);

        self::assertSame('http://otel-collector:4318', $config->otlpEndpoint, 'trailing slash removed');
        self::assertSame('svc', $config->serviceName);
        self::assertSame('1.2.3', $config->serviceVersion);
        self::assertSame('dev', $config->environment);
        self::assertSame(0.2, $config->sampleRatio);
        self::assertSame(500, $config->exportTimeoutMs);
        self::assertInstanceOf(TracerProvider::class, TracerProviderFactory::create($config));
    }

    public function testSamplerDefaultsAndStandardNames(): void
    {
        self::assertSame('parentbased_traceidratio', TelemetryConfig::fromArray([])->sampler);
        self::assertSame(1000, TelemetryConfig::fromArray([])->exportTimeoutMs);

        foreach (TelemetryConfig::SAMPLERS as $name) {
            $config = TelemetryConfig::fromArray([
                'OTEL_EXPORTER_OTLP_ENDPOINT' => 'http://otel-collector:4318',
                'OTEL_TRACES_SAMPLER' => strtoupper($name),
            ]);
            self::assertSame($name, $config->sampler);
            self::assertInstanceOf(TracerProvider::class, TracerProviderFactory::create($config));
        }
    }

    public function testAlwaysOffRecordsNothing(): void
    {
        $config = TelemetryConfig::fromArray([
            'OTEL_EXPORTER_OTLP_ENDPOINT' => 'http://otel-collector:4318',
            'OTEL_TRACES_SAMPLER' => 'always_off',
        ]);

        $span = TracerProviderFactory::create($config)->getTracer('t')->spanBuilder('s')->startSpan();

        self::assertFalse($span->isRecording());
        $span->end();
    }

    public function testSdkCanBeDisabledExplicitly(): void
    {
        $config = TelemetryConfig::fromArray([
            'OTEL_EXPORTER_OTLP_ENDPOINT' => 'http://otel-collector:4318',
            'OTEL_SDK_DISABLED' => 'true',
        ]);

        self::assertNull($config->otlpEndpoint);
    }

    /**
     * @param array<string, string> $env
     */
    #[DataProvider('invalid')]
    public function testRejectsInvalidValues(array $env): void
    {
        $this->expectException(InvalidArgumentException::class);
        TelemetryConfig::fromArray($env);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function invalid(): iterable
    {
        yield 'endpoint without scheme' => [['OTEL_EXPORTER_OTLP_ENDPOINT' => 'otel-collector:4318']];
        yield 'endpoint with other scheme' => [['OTEL_EXPORTER_OTLP_ENDPOINT' => 'file:///etc/passwd']];
        yield 'ratio above one' => [['OTEL_TRACES_SAMPLER_ARG' => '1.5']];
        yield 'ratio not numeric' => [['OTEL_TRACES_SAMPLER_ARG' => 'half']];
        yield 'unknown sampler' => [['OTEL_TRACES_SAMPLER' => 'jaeger_remote']];
        yield 'timeout zero' => [['OTEL_EXPORTER_OTLP_TIMEOUT' => '0']];
        yield 'timeout not integer' => [['OTEL_EXPORTER_OTLP_TIMEOUT' => '2s']];
    }
}
