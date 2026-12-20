<?php

declare(strict_types=1);

namespace App\Auth;

use Closure;
use JsonException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Fetches Entra ID's signing keys (JWKS) over HTTPS and caches them in a
 * file, because php-fpm keeps nothing in memory between requests.
 *
 * - Fresh cache: no network call (default one hour).
 * - Unknown key id in a token: one early reload, at most every 5 minutes,
 *   so key rotation is picked up without letting junk tokens trigger fetches.
 * - Fetch fails: keep using the last good keys and retry after a minute,
 *   so an Entra metadata outage does not take the API down.
 * - Concurrent workers: one fetches under an exclusive file lock; the others
 *   wait for it and then use what it cached, so the limits above hold
 *   across all php-fpm workers.
 */
final class HttpKeySetProvider implements KeySetProvider
{
    private const MIN_REFRESH_INTERVAL = 300;
    private const RETRY_AFTER_FAILURE = 60;
    private const MAX_BYTES = 65536;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param (Closure(): int)|null $clock
     */
    public function __construct(
        private readonly string $uri,
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requests,
        private readonly string $cacheFile,
        private readonly int $ttlSeconds,
        private readonly LoggerInterface $logger,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? time(...);
    }

    public static function defaultCacheFile(string $uri): string
    {
        return sys_get_temp_dir() . '/adpl-jwks-' . hash('sha256', $uri) . '.json';
    }

    public function keys(bool $refresh = false): array
    {
        $cache = $this->readCache();
        if ($cache !== null && !$this->isDue($cache, ($this->clock)(), $refresh)) {
            return JwksParser::parse($cache['jwks']);
        }

        $lock = @fopen($this->cacheFile . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) { // bounded: the holder's fetch times out in seconds
            if ($lock !== false) {
                fclose($lock);
            }
            $this->logger->warning('signing key cache lock unavailable', ['path' => $this->cacheFile . '.lock']);
            if ($cache !== null) {
                // Without the lock, refreshing could stampede: keep the keys we have.
                return JwksParser::parse($cache['jwks']);
            }

            // No keys at all: fetching unlocked beats refusing every request.
            return $this->refresh(null, ($this->clock)());
        }

        try {
            // Decide again under the lock: another worker may have refreshed
            // (or failed and backed off) while we waited.
            $now = ($this->clock)();
            $cache = $this->readCache();
            if ($cache !== null && !$this->isDue($cache, $now, $refresh)) {
                return JwksParser::parse($cache['jwks']);
            }

            return $this->refresh($cache, $now);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @param array{jwks: array<mixed>, attempted_at: int, next_check_at: int} $cache
     */
    private function isDue(array $cache, int $now, bool $refresh): bool
    {
        return $now >= $cache['next_check_at']
            || ($refresh && $now - $cache['attempted_at'] >= self::MIN_REFRESH_INTERVAL);
    }

    /**
     * @param array{jwks: array<mixed>, attempted_at: int, next_check_at: int}|null $cache
     *
     * @return array<string, \Firebase\JWT\Key>
     */
    private function refresh(?array $cache, int $now): array
    {
        try {
            $jwks = $this->fetch();
            $keys = JwksParser::parse($jwks);
            $this->writeCache(['jwks' => $jwks, 'attempted_at' => $now, 'next_check_at' => $now + $this->ttlSeconds]);

            return $keys;
        } catch (Throwable $e) {
            if ($cache === null) {
                $this->logger->error('signing keys unavailable', ['jwks_uri' => $this->uri, 'error' => $e->getMessage()]);
                throw new KeySetUnavailable('Signing keys could not be fetched', 0, $e);
            }
            $this->logger->warning('signing key refresh failed; using cached keys', [
                'jwks_uri' => $this->uri,
                'error' => $e->getMessage(),
            ]);
            $this->writeCache([
                'jwks' => $cache['jwks'],
                'attempted_at' => $now,
                'next_check_at' => $now + self::RETRY_AFTER_FAILURE,
            ]);

            return JwksParser::parse($cache['jwks']);
        }
    }

    /**
     * @return array<mixed>
     */
    private function fetch(): array
    {
        $response = $this->http->sendRequest(
            $this->requests->createRequest('GET', $this->uri)->withHeader('Accept', 'application/json'),
        );
        if ($response->getStatusCode() !== 200) {
            throw new KeySetUnavailable(sprintf('JWKS endpoint returned HTTP %d', $response->getStatusCode()));
        }
        $body = $response->getBody()->read(self::MAX_BYTES + 1);
        if (strlen($body) > self::MAX_BYTES) {
            throw new KeySetUnavailable('JWKS document is too large');
        }
        try {
            $jwks = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new KeySetUnavailable('JWKS document is not valid JSON', 0, $e);
        }
        if (!is_array($jwks)) {
            throw new KeySetUnavailable('JWKS document is not a JSON object');
        }

        return $jwks;
    }

    /**
     * @return array{jwks: array<mixed>, attempted_at: int, next_check_at: int}|null
     */
    private function readCache(): ?array
    {
        $contents = is_readable($this->cacheFile) ? @file_get_contents($this->cacheFile) : false;
        if ($contents === false) {
            return null;
        }
        $cache = json_decode($contents, true, 16);
        if (
            !is_array($cache)
            || !is_array($cache['jwks'] ?? null)
            || !is_int($cache['attempted_at'] ?? null)
            || !is_int($cache['next_check_at'] ?? null)
        ) {
            return null;
        }

        return ['jwks' => $cache['jwks'], 'attempted_at' => $cache['attempted_at'], 'next_check_at' => $cache['next_check_at']];
    }

    /**
     * Atomic replace: concurrent workers never read a half-written file.
     *
     * @param array{jwks: array<mixed>, attempted_at: int, next_check_at: int} $cache
     */
    private function writeCache(array $cache): void
    {
        $temp = @tempnam(dirname($this->cacheFile), 'jwks');
        if ($temp === false) {
            $this->logger->warning('signing key cache is not writable', ['path' => $this->cacheFile]);

            return;
        }
        if (@file_put_contents($temp, json_encode($cache, JSON_THROW_ON_ERROR)) === false || !@rename($temp, $this->cacheFile)) {
            @unlink($temp);
            $this->logger->warning('signing key cache is not writable', ['path' => $this->cacheFile]);
        }
    }
}
