<?php

declare(strict_types=1);

namespace App\Tests\Unit\Http;

final class HealthTest extends ApiTestCase
{
    public function testLivenessDoesNotDependOnTheDatabase(): void
    {
        $this->health->healthy = false;

        $response = $this->request('GET', '/healthz');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'ok'], self::json($response));
    }

    public function testReadinessReportsHealthyDatabase(): void
    {
        $response = $this->request('GET', '/readyz');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], self::json($response));
    }

    public function testReadinessFailsWhenDatabaseIsDown(): void
    {
        $this->health->healthy = false;

        $response = $this->request('GET', '/readyz');

        self::assertSame(503, $response->getStatusCode());
        self::assertSame(['status' => 'unavailable', 'checks' => ['database' => 'fail']], self::json($response));
    }

    public function testEveryResponseCarriesBaselineHeaders(): void
    {
        foreach (['/healthz', '/does-not-exist'] as $path) {
            $response = $this->request('GET', $path);
            self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'), $path);
            self::assertSame('no-store', $response->getHeaderLine('Cache-Control'), $path);
        }
    }
}
