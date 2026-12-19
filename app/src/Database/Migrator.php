<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Applies plain-SQL migrations (NNNN_description.sql) in order, each in its
 * own transaction. A session-level advisory lock serialises concurrent
 * migrators (e.g. two deploys starting at once).
 */
final class Migrator
{
    private const LOCK_KEY = 7270001;
    private const FILE_PATTERN = '/^\d{4}_[a-z0-9_]+\.sql$/';

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $directory,
    ) {
    }

    /**
     * @return list<string> versions applied by this run
     */
    public function migrate(): array
    {
        $this->pdo->query(sprintf('SELECT pg_advisory_lock(%d)', self::LOCK_KEY));

        try {
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS schema_migrations ('
                . 'version text PRIMARY KEY, '
                . 'applied_at timestamptz NOT NULL DEFAULT now())'
            );

            $applied = [];
            $done = $this->appliedVersions();
            foreach ($this->availableMigrations() as $version => $path) {
                if (isset($done[$version])) {
                    continue;
                }
                $this->apply($version, $path);
                $applied[] = $version;
            }

            return $applied;
        } finally {
            $this->pdo->query(sprintf('SELECT pg_advisory_unlock(%d)', self::LOCK_KEY));
        }
    }

    /**
     * @return array<string, true>
     */
    private function appliedVersions(): array
    {
        $statement = $this->pdo->query('SELECT version FROM schema_migrations');
        if ($statement === false) {
            throw new RuntimeException('Could not read schema_migrations');
        }

        $versions = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $version) {
            if (is_string($version)) {
                $versions[$version] = true;
            }
        }

        return $versions;
    }

    /**
     * @return array<string, string> version => file path, sorted by version
     */
    private function availableMigrations(): array
    {
        $files = scandir($this->directory);
        if ($files === false) {
            throw new RuntimeException(sprintf('Migration directory %s is not readable', $this->directory));
        }

        $migrations = [];
        foreach ($files as $file) {
            if (preg_match(self::FILE_PATTERN, $file) === 1) {
                $migrations[substr($file, 0, -4)] = $this->directory . '/' . $file;
            }
        }
        ksort($migrations, SORT_STRING);

        return $migrations;
    }

    private function apply(string $version, string $path): void
    {
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new RuntimeException(sprintf('Could not read migration %s', $version));
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec($sql);
            $insert = $this->pdo->prepare('INSERT INTO schema_migrations (version) VALUES (:version)');
            $insert->execute(['version' => $version]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw new RuntimeException(sprintf('Migration %s failed', $version), 0, $e);
        }
    }
}
