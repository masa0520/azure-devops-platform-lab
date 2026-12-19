<?php

declare(strict_types=1);

namespace App\Database;

interface DatabaseHealth
{
    public function isHealthy(): bool;
}
