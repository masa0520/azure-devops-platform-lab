<?php

declare(strict_types=1);

namespace App\Http\Action;

use App\Http\HttpProblem;
use App\Http\Json;
use App\Item\Cursor;
use App\Item\Item;
use App\Item\ItemRepository;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ListItemsAction
{
    public const DEFAULT_LIMIT = 20;
    public const MAX_LIMIT = 100;

    public function __construct(private readonly ItemRepository $items)
    {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $query = $request->getQueryParams();
        $limit = $this->limit($query['limit'] ?? null);
        $cursor = $this->cursor($query['cursor'] ?? null);

        // Fetch one extra row to learn whether another page exists.
        $page = $this->items->list($limit + 1, $cursor);
        $hasMore = count($page) > $limit;
        $page = array_slice($page, 0, $limit);
        $last = end($page);

        return Json::respond($response, [
            'data' => array_map(static fn (Item $item): array => $item->toArray(), $page),
            'next_cursor' => $hasMore && $last !== false ? Cursor::after($last)->encode() : null,
        ]);
    }

    private function limit(mixed $value): int
    {
        if ($value === null) {
            return self::DEFAULT_LIMIT;
        }
        if (!is_string($value) || !ctype_digit($value) || (int) $value < 1 || (int) $value > self::MAX_LIMIT) {
            throw HttpProblem::badRequest(sprintf('limit must be an integer between 1 and %d.', self::MAX_LIMIT));
        }

        return (int) $value;
    }

    private function cursor(mixed $value): ?Cursor
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw HttpProblem::badRequest('cursor is invalid.');
        }

        try {
            return Cursor::decode($value);
        } catch (InvalidArgumentException) {
            throw HttpProblem::badRequest('cursor is invalid.');
        }
    }
}
