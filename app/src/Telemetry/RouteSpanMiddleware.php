<?php

declare(strict_types=1);

namespace App\Telemetry;

use OpenTelemetry\API\Trace\Span;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Routing\RouteContext;

/**
 * Runs after routing and names the active server span after the route
 * template ("GET /v1/items/{id}"), not the concrete path: span names must stay
 * low-cardinality so traces can be grouped and queried.
 */
final class RouteSpanMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $route = RouteContext::fromRequest($request)->getRoute();
        if ($route !== null) {
            $pattern = $route->getPattern();
            Span::getCurrent()
                ->updateName($request->getMethod() . ' ' . $pattern)
                ->setAttribute('http.route', $pattern);
        }

        return $handler->handle($request);
    }
}
