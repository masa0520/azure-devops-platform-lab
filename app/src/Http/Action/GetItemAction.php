<?php

declare(strict_types=1);

namespace App\Http\Action;

use App\Http\HttpProblem;
use App\Http\Json;
use App\Item\ItemRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class GetItemAction
{
    public function __construct(private readonly ItemRepository $items)
    {
    }

    /**
     * @param array{id: string} $args
     */
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $item = $this->items->find($args['id']) ?? throw HttpProblem::notFound();

        return Json::respond($response, $item->toArray());
    }
}
