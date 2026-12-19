<?php

declare(strict_types=1);

namespace App\Http;

use JsonException;
use Psr\Http\Message\ServerRequestInterface;
use stdClass;

/**
 * Explicit JSON body parsing: content type, size and shape are all checked,
 * and the result is always a top-level JSON object.
 */
final class JsonBody
{
    public const MAX_BYTES = 65536;
    private const MAX_DEPTH = 16;
    private const MEDIA_TYPES = ['application/json', 'application/merge-patch+json'];

    /**
     * @return array<string, mixed>
     */
    public static function decode(ServerRequestInterface $request): array
    {
        $mediaType = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'), 2)[0]));
        if (!in_array($mediaType, self::MEDIA_TYPES, true)) {
            throw HttpProblem::unsupportedMediaType();
        }

        $raw = (string) $request->getBody();
        if (strlen($raw) > self::MAX_BYTES) {
            throw HttpProblem::payloadTooLarge(self::MAX_BYTES);
        }

        try {
            $decoded = json_decode($raw, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw HttpProblem::badRequest('Request body is not valid JSON.');
        }

        if (!$decoded instanceof stdClass) {
            throw HttpProblem::badRequest('Request body must be a JSON object.');
        }

        /** @var array<string, mixed> $fields */
        $fields = get_object_vars($decoded);

        return $fields;
    }
}
