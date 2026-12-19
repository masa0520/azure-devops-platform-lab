<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Config;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    private const VALID = [
        'DB_HOST' => 'db',
        'DB_NAME' => 'app',
        'DB_USER' => 'app',
        'DB_PASSWORD' => 'x',
    ];

    public function testSecureDefaults(): void
    {
        $config = Config::fromArray(self::VALID);

        self::assertSame('prod', $config->appEnv);
        self::assertSame(5432, $config->dbPort);
        self::assertSame('require', $config->dbSslMode);
        self::assertSame('info', $config->logLevel);
    }

    public function testReadsAllValues(): void
    {
        $config = Config::fromArray(self::VALID + [
            'APP_ENV' => 'local', 'DB_PORT' => '6543', 'DB_SSLMODE' => 'disable', 'LOG_LEVEL' => 'DEBUG',
        ]);

        self::assertSame('local', $config->appEnv);
        self::assertSame(6543, $config->dbPort);
        self::assertSame('disable', $config->dbSslMode);
        self::assertSame('debug', $config->logLevel);
    }

    #[DataProvider('missingKeys')]
    public function testRequiredValuesMustBePresent(string $key): void
    {
        $env = self::VALID;
        unset($env[$key]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($key);
        Config::fromArray($env);
    }

    /** @return iterable<array{string}> */
    public static function missingKeys(): iterable
    {
        foreach (array_keys(self::VALID) as $key) {
            yield $key => [$key];
        }
    }

    /**
     * @param array<string, string> $override
     */
    #[DataProvider('invalidValues')]
    public function testRejectsInvalidValues(array $override): void
    {
        $this->expectException(InvalidArgumentException::class);
        Config::fromArray($override + self::VALID);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function invalidValues(): iterable
    {
        yield 'port not numeric' => [['DB_PORT' => '54a']];
        yield 'port zero' => [['DB_PORT' => '0']];
        yield 'port too large' => [['DB_PORT' => '70000']];
        yield 'bad sslmode' => [['DB_SSLMODE' => 'off']];
        yield 'bad log level' => [['LOG_LEVEL' => 'verbose']];
        yield 'empty required value' => [['DB_HOST' => '']];
    }
}
