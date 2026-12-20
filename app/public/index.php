<?php

declare(strict_types=1);

use App\Config;
use App\Database\Database;
use App\Database\PdoDatabaseHealth;
use App\Item\PdoItemRepository;
use App\Kernel;
use App\LoggerFactory;
use App\Telemetry\TelemetryConfig;
use App\Telemetry\TracerProviderFactory;
use App\Telemetry\TracingItemRepository;

require dirname(__DIR__) . '/vendor/autoload.php';

try {
    $config = Config::fromArray(getenv());
    $telemetry = TelemetryConfig::fromArray(getenv());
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

Kernel::create($items, new PdoDatabaseHealth($database, $logger), $logger, $tracer)->run();

// Send the response to the client first, then export spans, so telemetry
// never adds latency to the request.
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}
$tracerProvider->shutdown();
