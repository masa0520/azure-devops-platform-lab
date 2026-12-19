<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Database\DatabaseHealth;

final class FakeDatabaseHealth implements DatabaseHealth
{
    public function __construct(public bool $healthy = true)
    {
    }

    public function isHealthy(): bool
    {
        return $this->healthy;
    }
}
