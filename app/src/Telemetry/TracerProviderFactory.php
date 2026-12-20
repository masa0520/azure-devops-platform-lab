<?php

declare(strict_types=1);

namespace App\Telemetry;

use OpenTelemetry\API\LoggerHolder;
use OpenTelemetry\Contrib\Otlp\ContentTypes;
use OpenTelemetry\Contrib\Otlp\OtlpHttpTransportFactory;
use OpenTelemetry\Contrib\Otlp\SpanExporter;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Resource\ResourceInfo;
use OpenTelemetry\SDK\Trace\NoopTracerProvider;
use OpenTelemetry\SDK\Trace\Sampler\AlwaysOffSampler;
use OpenTelemetry\SDK\Trace\Sampler\AlwaysOnSampler;
use OpenTelemetry\SDK\Trace\Sampler\ParentBased;
use OpenTelemetry\SDK\Trace\Sampler\TraceIdRatioBasedSampler;
use OpenTelemetry\SDK\Trace\SpanProcessor\BatchSpanProcessor;
use OpenTelemetry\SDK\Trace\SamplerInterface;
use OpenTelemetry\SDK\Trace\TracerProvider;
use OpenTelemetry\SDK\Trace\TracerProviderInterface;
use Psr\Log\LoggerInterface;

/**
 * Builds the SDK explicitly instead of relying on environment autoloading,
 * so what is exported, where, and how often is visible in code.
 *
 * php-fpm shares nothing between requests, so the provider lives for one
 * request: spans are batched per request and exported after the response is
 * sent. Cross-request batching is the job of the collector next to the app
 * (local Collector; Container Apps managed OpenTelemetry agent).
 *
 * OTLP over HTTP with JSON: no gRPC or protobuf extension needed in the image.
 * Locally the target is the OpenTelemetry Collector; in Container Apps it is
 * the environment's managed OpenTelemetry agent.
 */
final class TracerProviderFactory
{
    /**
     * @param LoggerInterface|null $logger receives the SDK's own diagnostics
     *                                     (e.g. export failures) as JSON log
     *                                     lines instead of multi-line PHP
     *                                     error_log output
     */
    public static function create(TelemetryConfig $config, ?LoggerInterface $logger = null): TracerProviderInterface
    {
        if ($logger !== null) {
            LoggerHolder::set($logger);
        }

        if ($config->otlpEndpoint === null) {
            return new NoopTracerProvider();
        }

        $transport = (new OtlpHttpTransportFactory())->create(
            $config->otlpEndpoint . '/v1/traces',
            ContentTypes::JSON,
            timeout: $config->exportTimeoutMs / 1000,
            // One attempt: under php-fpm the exporter is created per request,
            // so retries would only hold the worker longer during an outage.
            maxRetries: 0,
        );

        return TracerProvider::builder()
            ->addSpanProcessor(BatchSpanProcessor::builder(new SpanExporter($transport))->build())
            ->setSampler(self::sampler($config))
            ->setResource(ResourceInfo::create(Attributes::create([
                'service.name' => $config->serviceName,
                'service.version' => $config->serviceVersion,
                'deployment.environment.name' => $config->environment,
            ])))
            ->build();
    }

    /** The standard OTEL_TRACES_SAMPLER values. */
    private static function sampler(TelemetryConfig $config): SamplerInterface
    {
        $ratio = new TraceIdRatioBasedSampler($config->sampleRatio);

        return match ($config->sampler) {
            'always_on' => new AlwaysOnSampler(),
            'always_off' => new AlwaysOffSampler(),
            'traceidratio' => $ratio,
            'parentbased_always_on' => new ParentBased(new AlwaysOnSampler()),
            'parentbased_always_off' => new ParentBased(new AlwaysOffSampler()),
            // Default: follow the caller's decision, sample new traces by ratio.
            default => new ParentBased($ratio),
        };
    }
}
