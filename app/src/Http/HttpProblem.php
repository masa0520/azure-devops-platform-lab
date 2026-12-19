<?php

declare(strict_types=1);

namespace App\Http;

use RuntimeException;

/**
 * An error that is safe to show to the client, rendered as RFC 9457
 * application/problem+json by the ErrorHandler.
 */
final class HttpProblem extends RuntimeException
{
    /**
     * @param array<string, string> $errors field => message
     */
    public function __construct(
        public readonly int $status,
        public readonly string $title,
        public readonly ?string $detail = null,
        public readonly array $errors = [],
    ) {
        parent::__construct($detail ?? $title);
    }

    public static function badRequest(string $detail): self
    {
        return new self(400, 'Bad Request', $detail);
    }

    public static function notFound(): self
    {
        return new self(404, 'Not Found', 'The requested resource does not exist.');
    }

    public static function payloadTooLarge(int $maxBytes): self
    {
        return new self(413, 'Payload Too Large', sprintf('Request body must be at most %d bytes.', $maxBytes));
    }

    public static function unsupportedMediaType(): self
    {
        return new self(415, 'Unsupported Media Type', 'Content-Type must be application/json.');
    }

    /**
     * @param array<string, string> $errors
     */
    public static function validation(array $errors): self
    {
        return new self(422, 'Unprocessable Content', 'The request body failed validation.', $errors);
    }
}
