<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Database\Migrator;
use RuntimeException;

/** Uses its own schema and migration files, so the real schema is untouched. */
final class MigratorTest extends DatabaseTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $pdo = self::pdo();
        $pdo->exec('DROP SCHEMA IF EXISTS migrator_test CASCADE');
        $pdo->exec('CREATE SCHEMA migrator_test');
        $pdo->exec('SET search_path TO migrator_test');

        $this->directory = sys_get_temp_dir() . '/migrations-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        file_put_contents($this->directory . '/0001_first.sql', 'CREATE TABLE first (id int);');
        file_put_contents($this->directory . '/0002_second.sql', 'CREATE TABLE second (id int);');
        file_put_contents($this->directory . '/README.md', 'ignored: not a migration');
    }

    protected function tearDown(): void
    {
        $pdo = self::pdo();
        $pdo->exec('SET search_path TO public');
        $pdo->exec('DROP SCHEMA IF EXISTS migrator_test CASCADE');
        array_map('unlink', glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testAppliesInOrderAndIsIdempotent(): void
    {
        $migrator = new Migrator(self::pdo(), $this->directory);

        self::assertSame(['0001_first', '0002_second'], $migrator->migrate());
        self::assertSame([], $migrator->migrate());
    }

    public function testFailedMigrationIsRolledBackAndReported(): void
    {
        file_put_contents($this->directory . '/0003_broken.sql', 'CREATE TABLE third (id int); SELECT * FROM missing_table;');
        $migrator = new Migrator(self::pdo(), $this->directory);

        try {
            $migrator->migrate();
            self::fail('Expected the broken migration to fail');
        } catch (RuntimeException $e) {
            self::assertSame('Migration 0003_broken failed', $e->getMessage());
        }

        $tables = self::pdo()->query(
            "SELECT table_name FROM information_schema.tables WHERE table_schema = 'migrator_test' ORDER BY table_name"
        );
        self::assertNotFalse($tables);
        self::assertSame(['first', 'schema_migrations', 'second'], $tables->fetchAll(\PDO::FETCH_COLUMN));
    }
}
