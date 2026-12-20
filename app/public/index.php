<?php

declare(strict_types=1);

use App\Auth\AuthConfig;
use App\Auth\FileKeySetProvider;
use App\Auth\HttpKeySetProvider;
use App\Auth\TokenVerifier;
use App\Config;
use App\Database\Database;
use App\Database\PdoDatabaseHealth;
use App\Item\PdoItemRepository;
use App\Kernel;
use App\LoggerFactory;
use App\Telemetry\TelemetryConfig;
use App\Telemetry\TracerProviderFactory;
use App\Telemetry\TracingItemRepository;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

try {
    $config = Config::fromArray(getenv());
    $telemetry = TelemetryConfig::fromArray(getenv());
    $auth = AuthConfig::fromArray(getenv());
} catch (InvalidArgumentException $e) {
    // Misconfiguration: fail loudly in the logs, generically to the client.
    LoggerFactory::create('error')->critical('invalid configuration', ['message' => $e->getMessage()]);
    http_response_code(500);
    header('Content-Type: application/problem+json');
    echo '{"type":"about:blank","title":"Internal Server Error","status":500}';
    exit;
}

$logger = LoggerFactory::create($config->logLevel);
$tracerProvider = TracerProviderFactory::create($telemetry, $logger);
$tracer = $tracerProvider->getTracer('adpl-api');
$database = new Database($config);
$items = new TracingItemRepository(new PdoItemRepository($database), $tracer, $config->dbName);

$keySet = $auth->jwksFile !== null
    ? new FileKeySetProvider($auth->jwksFile)
    : new HttpKeySetProvider(
        $auth->jwksUri ?? '',
        // Short timeouts and no redirects: the key endpoint is fixed by config.
        new Client(['timeout' => 3, 'connect_timeout' => 2, 'http_errors' => false, 'allow_redirects' => false]),
        new HttpFactory(),
        HttpKeySetProvider::defaultCacheFile($auth->jwksUri ?? ''),
        $auth->jwksCacheSeconds,
        $logger,
    );

Kernel::create(
    $items,
    new PdoDatabaseHealth($database, $logger),
    $logger,
    $tracer,
    new TokenVerifier($auth, $keySet),
)->run();

// Send the response to the client first, then export spans, so telemetry
// never adds latency to the request.
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}
$tracerProvider->shutdown();
