<?php

declare(strict_types=1);

namespace App\Http;

use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\StatusCode;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Exception\HttpException;
use Slim\Exception\HttpMethodNotAllowedException;
use Throwable;

/**
 * Renders every error as problem+json. Unexpected exceptions are logged with
 * detail and returned to the client as a generic 500, never with internals.
 */
final class ErrorHandler
{
    public function __construct(
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(
        ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails,
    ): ResponseInterface {
        $response = $this->responseFactory->createResponse();

        if ($exception instanceof HttpProblem) {
            return Json::problem($response, $exception);
        }

        if ($exception instanceof HttpMethodNotAllowedException) {
            return Json::problem($response, new HttpProblem(405, 'Method Not Allowed'))
                ->withHeader('Allow', implode(', ', $exception->getAllowedMethods()));
        }

        if ($exception instanceof HttpException) {
            $status = $exception->getCode();
            $problem = $status === 404 ? HttpProblem::notFound() : new HttpProblem($status, $exception->getTitle());

            return Json::problem($response, $problem);
        }

        $span = Span::getCurrent();
        $span->recordException($exception);
        $span->setStatus(StatusCode::STATUS_ERROR);

        $this->logger->error('unhandled exception', [
            'exception_class' => $exception::class,
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'method' => $request->getMethod(),
            'path' => $request->getUri()->getPath(),
        ]);

        return Json::problem($response, new HttpProblem(500, 'Internal Server Error'));
    }
}
