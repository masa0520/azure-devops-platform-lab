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

/** PATCH with JSON merge-patch semantics for the two editable fields. */
final class UpdateItemAction
{
    public function __construct(
        private readonly ItemRepository $items,
        private readonly ItemValidator $validator,
    ) {
    }

    /**
     * @param array{id: string} $args
     */
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $changes = $this->validator->forUpdate(JsonBody::decode($request));
        } catch (ValidationFailed $e) {
            throw HttpProblem::validation($e->errors);
        }

        $item = $this->items->update($args['id'], $changes) ?? throw HttpProblem::notFound();

        return Json::respond($response, $item->toArray());
    }
}
