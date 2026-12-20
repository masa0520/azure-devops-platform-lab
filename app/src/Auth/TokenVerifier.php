<?php

declare(strict_types=1);

namespace App\Auth;

use DomainException;
use Firebase\JWT\BeforeValidException;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\SignatureInvalidException;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * Validates Microsoft Entra ID (v2.0) access tokens:
 * RS256 signature from the tenant's published keys, then iss, aud, exp, nbf,
 * a client id, and the token type. Authorization (roles/scopes) is checked
 * per route.
 *
 * Access token vs ID token: with v2.0 tokens both can carry the API's client
 * id as audience, and an ID token may contain azp and app roles. The only
 * claim that marks an access token is `idtyp` ("app" or "user"), an optional
 * claim the API's app registration is configured to emit; it never appears
 * in ID tokens, so it is required here. (Second layer, in Terraform: the API
 * registration has no redirect URIs, so nobody can sign in to it.)
 */
final class TokenVerifier
{
    private const MAX_TOKEN_BYTES = 8192;

    public function __construct(
        private readonly AuthConfig $config,
        private readonly KeySetProvider $keySet,
    ) {
    }

    /**
     * @throws InvalidToken      the caller's token is not acceptable (401)
     * @throws KeySetUnavailable we cannot check tokens right now (503)
     */
    public function verify(string $token): Principal
    {
        if (strlen($token) > self::MAX_TOKEN_BYTES) {
            throw new InvalidToken('token too large');
        }
        $kid = $this->keyId($token);

        $keys = $this->keySet->keys();
        if (!isset($keys[$kid])) {
            $keys = $this->keySet->keys(refresh: true);
            if (!isset($keys[$kid])) {
                throw new InvalidToken('unknown signing key');
            }
        }

        JWT::$leeway = $this->config->leewaySeconds;
        try {
            $claims = (array) JWT::decode($token, $keys);
        } catch (ExpiredException $e) {
            throw new InvalidToken('expired', $e);
        } catch (BeforeValidException $e) {
            throw new InvalidToken('not yet valid', $e);
        } catch (SignatureInvalidException $e) {
            throw new InvalidToken('bad signature', $e);
        } catch (UnexpectedValueException | DomainException | InvalidArgumentException $e) {
            throw new InvalidToken('malformed', $e);
        }

        // php-jwt checks exp only when present; an access token must expire.
        if (!is_numeric($claims['exp'] ?? null)) {
            throw new InvalidToken('missing exp');
        }
        if (($claims['iss'] ?? null) !== $this->config->issuer) {
            throw new InvalidToken('wrong issuer');
        }
        $audiences = is_array($claims['aud'] ?? null) ? $claims['aud'] : [$claims['aud'] ?? null];
        if (array_intersect($this->config->audiences, array_filter($audiences, is_string(...))) === []) {
            throw new InvalidToken('wrong audience');
        }
        // azp (v2.0) / appid (v1.0) identify the calling application and are
        // present in access tokens only.
        $clientId = $claims['azp'] ?? $claims['appid'] ?? null;
        if (!is_string($clientId) || $clientId === '') {
            throw new InvalidToken('not an access token');
        }
        if (!in_array($claims['idtyp'] ?? null, ['app', 'user'], true)) {
            throw new InvalidToken('not an access token');
        }

        return new Principal(
            clientId: $clientId,
            subject: is_string($claims['sub'] ?? null) ? $claims['sub'] : null,
            roles: self::stringList($claims['roles'] ?? []),
            scopes: is_string($claims['scp'] ?? null) ? array_values(array_filter(explode(' ', $claims['scp']))) : [],
        );
    }

    /**
     * Reads the header before any key lookup: only RS256 with a key id is
     * accepted, which rules out "none", HMAC-with-public-key confusion and
     * keyless tokens up front.
     */
    private function keyId(string $token): string
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new InvalidToken('malformed');
        }
        try {
            $header = json_decode(JWT::urlsafeB64Decode($parts[0]), true, 4, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            throw new InvalidToken('malformed', $e);
        }
        if (!is_array($header) || ($header['alg'] ?? null) !== 'RS256') {
            throw new InvalidToken('algorithm not allowed');
        }
        $kid = $header['kid'] ?? null;
        if (!is_string($kid) || $kid === '') {
            throw new InvalidToken('missing key id');
        }

        return $kid;
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
