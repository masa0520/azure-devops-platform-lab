<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Config;
use App\Database\Database;
use App\Database\Migrator;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Runs against a real PostgreSQL (the app_test database in Compose).
 * Skipped when no database is configured, so unit runs stay self-contained.
 */
abstract class DatabaseTestCase extends TestCase
{
    private static ?Database $database = null;

    protected static function database(): Database
    {
        if (self::$database === null) {
            if (getenv('DB_HOST') === false) {
                self::markTestSkipped('DB_HOST not set; run via `make test`.');
            }
            $config = Config::fromArray(getenv());
            if ($config->appEnv !== 'test' || !str_ends_with($config->dbName, '_test')) {
                self::fail('Refusing to run integration tests outside a *_test database with APP_ENV=test.');
            }
            self::$database = new Database($config);
            (new Migrator(self::$database->connection(), dirname(__DIR__, 2) . '/migrations'))->migrate();
        }

        return self::$database;
    }

    protected static function pdo(): PDO
    {
        return self::database()->connection();
    }
}
