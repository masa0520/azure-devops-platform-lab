<?php

declare(strict_types=1);

namespace App;

use App\Auth\Permission;
use App\Auth\TokenVerifier;
use App\Database\DatabaseHealth;
use App\Http\Action\CreateItemAction;
use App\Http\Action\DeleteItemAction;
use App\Http\Action\GetItemAction;
use App\Http\Action\HealthAction;
use App\Http\Action\ListItemsAction;
use App\Http\Action\ReadinessAction;
use App\Http\Action\UpdateItemAction;
use App\Http\ErrorHandler;
use App\Http\Middleware\AuthenticationMiddleware;
use App\Http\Middleware\RequirePermissionMiddleware;
use App\Http\Middleware\ResponseHeadersMiddleware;
use App\Item\ItemRepository;
use App\Item\ItemValidator;
use Psr\Container\ContainerInterface;
use App\Telemetry\RouteSpanMiddleware;
use App\Telemetry\TracingMiddleware;
use OpenTelemetry\API\Trace\TracerInterface;
use Psr\Log\LoggerInterface;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Interfaces\RouteCollectorProxyInterface;

/**
 * Builds the HTTP application. Dependencies are passed in explicitly, so
 * tests can swap the repository and health check without a DI container.
 */
final class Kernel
{
    /**
     * @return App<ContainerInterface|null>
     */
    public static function create(
        ItemRepository $items,
        DatabaseHealth $health,
        LoggerInterface $logger,
        TracerInterface $tracer,
        TokenVerifier $tokens,
    ): App
    {
        $app = AppFactory::create();
        $responses = $app->getResponseFactory();
        $validator = new ItemValidator();
        $authenticate = new AuthenticationMiddleware($tokens, $responses, $logger);
        $read = new RequirePermissionMiddleware(Permission::ITEMS_READ, $responses, $logger);
        $write = new RequirePermissionMiddleware(Permission::ITEMS_WRITE, $responses, $logger);

        $app->get('/healthz', new HealthAction());
        $app->get('/readyz', new ReadinessAction($health));

        // Health probes stay anonymous. Everything under /v1 needs a token
        // (group middleware, runs first), then a permission per route.
        $app->group('/v1/items', function (RouteCollectorProxyInterface $group) use ($items, $validator, $read, $write): void {
            $group->get('', new ListItemsAction($items))->add($read);
            $group->post('', new CreateItemAction($items, $validator))->add($write);
            $group->get('/{id}', new GetItemAction($items))->add($read);
            $group->patch('/{id}', new UpdateItemAction($items, $validator))->add($write);
            $group->delete('/{id}', new DeleteItemAction($items))->add($write);
        })->add($authenticate);

        // Middleware runs last-added-first, so from the outside in:
        // tracing -> headers -> errors -> routing -> route span naming
        // -> authentication (group) -> permission (route) -> action.
        // Tracing is outermost so the span covers error rendering and records
        // the final status code.
        $app->add(new RouteSpanMiddleware());
        $app->addRoutingMiddleware();
        $errors = $app->addErrorMiddleware(false, false, false);
        $errors->setDefaultErrorHandler(new ErrorHandler($app->getResponseFactory(), $logger));
        $app->add(new ResponseHeadersMiddleware());
        $app->add(new TracingMiddleware($tracer));

        return $app;
    }
}
