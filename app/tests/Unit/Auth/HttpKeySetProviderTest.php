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
        is_dir($this->cacheFile . '.lock') ? @rmdir($this->cacheFile . '.lock') : @unlink($this->cacheFile . '.lock');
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

        $keys = $this->whileAnotherWorkerRefreshes(['key-2'], fn (): array => $this->provider()->keys());

        self::assertSame(['key-2'], array_keys($keys), 'used the other worker\'s result');
        self::assertSame(1, $this->responses->count(), 'and did not fetch again');
    }

    public function testFirstEverFetchIsNotRepeatedByWorkersThatWaited(): void
    {
        // No cache yet: the very first requests after a deploy all want keys.
        $keys = $this->whileAnotherWorkerRefreshes(['key-2'], fn (): array => $this->provider()->keys());

        self::assertSame(['key-2'], array_keys($keys));
        self::assertSame(1, $this->responses->count(), 'no fetch of our own');
    }

    public function testUnknownKeyRefreshInTheSameSecondIsNotRepeated(): void
    {
        $this->responses->append($this->jwksResponse(['key-1']));
        $this->provider()->keys();
        $this->now += 300; // reload allowed again

        // The other worker refreshes "now"; this one asked for a refresh too.
        $keys = $this->whileAnotherWorkerRefreshes(['key-1', 'key-2'], fn (): array => $this->provider()->keys(refresh: true));

        self::assertSame(['key-1', 'key-2'], array_keys($keys));
        self::assertSame(1, $this->responses->count());
    }

    public function testWithoutTheLockCachedKeysAreKeptInsteadOfRefreshing(): void
    {
        $this->responses->append($this->jwksResponse(['key-1']));
        $this->provider()->keys();
        $this->now += 3600;
        unlink($this->cacheFile . '.lock'); // created by the first fetch
        mkdir($this->cacheFile . '.lock'); // a directory: fopen() fails

        self::assertSame(['key-1'], array_keys($this->provider()->keys()));
        self::assertTrue($this->logs->hasWarningThatContains('lock unavailable'));
        self::assertSame(0, $this->responses->count(), 'no unlocked fetch');
    }

    public function testWithoutTheLockAndWithoutKeysItStillFetches(): void
    {
        mkdir($this->cacheFile . '.lock');
        $this->responses->append($this->jwksResponse(['key-1']));

        self::assertSame(['key-1'], array_keys($this->provider()->keys()));
    }

    /**
     * Runs $call while a second process holds the refresh lock and then
     * writes a fresh cache with $kids, as a concurrently refreshing php-fpm
     * worker would. One extra HTTP response is queued: if $call fetches it
     * anyway, the response count shows it.
     *
     * @param list<string>            $kids
     * @param callable(): array<mixed> $call
     *
     * @return array<mixed>
     */
    private function whileAnotherWorkerRefreshes(array $kids, callable $call): array
    {
        $fresh = json_encode([
            'jwks' => TestTokens::jwks($kids),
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

        $this->responses->append($this->jwksResponse(['key-from-own-fetch']));
        try {
            return $call(); // blocks until the other process releases the lock
        } finally {
            fclose($pipes[1]);
            proc_close($process);
        }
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
