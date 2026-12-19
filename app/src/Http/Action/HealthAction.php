<?php

declare(strict_types=1);

namespace App\Http\Action;

use App\Http\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Liveness: the process can serve requests. Deliberately has no dependencies. */
final class HealthAction
{
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return Json::respond($response, ['status' => 'ok']);
    }
}
