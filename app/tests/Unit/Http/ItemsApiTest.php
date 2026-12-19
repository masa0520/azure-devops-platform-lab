<?php

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use Monolog\Level;

final class ItemsApiTest extends ApiTestCase
{
    public function testCreateReturns201WithLocation(): void
    {
        $response = $this->requestJson('POST', '/v1/items', ['name' => 'Widget', 'description' => 'Blue']);

        self::assertSame(201, $response->getStatusCode());
        $body = self::json($response);
        self::assertSame('Widget', $body['name']);
        self::assertSame('Blue', $body['description']);
        self::assertIsString($body['id']);
        self::assertSame('/v1/items/' . $body['id'], $response->getHeaderLine('Location'));
    }

    public function testGetReturnsTheItem(): void
    {
        $id = $this->createItem('Widget');

        $response = $this->request('GET', '/v1/items/' . $id);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($id, self::json($response)['id']);
    }

    public function testGetUnknownOrMalformedIdIs404(): void
    {
        self::assertProblem($this->request('GET', '/v1/items/3f2b8c4e-1d2a-4b5c-9e8f-0a1b2c3d4e5f'), 404);
        self::assertProblem($this->request('GET', '/v1/items/not-a-uuid'), 404);
    }

    public function testPatchUpdatesOnlyGivenFields(): void
    {
        $id = $this->createItem('Widget', 'Blue');

        $renamed = self::json($this->requestJson('PATCH', '/v1/items/' . $id, ['name' => 'Gadget']));
        self::assertSame('Gadget', $renamed['name']);
        self::assertSame('Blue', $renamed['description']);

        $cleared = self::json($this->request('PATCH', '/v1/items/' . $id, '{"description":null}'));
        self::assertSame('Gadget', $cleared['name']);
        self::assertNull($cleared['description']);
    }

    public function testPatchAcceptsMergePatchMediaType(): void
    {
        $id = $this->createItem('Widget');

        $response = $this->request('PATCH', '/v1/items/' . $id, '{"name":"x"}', [
            'Content-Type' => 'application/merge-patch+json',
        ]);

        self::assertSame(200, $response->getStatusCode());
    }

    public function testPatchUnknownItemIs404(): void
    {
        self::assertProblem(
            $this->requestJson('PATCH', '/v1/items/3f2b8c4e-1d2a-4b5c-9e8f-0a1b2c3d4e5f', ['name' => 'x']),
            404,
        );
    }

    public function testDeleteRemovesTheItem(): void
    {
        $id = $this->createItem('Widget');

        $response = $this->request('DELETE', '/v1/items/' . $id);

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
        self::assertProblem($this->request('GET', '/v1/items/' . $id), 404);
        self::assertProblem($this->request('DELETE', '/v1/items/' . $id), 404);
    }

    public function testValidationErrorsAre422WithFieldDetails(): void
    {
        $response = $this->requestJson('POST', '/v1/items', ['name' => '', 'owner' => 'me']);

        self::assertProblem($response, 422);
        self::assertSame(
            ['owner' => 'Unknown field.', 'name' => 'Must not be empty.'],
            self::json($response)['errors'],
        );
    }

    public function testMalformedJsonIs400(): void
    {
        self::assertProblem($this->request('POST', '/v1/items', '{"name":'), 400);
    }

    public function testNonObjectJsonIs400(): void
    {
        self::assertProblem($this->request('POST', '/v1/items', '["name"]'), 400);
        self::assertProblem($this->request('POST', '/v1/items', '"name"'), 400);
    }

    public function testEmptyObjectIsAValidationErrorNotAParseError(): void
    {
        self::assertProblem($this->request('POST', '/v1/items', '{}'), 422);
    }

    public function testWrongContentTypeIs415(): void
    {
        self::assertProblem(
            $this->request('POST', '/v1/items', '{"name":"x"}', ['Content-Type' => 'text/plain']),
            415,
        );
    }

    public function testContentTypeParametersAreAccepted(): void
    {
        $response = $this->request('POST', '/v1/items', '{"name":"x"}', [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);

        self::assertSame(201, $response->getStatusCode());
    }

    public function testOversizedBodyIs413(): void
    {
        $body = '{"name":"x","description":"' . str_repeat('a', 70000) . '"}';

        self::assertProblem($this->request('POST', '/v1/items', $body), 413);
    }

    public function testUnsupportedMethodIs405WithAllowHeader(): void
    {
        $response = $this->request('PUT', '/v1/items');

        self::assertProblem($response, 405);
        self::assertStringContainsString('POST', $response->getHeaderLine('Allow'));
    }

    public function testUnexpectedErrorsAreGeneric500AndLogged(): void
    {
        $this->items->failNext = true;

        $response = $this->request('GET', '/v1/items');

        self::assertProblem($response, 500);
        self::assertStringNotContainsString('secret-host', (string) $response->getBody());
        self::assertTrue($this->logs->hasRecordThatContains('unhandled exception', Level::Error));
    }

    public function testListPaginatesNewestFirstWithCursor(): void
    {
        $ids = [];
        foreach (range(1, 5) as $n) {
            $ids[] = $this->createItem('item ' . $n);
        }
        $newestFirst = array_reverse($ids);

        $first = self::json($this->request('GET', '/v1/items?limit=2'));
        self::assertSame(array_slice($newestFirst, 0, 2), array_column(self::listData($first), 'id'));
        self::assertIsString($first['next_cursor']);

        $second = self::json($this->request('GET', '/v1/items?limit=2&cursor=' . $first['next_cursor']));
        self::assertSame(array_slice($newestFirst, 2, 2), array_column(self::listData($second), 'id'));
        self::assertIsString($second['next_cursor']);

        $third = self::json($this->request('GET', '/v1/items?limit=2&cursor=' . $second['next_cursor']));
        self::assertSame(array_slice($newestFirst, 4, 1), array_column(self::listData($third), 'id'));
        self::assertNull($third['next_cursor']);
    }

    public function testListDefaultsAndEmptyState(): void
    {
        $body = self::json($this->request('GET', '/v1/items'));

        self::assertSame(['data' => [], 'next_cursor' => null], $body);
    }

    public function testListRejectsBadParameters(): void
    {
        $impossibleDate = rtrim(strtr(base64_encode(
            '{"c":"2026-02-30T10:00:00.000000Z","i":"3f2b8c4e-1d2a-4b5c-9e8f-0a1b2c3d4e5f"}'
        ), '+/', '-_'), '=');

        foreach (['limit=0', 'limit=101', 'limit=abc', 'limit=-1', 'cursor=garbage', 'cursor=' . $impossibleDate] as $query) {
            self::assertProblem($this->request('GET', '/v1/items?' . $query), 400);
        }
    }

    private function createItem(string $name, ?string $description = null): string
    {
        $response = $this->requestJson('POST', '/v1/items', ['name' => $name, 'description' => $description]);
        self::assertSame(201, $response->getStatusCode());
        $id = self::json($response)['id'];
        self::assertIsString($id);

        return $id;
    }

    /**
     * @param array<mixed> $body
     *
     * @return list<array<mixed>>
     */
    private static function listData(array $body): array
    {
        self::assertIsList($body['data']);
        $rows = [];
        foreach ($body['data'] as $row) {
            self::assertIsArray($row);
            $rows[] = $row;
        }

        return $rows;
    }
}
