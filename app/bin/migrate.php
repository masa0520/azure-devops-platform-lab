<?php

declare(strict_types=1);

use App\Config;
use App\Database\Database;
use App\Database\Migrator;
use App\LoggerFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

$logger = LoggerFactory::create('info');

try {
    $config = Config::fromArray(getenv());
    $migrator = new Migrator((new Database($config))->connection(), dirname(__DIR__) . '/migrations');
    $applied = $migrator->migrate();
    $logger->info('migrations complete', ['applied' => $applied]);
    exit(0);
} catch (Throwable $e) {
    $previous = $e->getPrevious();
    $logger->error('migration failed', [
        'exception_class' => $e::class,
        'message' => $e->getMessage(),
        'cause' => $previous === null ? null : $previous->getMessage(),
    ]);
    exit(1);
}
