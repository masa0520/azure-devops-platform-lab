<?php

declare(strict_types=1);

namespace App\Auth;

use Firebase\JWT\Key;

interface KeySetProvider
{
    /**
     * @param bool $refresh the token names a key we do not know: reload the
     *                      key set if allowed (signing-key rotation)
     *
     * @return array<string, Key> keyed by key id ("kid")
     *
     * @throws KeySetUnavailable
     */
    public function keys(bool $refresh = false): array;
}
