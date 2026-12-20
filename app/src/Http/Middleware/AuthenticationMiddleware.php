<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\InvalidToken;
use App\Auth\KeySetUnavailable;
use App\Auth\Principal;
use App\Auth\TokenVerifier;
use App\Http\HttpProblem;
use App\Http\Json;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Requires a valid bearer token (RFC 6750) and attaches the Principal to the
 * request. The token itself is never logged.
 */
final class AuthenticationMiddleware implements MiddlewareInterface
{
    public const REALM = 'adpl-api';

    public function __construct(
        private readonly TokenVerifier $verifier,
        private readonly ResponseFactoryInterface $responses,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $header = $request->getHeader('Authorization');
        if ($header === []) {
            return $this->unauthorized(null);
        }
        if (count($header) !== 1 || preg_match('/^Bearer +([^\s,]+)$/i', $header[0], $match) !== 1) {
            $this->logger->info('token rejected', ['reason' => 'not a single bearer token']);

            return $this->unauthorized('invalid_request');
        }

        try {
            $principal = $this->verifier->verify($match[1]);
        } catch (InvalidToken $e) {
            $this->logger->info('token rejected', ['reason' => $e->reason]);

            return $this->unauthorized('invalid_token');
        } catch (KeySetUnavailable $e) {
            $this->logger->error('cannot validate tokens', ['error' => $e->getMessage()]);

            return Json::problem(
                $this->responses->createResponse(),
                new HttpProblem(503, 'Service Unavailable', 'Authentication is temporarily unavailable.'),
            )->withHeader('Retry-After', '30');
        }

        return $handler->handle($request->withAttribute(Principal::class, $principal));
    }

    private function unauthorized(?string $error): ResponseInterface
    {
        $challenge = sprintf('Bearer realm="%s"', self::REALM);
        if ($error !== null) {
            $challenge .= sprintf(', error="%s"', $error);
        }

        return Json::problem(
            $this->responses->createResponse(),
            new HttpProblem(401, 'Unauthorized', 'A valid bearer access token is required.'),
        )->withHeader('WWW-Authenticate', $challenge);
    }
}
