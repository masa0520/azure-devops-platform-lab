<?php

declare(strict_types=1);

namespace App\Telemetry;

use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\TracerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Outermost middleware: one SERVER span per request, continuing the caller's
 * trace when a W3C traceparent header is present.
 *
 * Attributes follow the OpenTelemetry HTTP semantic conventions. The query
 * string, headers and bodies are deliberately not recorded.
 */
final class TracingMiddleware implements MiddlewareInterface
{
    /**
     * Health probes are not traced: Container Apps calls them every few
     * seconds per replica, which would mostly add noise and ingestion cost.
     */
    public const UNTRACED_PATHS = ['/healthz', '/readyz'];

    public function __construct(private readonly TracerInterface $tracer)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (in_array($request->getUri()->getPath(), self::UNTRACED_PATHS, true)) {
            return $handler->handle($request);
        }

        $parent = TraceContextPropagator::getInstance()->extract(
            $request->getHeaders(),
            HeaderGetter::instance(),
        );

        $method = $request->getMethod();
        $span = $this->tracer->spanBuilder($method !== '' ? $method : 'HTTP')
            ->setParent($parent)
            ->setSpanKind(SpanKind::KIND_SERVER)
            ->setAttribute('http.request.method', $method)
            ->setAttribute('url.path', $request->getUri()->getPath())
            ->setAttribute('url.scheme', $request->getUri()->getScheme() !== '' ? $request->getUri()->getScheme() : 'http')
            ->startSpan();
        $scope = $span->activate();

        try {
            $response = $handler->handle($request);
            $status = $response->getStatusCode();
            $span->setAttribute('http.response.status_code', $status);
            if ($status >= 500) {
                // Server spans: only 5xx is an error; 4xx is the client's problem.
                $span->setStatus(StatusCode::STATUS_ERROR);
                $span->setAttribute('error.type', (string) $status);
            }

            return $response;
        } catch (Throwable $e) {
            $span->recordException($e);
            $span->setStatus(StatusCode::STATUS_ERROR);
            $span->setAttribute('error.type', $e::class);
            throw $e;
        } finally {
            $scope->detach();
            $span->end();
        }
    }
}
