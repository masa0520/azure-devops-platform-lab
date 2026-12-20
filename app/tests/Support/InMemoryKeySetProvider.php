<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Auth\JwksParser;
use App\Auth\KeySetProvider;
use App\Auth\KeySetUnavailable;

final class InMemoryKeySetProvider implements KeySetProvider
{
    public int $refreshes = 0;
    public bool $unavailable = false;

    /**
     * @param array<mixed>      $jwks          served normally
     * @param array<mixed>|null $afterRefresh  served once a refresh was asked for (key rotation)
     */
    public function __construct(private array $jwks, private readonly ?array $afterRefresh = null)
    {
    }

    public function keys(bool $refresh = false): array
    {
        if ($this->unavailable) {
            throw new KeySetUnavailable('test: keys unavailable');
        }
        if ($refresh) {
            $this->refreshes++;
            $this->jwks = $this->afterRefresh ?? $this->jwks;
        }

        return JwksParser::parse($this->jwks);
    }
}
