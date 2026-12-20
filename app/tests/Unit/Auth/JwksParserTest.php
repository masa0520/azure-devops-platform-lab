<?php

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\JwksParser;
use App\Auth\KeySetUnavailable;
use App\Tests\Support\TestTokens;
use PHPUnit\Framework\TestCase;

final class JwksParserTest extends TestCase
{
    public function testKeepsOnlyRs256SigningKeys(): void
    {
        $rsa = TestTokens::jwks(['good'])['keys'][0];
        $jwks = ['keys' => [
            $rsa,
            ['kid' => 'enc'] + ['use' => 'enc'] + $rsa,
            ['kid' => 'ps256', 'alg' => 'PS256'] + $rsa,
            ['kid' => 'ec', 'kty' => 'EC', 'crv' => 'P-256', 'x' => 'AA', 'y' => 'AA'],
            array_diff_key($rsa, ['kid' => true]),
            'not-a-key',
        ]];

        $keys = JwksParser::parse($jwks);

        self::assertSame(['good'], array_keys($keys));
        self::assertSame('RS256', $keys['good']->getAlgorithm());
    }

    public function testNoUsableKeyIsAnError(): void
    {
        $this->expectException(KeySetUnavailable::class);
        JwksParser::parse(['keys' => [['kty' => 'oct', 'kid' => 'x', 'k' => 'AA']]]);
    }

    public function testNotAKeySetIsAnError(): void
    {
        $this->expectException(KeySetUnavailable::class);
        JwksParser::parse(['error' => 'nope']);
    }
}
