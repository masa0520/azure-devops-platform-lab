<?php

declare(strict_types=1);

namespace App\Tests\Unit\Telemetry;

use App\Telemetry\TraceContextProcessor;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use PHPUnit\Framework\TestCase;

final class TraceContextProcessorTest extends TestCase
{
    public function testAddsIdsOnlyInsideASpan(): void
    {
        $logs = new TestHandler();
        $logger = new Logger('test', [$logs], [new TraceContextProcessor()]);
        $tracer = TracerProvider::builder()->addSpanProcessor(new SimpleSpanProcessor(new InMemoryExporter()))->build()->getTracer('test');

        $logger->info('outside');
        $span = $tracer->spanBuilder('work')->startSpan();
        $scope = $span->activate();
        $logger->info('inside');
        $scope->detach();
        $span->end();

        [$outside, $inside] = $logs->getRecords();
        self::assertArrayNotHasKey('trace_id', $outside->extra);
        self::assertSame($span->getContext()->getTraceId(), $inside->extra['trace_id']);
        self::assertSame($span->getContext()->getSpanId(), $inside->extra['span_id']);
    }
}
