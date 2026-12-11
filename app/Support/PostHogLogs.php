<?php

namespace App\Support;

use OpenTelemetry\API\Logs\LoggerInterface;
use OpenTelemetry\API\Logs\LogRecord;
use OpenTelemetry\Contrib\Otlp\LogsExporter;
use OpenTelemetry\Contrib\Otlp\OtlpHttpTransportFactory;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Common\Time\ClockFactory;
use OpenTelemetry\SDK\Logs\LoggerProvider;
use OpenTelemetry\SDK\Logs\Processor\BatchLogRecordProcessor;
use OpenTelemetry\SDK\Resource\ResourceInfo;
use OpenTelemetry\SDK\Resource\ResourceInfoFactory;
use Throwable;

/**
 * Dedicated PostHog log exporter (OTLP over HTTP).
 *
 * Only lines emitted through this class are sent to PostHog Logs; the application's
 * existing loggers are untouched. Everything here is best-effort: a missing token or
 * package, or any exporter error, silently turns logging into a no-op.
 */
class PostHogLogs
{
    private const SEVERITY_NUMBERS = [
        'DEBUG' => 5,
        'INFO' => 9,
        'WARN' => 13,
        'ERROR' => 17,
    ];

    private static bool $booted = false;

    private static ?LoggerProvider $provider = null;

    private static ?LoggerInterface $logger = null;

    /** @param array<string, scalar|null> $attributes */
    public static function info(string $message, array $attributes = []): void
    {
        self::emit('INFO', $message, $attributes);
    }

    /** @param array<string, scalar|null> $attributes */
    public static function warn(string $message, array $attributes = []): void
    {
        self::emit('WARN', $message, $attributes);
    }

    /** @param array<string, scalar|null> $attributes */
    public static function error(string $message, array $attributes = []): void
    {
        self::emit('ERROR', $message, $attributes);
    }

    /** @param array<string, scalar|null> $attributes */
    private static function emit(string $level, string $message, array $attributes): void
    {
        try {
            $logger = self::logger();
            if ($logger === null) {
                return;
            }

            $logger->emit(
                (new LogRecord($message))
                    ->setSeverityText($level)
                    ->setSeverityNumber(self::SEVERITY_NUMBERS[$level])
                    ->setAttributes(array_filter($attributes, static fn ($value) => $value !== null))
            );
        } catch (Throwable) {
            // Logging must never affect the request.
        }
    }

    private static function logger(): ?LoggerInterface
    {
        if (self::$booted) {
            return self::$logger;
        }
        self::$booted = true;

        $token = trim((string) config('logging.posthog.api_key', ''));
        $host = rtrim(trim((string) config('logging.posthog.host', '')), '/');

        if (! config('logging.posthog.enabled', true) || $token === '' || $host === '') {
            return null;
        }

        // Package not installed yet: stay a no-op instead of breaking the app.
        if (! class_exists(LoggerProvider::class) || ! class_exists(LogsExporter::class)) {
            return null;
        }

        try {
            $transport = (new OtlpHttpTransportFactory)->create(
                $host.'/i/v1/logs',
                'application/json',
                ['Authorization' => 'Bearer '.$token],
                null,
                3.0, // short timeout so a slow PostHog host cannot stall the app
                100,
                0, // no retries
            );

            $resource = ResourceInfoFactory::emptyResource()->merge(ResourceInfo::create(Attributes::create([
                'service.name' => (string) config('app.name', 'laravel'),
                'deployment.environment' => (string) config('app.env', 'production'),
            ])));

            // Batched: records are queued during the request and exported at shutdown, never inline.
            $processor = new BatchLogRecordProcessor(new LogsExporter($transport), ClockFactory::getDefault());

            self::$provider = LoggerProvider::builder()
                ->setResource($resource)
                ->addLogRecordProcessor($processor)
                ->build();

            register_shutdown_function(static function (): void {
                try {
                    self::$provider?->shutdown();
                } catch (Throwable) {
                    // Ignore delivery errors at shutdown.
                }
            });

            // Logger comes from the provider built above, not the global logs API.
            self::$logger = self::$provider->getLogger('guit4r-webapp');
        } catch (Throwable) {
            self::$logger = null;
        }

        return self::$logger;
    }
}
