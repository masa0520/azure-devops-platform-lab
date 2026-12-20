<?php

declare(strict_types=1);

namespace App\Telemetry;

use OpenTelemetry\Context\Propagation\PropagationGetterInterface;

/**
 * Reads propagation headers from a PSR-7 header map (case-insensitive names,
 * list values).
 */
final class HeaderGetter implements PropagationGetterInterface
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    /**
     * @param mixed $carrier
     *
     * @return list<string>
     */
    public function keys($carrier): array
    {
        if (!is_array($carrier)) {
            return [];
        }

        return array_map(static fn (int|string $key): string => strtolower((string) $key), array_keys($carrier));
    }

    /**
     * @param mixed $carrier
     */
    public function get($carrier, string $key): ?string
    {
        if (!is_array($carrier)) {
            return null;
        }
        foreach ($carrier as $name => $values) {
            if (strcasecmp((string) $name, $key) === 0) {
                // A propagation header sent more than once is ambiguous: ignore it
                // and start a new trace rather than guess which one is real.
                $values = is_array($values) ? array_values($values) : [$values];

                return count($values) === 1 && is_string($values[0]) ? $values[0] : null;
            }
        }

        return null;
    }
}
