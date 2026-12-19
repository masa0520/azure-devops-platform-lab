<?php

declare(strict_types=1);

namespace App\Database;

use App\Config;
use PDO;

/**
 * Lazily opened PDO connection. Nothing connects until a query is needed, so
 * liveness checks never depend on the database.
 */
final class Database
{
    private ?PDO $pdo = null;

    public function __construct(private readonly Config $config)
    {
    }

    public function connection(): PDO
    {
        if ($this->pdo === null) {
            $dsn = sprintf(
                'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s;connect_timeout=3',
                $this->config->dbHost,
                $this->config->dbPort,
                $this->config->dbName,
                $this->config->dbSslMode,
            );

            $pdo = new PDO($dsn, $this->config->dbUser, $this->config->dbPassword, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET TIME ZONE 'UTC'");
            $pdo->exec("SET statement_timeout = '5s'");

            $this->pdo = $pdo;
        }

        return $this->pdo;
    }
}
