<?php

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\HttpKeySetProvider;
use App\Auth\KeySetUnavailable;
use App\Tests\Support\TestTokens;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

final class HttpKeySetProviderTest extends TestCase
{
    private const URI = 'https://login.microsoftonline.com/tenant/discovery/v2.0/keys';

    private MockHandler $responses;
    private string $cacheFile;
    private int $now = 1_800_000_000;
    private TestHandler $logs;

    protected function setUp(): void
    {
        $this->responses = new MockHandler();
        $this->cacheFile = sys_get_temp_dir() . '/adpl-jwks-test-' . bin2hex(random_bytes(6)) . '.json';
        $this->logs = new TestHandler();
    }

    protected function tearDown(): void
    {
        @unlink($this->cacheFile);
        @unlink($this->cacheFile . '.lock');
    }

    public function testFetchesOnceThenServesFromCache(): void
    {
        $this->responses->append($this->jwksResponse(['key-1']));

        self::assertArrayHasKey('key-1', $this->provider()->keys());
        $this->now += 3599;
        self::assertArrayHasKey('key-1', $this->provider()->keys(), 'a new worker reads the shared cache file');
        self::assertSame(0, $this->responses->count(), 'exactly one HTTP request');
    }

    public function testRefetchesWhenTheCacheExpires(): void
    {
        $this->responses->append($this->jwksResponse(['key-1']), $this->jwksResponse(['key-2']));

        $this->provider()->keys();
        $this->now += 3600;

        self::assertSame(['key-2'], array_keys($this->provider()->keys()));
    }

    public function testRefreshForUnknownKeysIsRateLimited(): void
    {
        $this->responses->append($this->jwksResponse(['key-1']), $this->jwksResponse(['key-1', 'key-2']));
        $this->provider()->keys();

        $this->now += 299;
        self::assertSame(['key-1'], array_keys($this->provider()->keys(refresh: true)), 'too soon: no fetch');

        $this->now += 1;
        self::assertSame(['key-1', 'key-2'], array_keys($this->provider()->keys(refresh: true)));
    }

    public function testOutageServesCachedKeysAndRetriesAfterAMinute(): void
    {
        $this->responses->append(
            $this->jwksResponse(['key-1']),
            new ConnectException('down', new Request('GET', self::URI)),
            $this->jwksResponse(['key-2']),
        );
        $this->provider()->keys();
        $this->now += 3600;

        self::assertSame(['key-1'], array_keys($this->provider()->keys()), 'stale keys beat an outage');
        self::assertTrue($this->logs->hasWarningThatContains('using cached keys'));

        $this->now += 59;
        self::assertSame(['key-1'], array_keys($this->provider()->keys()), 'no retry storm');
        $this->now += 1;
        self::assertSame(['key-2'], array_keys($this->provider()->keys()));
    }

    public function testAWorkerThatWaitedForTheLockUsesTheOtherWorkersResult(): void
    {
        $this->responses->append($this->jwksResponse(['key-1']));
        $this->provider()->keys();
        $this->now += 3600;

        // A second process plays the worker that is already refreshing: it
        // holds the lock, writes a fresh cache, then releases the lock.
        $fresh = json_encode([
            'jwks' => TestTokens::jwks(['key-2']),
            'attempted_at' => $this->now,
            'next_check_at' => $this->now + 3600,
        ], JSON_THROW_ON_ERROR);
        $script = sprintf(
            '$l = fopen(%s, "c"); flock($l, LOCK_EX); echo "locked\n"; usleep(300000);'
            . ' file_put_contents(%s, %s); flock($l, LOCK_UN);',
            var_export($this->cacheFile . '.lock', true),
            var_export($this->cacheFile, true),
            var_export($fresh, true),
        );
        $process = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        self::assertSame("locked\n", fgets($pipes[1]));

        $this->responses->append($this->jwksResponse(['key-3']));
        $keys = $this->provider()->keys(); // blocks until the other process is done

        fclose($pipes[1]);
        proc_close($process);
        self::assertSame(['key-2'], array_keys($keys), 'used the other worker\'s result');
        self::assertSame(1, $this->responses->count(), 'and did not fetch again');
    }

    public function testNoCacheAndNoEndpointIsUnavailable(): void
    {
        $this->responses->append(new Response(500));

        $this->expectException(KeySetUnavailable::class);
        $this->provider()->keys();
    }

    public function testRejectsOversizedDocuments(): void
    {
        $this->responses->append(new Response(200, [], str_repeat(' ', 70000) . '{}'));

        $this->expectException(KeySetUnavailable::class);
        $this->provider()->keys();
    }

    public function testGarbageCacheFileIsIgnored(): void
    {
        file_put_contents($this->cacheFile, '{"jwks": "nope"}');
        $this->responses->append($this->jwksResponse(['key-1']));

        self::assertArrayHasKey('key-1', $this->provider()->keys());
    }

    private function provider(): HttpKeySetProvider
    {
        return new HttpKeySetProvider(
            self::URI,
            new Client(['handler' => HandlerStack::create($this->responses), 'http_errors' => false]),
            new HttpFactory(),
            $this->cacheFile,
            3600,
            new Logger('test', [$this->logs]),
            fn (): int => $this->now,
        );
    }

    /**
     * @param list<string> $kids
     */
    private function jwksResponse(array $kids): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode(TestTokens::jwks($kids), JSON_THROW_ON_ERROR));
    }
}
