<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseInterface;

final class Json
{
    private const FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public static function respond(
        ResponseInterface $response,
        mixed $data,
        int $status = 200,
        string $contentType = 'application/json',
    ): ResponseInterface {
        $response->getBody()->write(json_encode($data, self::FLAGS));

        return $response->withStatus($status)->withHeader('Content-Type', $contentType);
    }

    public static function problem(ResponseInterface $response, HttpProblem $problem): ResponseInterface
    {
        $body = ['type' => 'about:blank', 'title' => $problem->title, 'status' => $problem->status];
        if ($problem->detail !== null) {
            $body['detail'] = $problem->detail;
        }
        if ($problem->errors !== []) {
            $body['errors'] = $problem->errors;
        }

        return self::respond($response, $body, $problem->status, 'application/problem+json');
    }
}
