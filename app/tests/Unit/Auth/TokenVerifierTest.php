<?php

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\InvalidToken;
use App\Auth\TokenVerifier;
use App\Tests\Support\InMemoryKeySetProvider;
use App\Tests\Support\TestTokens;
use Firebase\JWT\JWT;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TokenVerifierTest extends TestCase
{
    private InMemoryKeySetProvider $keySet;
    private TokenVerifier $verifier;

    protected function setUp(): void
    {
        $this->keySet = new InMemoryKeySetProvider(TestTokens::jwks());
        $this->verifier = new TokenVerifier(TestTokens::config(), $this->keySet);
    }

    public function testValidClientCredentialsToken(): void
    {
        $principal = $this->verifier->verify(TestTokens::token(['Items.Read']));

        self::assertSame(TestTokens::CLIENT_ID, $principal->clientId);
        self::assertSame(['Items.Read'], $principal->roles);
        self::assertTrue($principal->has('Items.Read'));
        self::assertFalse($principal->has('Items.Write'));
        self::assertSame(0, $this->keySet->refreshes);
    }

    public function testDelegatedScopesAndV1Claims(): void
    {
        $principal = $this->verifier->verify(TestTokens::token([], [
            'azp' => null,
            'appid' => 'v1-client',
            'scp' => 'Items.Write  User.Read',
            'aud' => ['other', '33333333-3333-3333-3333-333333333333'],
        ]));

        self::assertSame('v1-client', $principal->clientId);
        self::assertSame(['Items.Write', 'User.Read'], $principal->scopes);
        self::assertTrue($principal->has('Items.Write'));
    }

    public function testClockSkewWithinLeewayIsAccepted(): void
    {
        $now = time();
        $this->verifier->verify(TestTokens::token(overrides: ['exp' => $now - 30, 'nbf' => $now + 30, 'iat' => $now + 30]));
        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rejected(): iterable
    {
        $now = time();
        yield 'expired' => [TestTokens::token(overrides: ['exp' => $now - 120]), 'expired'];
        yield 'not yet valid' => [TestTokens::token(overrides: ['nbf' => $now + 120]), 'not yet valid'];
        yield 'no expiry' => [TestTokens::token(overrides: ['exp' => null]), 'missing exp'];
        yield 'other tenant' => [TestTokens::token(overrides: ['iss' => 'https://login.microsoftonline.com/evil/v2.0']), 'wrong issuer'];
        yield 'v1 issuer form' => [TestTokens::token(overrides: ['iss' => 'https://sts.windows.net/11111111-1111-1111-1111-111111111111/']), 'wrong issuer'];
        yield 'other audience' => [TestTokens::token(overrides: ['aud' => 'api://other']), 'wrong audience'];
        yield 'no audience' => [TestTokens::token(overrides: ['aud' => null]), 'wrong audience'];
        yield 'no client id' => [TestTokens::token(overrides: ['azp' => null]), 'not an access token'];
        yield 'no token type' => [TestTokens::token(overrides: ['idtyp' => null]), 'not an access token'];
        yield 'unknown token type' => [TestTokens::token(overrides: ['idtyp' => 'device']), 'not an access token'];
        yield 'not three parts' => ['abc.def', 'malformed'];
        yield 'header not json' => ['bm90LWpzb24.e30.c2ln', 'malformed'];
        yield 'alg none' => [TestTokens::raw(['alg' => 'none', 'kid' => 'key-1'], ['iss' => TestTokens::ISSUER], ''), 'algorithm not allowed'];
        yield 'alg RS512' => [TestTokens::raw(['alg' => 'RS512', 'kid' => 'key-1'], []), 'algorithm not allowed'];
        yield 'no kid' => [TestTokens::raw(['alg' => 'RS256'], []), 'missing key id'];
        yield 'too large' => [str_repeat('a', 9000), 'token too large'];
    }

    #[DataProvider('rejected')]
    public function testRejects(string $token, string $reason): void
    {
        try {
            $this->verifier->verify($token);
            self::fail('token was accepted');
        } catch (InvalidToken $e) {
            self::assertSame($reason, $e->reason);
        }
    }

    public function testIdTokenWithMatchingAudienceAndRolesIsRejected(): void
    {
        // Shape of an Entra v2.0 ID token for a user who signed in to an app
        // whose client id is also an accepted API audience: properly signed,
        // has azp and an app role, but no idtyp.
        $idToken = TestTokens::token(['Items.Write'], [
            'aud' => '33333333-3333-3333-3333-333333333333',
            'idtyp' => null,
            'nonce' => 'abc',
            'oid' => '44444444-4444-4444-4444-444444444444',
            'preferred_username' => 'user@example.com',
        ]);

        $this->expectExceptionObject(new InvalidToken('not an access token'));
        $this->verifier->verify($idToken);
    }

    public function testUserTokensAreAccepted(): void
    {
        $principal = $this->verifier->verify(TestTokens::token([], ['idtyp' => 'user', 'scp' => 'Items.Read']));

        self::assertTrue($principal->has('Items.Read'));
    }

    public function testHmacSignedWithThePublicKeyIsRejected(): void
    {
        // Classic key-confusion attack: HS256 using the RSA public key as the secret.
        $token = JWT::encode(['iss' => TestTokens::ISSUER, 'aud' => TestTokens::AUDIENCE, 'azp' => 'x', 'exp' => time() + 60], TestTokens::publicPem(), 'HS256', 'key-1');

        $this->expectExceptionObject(new InvalidToken('algorithm not allowed'));
        $this->verifier->verify($token);
    }

    public function testTamperedClaimsFailTheSignature(): void
    {
        [$header, , $signature] = explode('.', TestTokens::token(['Items.Read']));
        $claims = JWT::urlsafeB64Encode(json_encode([
            'iss' => TestTokens::ISSUER, 'aud' => TestTokens::AUDIENCE, 'azp' => 'x',
            'roles' => ['Items.Write'], 'exp' => time() + 60,
        ], JSON_THROW_ON_ERROR));

        $this->expectExceptionObject(new InvalidToken('bad signature'));
        $this->verifier->verify("$header.$claims.$signature");
    }

    public function testSignedByAnotherKeyUnderAKnownKidIsRejected(): void
    {
        // Token signed with key-2's private key but claiming kid key-1.
        [, $claims, $signature] = explode('.', TestTokens::token(kid: 'key-2'));
        $header = JWT::urlsafeB64Encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'key-1'], JSON_THROW_ON_ERROR));

        $this->expectExceptionObject(new InvalidToken('bad signature'));
        $this->verifier->verify("$header.$claims.$signature");
    }

    public function testUnknownKeyTriggersOneRefreshThenFails(): void
    {
        try {
            $this->verifier->verify(TestTokens::token(kid: 'key-unknown'));
            self::fail('token was accepted');
        } catch (InvalidToken $e) {
            self::assertSame('unknown signing key', $e->reason);
        }
        self::assertSame(1, $this->keySet->refreshes);
    }

    public function testRotatedKeyIsPickedUpByTheRefresh(): void
    {
        $keySet = new InMemoryKeySetProvider(TestTokens::jwks(['key-1']), TestTokens::jwks(['key-1', 'key-2']));
        $verifier = new TokenVerifier(TestTokens::config(), $keySet);

        $principal = $verifier->verify(TestTokens::token(kid: 'key-2'));

        self::assertSame(TestTokens::CLIENT_ID, $principal->clientId);
        self::assertSame(1, $keySet->refreshes);
    }
}
