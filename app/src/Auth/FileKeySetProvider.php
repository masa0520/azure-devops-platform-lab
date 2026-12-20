<?php

declare(strict_types=1);

namespace App\Auth;

use JsonException;

/**
 * Local development and tests only (enforced by AuthConfig): reads the JWKS
 * written by scripts/dev-auth.py.
 */
final class FileKeySetProvider implements KeySetProvider
{
    public function __construct(private readonly string $path)
    {
    }

    public function keys(bool $refresh = false): array
    {
        $contents = is_readable($this->path) ? file_get_contents($this->path) : false;
        if ($contents === false) {
            throw new KeySetUnavailable(sprintf('JWKS file %s is not readable', $this->path));
        }
        try {
            $jwks = json_decode($contents, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new KeySetUnavailable('JWKS file is not valid JSON', 0, $e);
        }

        return JwksParser::parse(is_array($jwks) ? $jwks : []);
    }
}
