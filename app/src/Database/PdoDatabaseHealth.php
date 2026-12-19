<?php

declare(strict_types=1);

namespace App\Database;

use PDOException;
use Psr\Log\LoggerInterface;

final class PdoDatabaseHealth implements DatabaseHealth
{
    public function __construct(
        private readonly Database $database,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isHealthy(): bool
    {
        try {
            $this->database->connection()->query('SELECT 1');

            return true;
        } catch (PDOException $e) {
            // Only the SQLSTATE is logged: the driver message can contain the host name and user.
            $this->logger->warning('database health check failed', ['sqlstate' => self::sqlState($e)]);

            return false;
        }
    }

    /**
     * The five-character SQLSTATE (e.g. 08006 = connection failure).
     * getCode() is unreliable here: for connection errors pdo_pgsql reports a
     * libpq driver code (e.g. 7) instead, and errorInfo is not populated.
     */
    public static function sqlState(PDOException $e): ?string
    {
        $state = $e->errorInfo[0] ?? null;
        if (is_string($state) && preg_match('/^[0-9A-Z]{5}$/', $state) === 1) {
            return $state;
        }

        return preg_match('/SQLSTATE\[([0-9A-Z]{5})\]/', $e->getMessage(), $matches) === 1 ? $matches[1] : null;
    }
}
