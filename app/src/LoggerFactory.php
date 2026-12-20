<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;
use App\Telemetry\TraceContextProcessor;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Psr\Log\LoggerInterface;

/**
 * JSON logs to stderr. php-fpm forwards worker stderr to the container log
 * stream (catch_workers_output), which Container Apps ships to Log Analytics.
 */
final class LoggerFactory
{
    public static function create(string $level, string $stream = 'php://stderr'): LoggerInterface
    {
        $monologLevel = match (strtolower($level)) {
            'debug' => Level::Debug,
            'info' => Level::Info,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            'critical' => Level::Critical,
            'alert' => Level::Alert,
            'emergency' => Level::Emergency,
            default => throw new InvalidArgumentException(sprintf('Unknown log level %s', $level)),
        };
        $handler = new StreamHandler($stream, $monologLevel);
        $formatter = new JsonFormatter(JsonFormatter::BATCH_MODE_NEWLINES, appendNewline: true, includeStacktraces: false);
        $handler->setFormatter($formatter);

        return new Logger('api', [$handler], [new TraceContextProcessor()]);
    }
}
