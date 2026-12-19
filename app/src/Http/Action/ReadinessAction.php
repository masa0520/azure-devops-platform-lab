<?php

declare(strict_types=1);

namespace App\Http\Action;

use App\Database\DatabaseHealth;
use App\Http\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Readiness: dependencies are reachable, so the replica may receive traffic. */
final class ReadinessAction
{
    public function __construct(private readonly DatabaseHealth $database)
    {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $healthy = $this->database->isHealthy();

        return Json::respond(
            $response,
            ['status' => $healthy ? 'ok' : 'unavailable', 'checks' => ['database' => $healthy ? 'ok' : 'fail']],
            $healthy ? 200 : 503,
        );
    }
}
