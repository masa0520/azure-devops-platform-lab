<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\Principal;
use App\Http\HttpProblem;
use App\Http\Json;
use LogicException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Route-level authorization: the authenticated caller must hold the
 * permission as an app role or a delegated scope, otherwise 403.
 */
final class RequirePermissionMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly string $permission,
        private readonly ResponseFactoryInterface $responses,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $principal = $request->getAttribute(Principal::class);
        if (!$principal instanceof Principal) {
            // Wiring bug: authorization without authentication must fail closed.
            throw new LogicException('RequirePermissionMiddleware used without AuthenticationMiddleware');
        }

        if (!$principal->has($this->permission)) {
            $this->logger->info('permission denied', [
                'permission' => $this->permission,
                'client_id' => $principal->clientId,
            ]);

            return Json::problem(
                $this->responses->createResponse(),
                new HttpProblem(403, 'Forbidden', sprintf('This operation requires the %s permission.', $this->permission)),
            )->withHeader('WWW-Authenticate', sprintf(
                'Bearer realm="%s", error="insufficient_scope", scope="%s"',
                AuthenticationMiddleware::REALM,
                $this->permission,
            ));
        }

        return $handler->handle($request);
    }
}
