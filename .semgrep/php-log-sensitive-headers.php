<?php
// Test fixture for `semgrep --test`. Never executed.

function logsAllHeaders($logger, $request): void
{
    // ruleid: php-log-sensitive-headers
    $logger->info('request', ['headers' => $request->getHeaders()]);
}

function logsAuthorization($logger, $request): void
{
    // ruleid: php-log-sensitive-headers
    $logger->warning('auth failed', ['token' => $request->getHeaderLine('Authorization')]);
}

function logsSafeFields($logger, $request): void
{
    // ok: php-log-sensitive-headers
    $logger->info('request', ['method' => $request->getMethod(), 'agent' => $request->getHeaderLine('User-Agent')]);
}
