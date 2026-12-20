<?php

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Auth\TokenVerifier;
use App\Item\ItemRepository;
use App\Kernel;
use App\Telemetry\TraceContextProcessor;
use App\Tests\Support\FakeDatabaseHealth;
use App\Tests\Support\InMemoryKeySetProvider;
use App\Tests\Support\InMemoryItemRepository;
use App\Tests\Support\TestTokens;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use OpenTelemetry\API\Trace\NoopTracerProvider;
use OpenTelemetry\API\Trace\TracerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

abstract class ApiTestCase extends TestCase
{
    protected InMemoryItemRepository $items;
    protected FakeDatabaseHealth $health;
    protected TestHandler $logs;
    protected InMemoryKeySetProvider $keySet;
    /** Sent as the bearer token unless a test sets its own Authorization header; null sends none. */
    protected ?string $token;
    /** @var App<ContainerInterface|null> */
    private App $app;

    protected function setUp(): void
    {
        $this->items = new InMemoryItemRepository();
        $this->health = new FakeDatabaseHealth();
        $this->logs = new TestHandler();
        $this->keySet = new InMemoryKeySetProvider(TestTokens::jwks());
        $this->token = TestTokens::token();
        $logger = new Logger('test', [$this->logs], [new TraceContextProcessor()]);
        $this->app = Kernel::create(
            $this->repository(),
            $this->health,
            $logger,
            $this->tracer(),
            new TokenVerifier(TestTokens::config(), $this->keySet),
        );
    }

    /** Override to decorate the repository (e.g. with tracing). */
    protected function repository(): ItemRepository
    {
        return $this->items;
    }

    /** Override to observe spans; the default exports nothing. */
    protected function tracer(): TracerInterface
    {
        return (new NoopTracerProvider())->getTracer('test');
    }

    /**
     * @param array<string, string> $headers
     */
    protected function request(string $method, string $uri, ?string $body = null, array $headers = []): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, $uri);
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $request = $request->withQueryParams($query);

        if ($body !== null) {
            $headers += ['Content-Type' => 'application/json'];
            $request = $request->withBody((new StreamFactory())->createStream($body));
        }
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $this->handle($request);
    }

    protected function handle(\Psr\Http\Message\ServerRequestInterface $request): ResponseInterface
    {
        if ($this->token !== null && !$request->hasHeader('Authorization')) {
            $request = $request->withHeader('Authorization', 'Bearer ' . $this->token);
        }

        return $this->app->handle($request);
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function requestJson(string $method, string $uri, array $data): ResponseInterface
    {
        return $this->request($method, $uri, json_encode($data, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<mixed>
     */
    protected static function json(ResponseInterface $response): array
    {
        $decoded = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    protected static function assertProblem(ResponseInterface $response, int $status): void
    {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        $body = self::json($response);
        self::assertSame($status, $body['status']);
        self::assertSame('about:blank', $body['type']);
    }
}
