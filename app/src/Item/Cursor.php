<?php

declare(strict_types=1);

namespace App\Item;

use App\Support\Uuid;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use JsonException;

/**
 * Opaque keyset-pagination cursor: the (created_at, id) of the last item on
 * the previous page. It is only ever used as a bound query parameter, so a
 * tampered cursor can change which page is returned but nothing else.
 */
final readonly class Cursor
{
    private const MAX_TOKEN_LENGTH = 200;
    private const TIMESTAMP_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/';

    public function __construct(
        public string $createdAt,
        public string $id,
    ) {
    }

    public static function after(Item $item): self
    {
        return new self($item->createdAt, $item->id);
    }

    public function encode(): string
    {
        $json = json_encode(['c' => $this->createdAt, 'i' => $this->id], JSON_THROW_ON_ERROR);

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    public static function decode(string $token): self
    {
        if ($token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            throw new InvalidArgumentException('Invalid cursor');
        }

        $json = base64_decode(strtr($token, '-_', '+/'), true);
        if ($json === false) {
            throw new InvalidArgumentException('Invalid cursor');
        }

        try {
            $data = json_decode($json, true, 2, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('Invalid cursor');
        }

        if (
            !is_array($data)
            || !isset($data['c'], $data['i'])
            || !is_string($data['c'])
            || !is_string($data['i'])
            || !self::isRealTimestamp($data['c'])
            || !Uuid::isValid($data['i'])
        ) {
            throw new InvalidArgumentException('Invalid cursor');
        }

        return new self($data['c'], $data['i']);
    }

    /**
     * Shape alone is not enough: "2026-02-30T25:00:00.000000Z" matches the
     * pattern but PostgreSQL would reject it (a 500 instead of a 400).
     */
    private static function isRealTimestamp(string $value): bool
    {
        if (preg_match(self::TIMESTAMP_PATTERN, $value) !== 1) {
            return false;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $value, new DateTimeZone('UTC'));

        // Round-tripping rejects overflowed values that PHP silently normalises.
        return $parsed !== false && $parsed->format('Y-m-d\TH:i:s.u\Z') === $value;
    }
}
