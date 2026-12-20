<?php

declare(strict_types=1);

namespace App\Auth;

use RuntimeException;

/**
 * The token was rejected. The reason is for logs only; clients always get
 * the same generic 401 so they cannot probe the validator.
 */
final class InvalidToken extends RuntimeException
{
    public function __construct(public readonly string $reason, ?\Throwable $previous = null)
    {
        parent::__construct($reason, 0, $previous);
    }
}
