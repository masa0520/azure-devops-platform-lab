<?php

declare(strict_types=1);

use App\Config;
use App\Database\Database;
use App\Database\PdoDatabaseHealth;
use App\Item\PdoItemRepository;
use App\Kernel;
use App\LoggerFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

try {
    $config = Config::fromArray(getenv());
} catch (InvalidArgumentException $e) {
    // Misconfiguration: fail loudly in the logs, generically to the client.
    LoggerFactory::create('error')->critical('invalid configuration', ['message' => $e->getMessage()]);
    http_response_code(500);
    header('Content-Type: application/problem+json');
    echo '{"type":"about:blank","title":"Internal Server Error","status":500}';
    exit;
}

$logger = LoggerFactory::create($config->logLevel);
$database = new Database($config);

Kernel::create(new PdoItemRepository($database), new PdoDatabaseHealth($database, $logger), $logger)->run();
