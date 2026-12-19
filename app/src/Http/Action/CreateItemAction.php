<?php

declare(strict_types=1);

namespace App\Http\Action;

use App\Http\HttpProblem;
use App\Http\Json;
use App\Http\JsonBody;
use App\Item\ItemRepository;
use App\Item\ItemValidator;
use App\Item\ValidationFailed;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class CreateItemAction
{
    public function __construct(
        private readonly ItemRepository $items,
        private readonly ItemValidator $validator,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $newItem = $this->validator->forCreate(JsonBody::decode($request));
        } catch (ValidationFailed $e) {
            throw HttpProblem::validation($e->errors);
        }

        $item = $this->items->create($newItem);

        return Json::respond($response, $item->toArray(), 201)
            ->withHeader('Location', '/v1/items/' . $item->id);
    }
}
