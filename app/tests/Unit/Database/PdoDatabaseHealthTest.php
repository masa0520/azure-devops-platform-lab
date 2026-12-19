<?php

declare(strict_types=1);

namespace App\Tests\Unit\Database;

use App\Config;
use App\Database\Database;
use App\Database\PdoDatabaseHealth;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

final class PdoDatabaseHealthTest extends TestCase
{
    #[RequiresPhpExtension('pdo_pgsql')]
    public function testUnreachableDatabaseLogsSqlStateWithoutConnectionDetails(): void
    {
        // Port 1 on loopback refuses immediately: a real connection failure, no network needed.
        $config = Config::fromArray([
            'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_NAME' => 'app',
            'DB_USER' => 'probe-user', 'DB_PASSWORD' => 'x', 'DB_SSLMODE' => 'disable',
        ]);
        $logs = new TestHandler();

        $healthy = (new PdoDatabaseHealth(new Database($config), new Logger('test', [$logs])))->isHealthy();

        self::assertFalse($healthy);
        $records = $logs->getRecords();
        self::assertCount(1, $records);
        self::assertSame(['sqlstate' => '08006'], $records[0]->context);
        self::assertStringNotContainsString('probe-user', json_encode($records[0]->toArray(), JSON_THROW_ON_ERROR));
    }

    #[DataProvider('exceptions')]
    public function testExtractsSqlState(PDOException $exception, ?string $expected): void
    {
        self::assertSame($expected, PdoDatabaseHealth::sqlState($exception));
    }

    /** @return iterable<string, array{PDOException, ?string}> */
    public static function exceptions(): iterable
    {
        $withErrorInfo = new PDOException('query failed');
        $withErrorInfo->errorInfo = ['57014', 7, 'canceling statement due to statement timeout'];

        yield 'from errorInfo' => [$withErrorInfo, '57014'];
        yield 'from message' => [new PDOException('SQLSTATE[08006] [7] connection to server failed'), '08006'];
        yield 'none available' => [new PDOException('something else'), null];
    }
}
