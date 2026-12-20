<?php

declare(strict_types=1);

namespace App\Tests\Unit\Telemetry;

use App\Item\ItemRepository;
use App\Telemetry\TracingItemRepository;
use App\Tests\Unit\Http\ApiTestCase;
use Monolog\Level;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\SDK\Trace\ImmutableSpan;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;

final class TracingTest extends ApiTestCase
{
    private const TRACE_ID = '4bf92f3577b34da6a3ce929d0e0e4736';
    private const PARENT_SPAN_ID = '00f067aa0ba902b7';

    private InMemoryExporter $exporter;
    private ?TracerInterface $tracer = null;

    protected function tracer(): TracerInterface
    {
        if ($this->tracer === null) {
            $this->exporter = new InMemoryExporter();
            $provider = TracerProvider::builder()->addSpanProcessor(new SimpleSpanProcessor($this->exporter))->build();
            $this->tracer = $provider->getTracer('test');
        }

        return $this->tracer;
    }

    protected function repository(): ItemRepository
    {
        return new TracingItemRepository($this->items, $this->tracer(), 'app_test');
    }

    public function testServerSpanIsNamedAfterTheRouteTemplate(): void
    {
        $id = $this->create();
        $this->exporter->getStorage()->exchangeArray([]);

        $this->request('GET', '/v1/items/' . $id);

        $server = $this->spanNamed('GET /v1/items/{id}');
        self::assertSame(SpanKind::KIND_SERVER, $server->getKind());
        self::assertSame('GET', $server->getAttributes()->get('http.request.method'));
        self::assertSame('/v1/items/{id}', $server->getAttributes()->get('http.route'));
        self::assertSame('/v1/items/' . $id, $server->getAttributes()->get('url.path'));
        self::assertSame(200, $server->getAttributes()->get('http.response.status_code'));
        self::assertSame(StatusCode::STATUS_UNSET, $server->getStatus()->getCode());
    }

    public function testContinuesTheCallersTrace(): void
    {
        $this->request('GET', '/v1/items', null, [
            'traceparent' => sprintf('00-%s-%s-01', self::TRACE_ID, self::PARENT_SPAN_ID),
        ]);

        $server = $this->spanNamed('GET /v1/items');
        self::assertSame(self::TRACE_ID, $server->getTraceId());
        self::assertSame(self::PARENT_SPAN_ID, $server->getParentSpanId());
    }

    public function testDuplicateTraceparentHeadersStartANewTrace(): void
    {
        $request = (new \Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', '/v1/items')
            ->withHeader('traceparent', sprintf('00-%s-%s-01', self::TRACE_ID, self::PARENT_SPAN_ID))
            ->withAddedHeader('traceparent', '00-11111111111111111111111111111111-2222222222222222-01');

        $this->handle($request);

        $server = $this->spanNamed('GET /v1/items');
        self::assertNotSame(self::TRACE_ID, $server->getTraceId());
        self::assertSame('0000000000000000', $server->getParentSpanId(), 'root span');
    }

    public function testDatabaseSpanIsAChildOfTheServerSpan(): void
    {
        $this->create();

        $server = $this->spanNamed('POST /v1/items');
        $insert = $this->spanNamed('INSERT items');
        self::assertSame(SpanKind::KIND_CLIENT, $insert->getKind());
        self::assertSame($server->getTraceId(), $insert->getTraceId());
        self::assertSame($server->getSpanId(), $insert->getParentSpanId());
        self::assertSame('postgresql', $insert->getAttributes()->get('db.system.name'));
        self::assertSame('items', $insert->getAttributes()->get('db.collection.name'));
        self::assertSame('INSERT', $insert->getAttributes()->get('db.operation.name'));
        self::assertSame('app_test', $insert->getAttributes()->get('db.namespace'));
    }

    public function testHealthProbesAreNotTraced(): void
    {
        $this->request('GET', '/healthz');
        $this->request('GET', '/readyz');

        self::assertSame([], $this->exporter->getSpans());
    }

    public function testUnmatchedRoutesKeepALowCardinalityName(): void
    {
        $this->request('GET', '/no/such/path/123');

        $server = $this->spanNamed('GET');
        self::assertNull($server->getAttributes()->get('http.route'));
        self::assertSame(404, $server->getAttributes()->get('http.response.status_code'));
        self::assertSame(StatusCode::STATUS_UNSET, $server->getStatus()->getCode(), '4xx is not a server error');
    }

    public function testServerErrorsMarkSpansAndCorrelateLogs(): void
    {
        $this->items->failNext = true;

        $this->request('GET', '/v1/items');

        $server = $this->spanNamed('GET /v1/items');
        self::assertSame(StatusCode::STATUS_ERROR, $server->getStatus()->getCode());
        self::assertSame('500', $server->getAttributes()->get('error.type'));
        self::assertContains('exception', array_map(static fn ($event): string => $event->getName(), $server->getEvents()));

        $select = $this->spanNamed('SELECT items');
        self::assertSame(StatusCode::STATUS_ERROR, $select->getStatus()->getCode());
        self::assertSame(\RuntimeException::class, $select->getAttributes()->get('error.type'));

        $records = array_values(array_filter(
            $this->logs->getRecords(),
            static fn ($record): bool => $record->level === Level::Error,
        ));
        self::assertCount(1, $records);
        self::assertSame($server->getTraceId(), $records[0]->extra['trace_id'] ?? null);
        self::assertSame($server->getSpanId(), $records[0]->extra['span_id'] ?? null);
    }

    public function testQueryStringIsNotRecordedInAttributes(): void
    {
        $this->request('GET', '/v1/items?limit=2&cursor=secret-looking-value');

        $server = $this->spanNamed('GET /v1/items');
        foreach ($server->getAttributes()->toArray() as $value) {
            self::assertStringNotContainsString('secret-looking-value', (string) json_encode($value));
        }
    }

    private function create(): string
    {
        $response = $this->requestJson('POST', '/v1/items', ['name' => 'traced']);
        $id = self::json($response)['id'] ?? null;
        self::assertIsString($id);

        return $id;
    }

    private function spanNamed(string $name): ImmutableSpan
    {
        foreach ($this->exporter->getSpans() as $span) {
            if ($span instanceof ImmutableSpan && $span->getName() === $name) {
                return $span;
            }
        }
        $names = array_map(static fn ($span): string => $span instanceof ImmutableSpan ? $span->getName() : '?', $this->exporter->getSpans());
        self::fail(sprintf('No span named "%s"; got: %s', $name, implode(', ', $names)));
    }
}
