<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Item\Cursor;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CursorTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $cursor = new Cursor('2026-12-19T10:00:00.123456Z', '3f2b8c4e-1d2a-4b5c-9e8f-0a1b2c3d4e5f');

        $token = $cursor->encode();
        $decoded = Cursor::decode($token);

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $token, 'URL-safe, unpadded');
        self::assertEquals($cursor, $decoded);
    }

    #[DataProvider('invalidTokens')]
    public function testRejectsInvalidTokens(string $token): void
    {
        $this->expectException(InvalidArgumentException::class);
        Cursor::decode($token);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidTokens(): iterable
    {
        $encode = static fn (string $json): string => rtrim(strtr(base64_encode($json), '+/', '-_'), '=');

        yield 'empty' => [''];
        yield 'not base64' => ['!!!'];
        yield 'not json' => [$encode('nope')];
        yield 'json list' => [$encode('["a","b"]')];
        yield 'missing id' => [$encode('{"c":"2026-12-19T10:00:00.123456Z"}')];
        yield 'bad timestamp' => [$encode('{"c":"yesterday","i":"3f2b8c4e-1d2a-4b5c-9e8f-0a1b2c3d4e5f"}')];
        yield 'impossible date' => [$encode('{"c":"2026-02-30T10:00:00.000000Z","i":"3f2b8c4e-1d2a-4b5c-9e8f-0a1b2c3d4e5f"}')];
        yield 'impossible time' => [$encode('{"c":"2026-12-19T25:61:00.000000Z","i":"3f2b8c4e-1d2a-4b5c-9e8f-0a1b2c3d4e5f"}')];
        yield 'bad uuid' => [$encode('{"c":"2026-12-19T10:00:00.123456Z","i":"1 OR 1=1"}')];
        yield 'non-string values' => [$encode('{"c":1,"i":2}')];
        yield 'too long' => [str_repeat('a', 201)];
    }
}
