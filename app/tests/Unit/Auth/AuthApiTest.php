<?php

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Tests\Support\TestTokens;
use App\Tests\Unit\Http\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Slim\Psr7\Factory\ServerRequestFactory;

/** 401 / 403 / 200 through the real middleware stack. */
final class AuthApiTest extends ApiTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function protectedRoutes(): iterable
    {
        yield 'list' => ['GET', '/v1/items'];
        yield 'get' => ['GET', '/v1/items/7d3c9b1e-6f4a-4c2b-9a8e-1f2d3c4b5a69'];
        yield 'create' => ['POST', '/v1/items'];
        yield 'update' => ['PATCH', '/v1/items/7d3c9b1e-6f4a-4c2b-9a8e-1f2d3c4b5a69'];
        yield 'delete' => ['DELETE', '/v1/items/7d3c9b1e-6f4a-4c2b-9a8e-1f2d3c4b5a69'];
    }

    #[DataProvider('protectedRoutes')]
    public function testEveryItemsRouteNeedsAToken(string $method, string $uri): void
    {
        $this->token = null;

        $response = $this->request($method, $uri, $method === 'POST' || $method === 'PATCH' ? '{"name":"x"}' : null);

        self::assertProblem($response, 401);
        self::assertSame('Bearer realm="adpl-api"', $response->getHeaderLine('WWW-Authenticate'));
        self::assertSame(0, $this->items->count(), 'the action never ran');
    }

    public function testHealthProbesStayAnonymous(): void
    {
        $this->token = null;

        self::assertSame(200, $this->request('GET', '/healthz')->getStatusCode());
        self::assertSame(200, $this->request('GET', '/readyz')->getStatusCode());
    }

    public function testUnknownRoutesAre404NotAuthErrors(): void
    {
        $this->token = null;

        self::assertProblem($this->request('GET', '/v1/nope'), 404);
    }

    public function testInvalidTokenIs401AndOnlyTheReasonIsLogged(): void
    {
        $this->token = TestTokens::token(overrides: ['aud' => 'api://someone-else']);

        $response = $this->request('GET', '/v1/items');

        self::assertProblem($response, 401);
        self::assertSame('Bearer realm="adpl-api", error="invalid_token"', $response->getHeaderLine('WWW-Authenticate'));
        self::assertTrue($this->logs->hasInfoThatContains('token rejected'));
        foreach ($this->logs->getRecords() as $record) {
            self::assertStringNotContainsString($this->token, json_encode($record->toArray(), JSON_THROW_ON_ERROR));
        }
        self::assertSame('wrong audience', $this->logs->getRecords()[0]->context['reason'] ?? null);
    }

    /** @return iterable<string, array{string}> */
    public static function badHeaders(): iterable
    {
        yield 'basic auth' => ['Basic dXNlcjpwYXNz'];
        yield 'bearer without token' => ['Bearer '];
        yield 'two tokens in one header' => ['Bearer a.b.c, Bearer d.e.f'];
        yield 'token without scheme' => ['a.b.c'];
    }

    #[DataProvider('badHeaders')]
    public function testMalformedAuthorizationHeaderIs401(string $header): void
    {
        $response = $this->request('GET', '/v1/items', null, ['Authorization' => $header]);

        self::assertProblem($response, 401);
        self::assertStringContainsString('error="invalid_request"', $response->getHeaderLine('WWW-Authenticate'));
    }

    public function testRepeatedAuthorizationHeadersAre401(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/v1/items')
            ->withHeader('Authorization', 'Bearer ' . TestTokens::token())
            ->withAddedHeader('Authorization', 'Bearer ' . TestTokens::token());

        self::assertProblem($this->handle($request), 401);
    }

    public function testBearerSchemeIsCaseInsensitive(): void
    {
        $response = $this->request('GET', '/v1/items', null, ['Authorization' => 'bearer ' . TestTokens::token()]);

        self::assertSame(200, $response->getStatusCode());
    }

    public function testReadRoleCanReadButNotWrite(): void
    {
        $this->token = TestTokens::token(['Items.Read']);

        self::assertSame(200, $this->request('GET', '/v1/items')->getStatusCode());

        $response = $this->requestJson('POST', '/v1/items', ['name' => 'x']);
        self::assertProblem($response, 403);
        self::assertSame(
            'Bearer realm="adpl-api", error="insufficient_scope", scope="Items.Write"',
            $response->getHeaderLine('WWW-Authenticate'),
        );
        self::assertSame(0, $this->items->count());
    }

    public function testWriteRoleDoesNotImplyRead(): void
    {
        $this->token = TestTokens::token(['Items.Write']);

        self::assertSame(201, $this->requestJson('POST', '/v1/items', ['name' => 'x'])->getStatusCode());
        self::assertProblem($this->request('GET', '/v1/items'), 403);
    }

    public function testTokenWithoutRolesIsAuthenticatedButForbidden(): void
    {
        $this->token = TestTokens::token([]);

        self::assertProblem($this->request('GET', '/v1/items'), 403);
        self::assertTrue($this->logs->hasInfoThatContains('permission denied'));
    }

    public function testDelegatedScopesAreAccepted(): void
    {
        $this->token = TestTokens::token([], ['scp' => 'Items.Read openid']);

        self::assertSame(200, $this->request('GET', '/v1/items')->getStatusCode());
        self::assertProblem($this->request('DELETE', '/v1/items/7d3c9b1e-6f4a-4c2b-9a8e-1f2d3c4b5a69'), 403);
    }

    public function testKeyOutageIs503NotA401(): void
    {
        $this->keySet->unavailable = true;

        $response = $this->request('GET', '/v1/items');

        self::assertProblem($response, 503);
        self::assertSame('30', $response->getHeaderLine('Retry-After'));
        self::assertTrue($this->logs->hasErrorThatContains('cannot validate tokens'));
    }
}
