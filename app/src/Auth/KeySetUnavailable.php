<?php

declare(strict_types=1);

namespace App\Auth;

use RuntimeException;

/** No usable signing keys could be loaded: our problem, not the caller's. */
final class KeySetUnavailable extends RuntimeException
{
}
