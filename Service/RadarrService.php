<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use Psr\Http\Message\ResponseInterface;
use React\Http\Browser;
use React\Http\Message\ResponseException;
use React\Promise\PromiseInterface;

/**
 * Async HTTP client for the Radarr API (v3).
 *
 * Wraps ReactPHP's Browser to provide non-blocking access to Radarr
 * endpoints. The injected Browser can be pre-configured with a base URL
 * and connection options, making it fully testable with a mock or
 * a loop-bound HTTP client.
 */
final class RadarrService
{
    public function __construct(
        private readonly Browser $browser,
        private readonly ArrInstance $instance,
    ) {}

    public function getId(): string
    {
        return $this->instance->id;
    }

    public function getLabel(): ?string
    {
        return $this->instance->label;
    }

    public function isEnabled(): bool
    {
        return $this->instance->isEnabled();
    }

    public function getError(): ?string
    {
        return $this->instance->error;
    }

    /**
     * Fetch the Radarr calendar for a given date range.
     *
     * Calls GET /api/v3/calendar with unmonitored movies excluded and
     * explicit UTC timestamps.
     * Returns an empty array if Radarr is not configured.
     *
     * @return PromiseInterface<array<int, array<string, mixed>>>
     */
    public function fetchCalendar(\DateTimeImmutable $start, \DateTimeImmutable $end): PromiseInterface
    {
        if (! $this->instance->isEnabled()) {
            return \React\Promise\resolve([]);
        }

        $utc = new \DateTimeZone('UTC');
        $url = \sprintf(
            '%s/api/v3/calendar?start=%s&end=%s&unmonitored=false',
            $this->instance->url,
            $start->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
            $end->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
        );

        return $this->browser->get(
            $url,
            ['X-Api-Key' => $this->instance->apiKey],
        )->then(
            static function (ResponseInterface $response): array {
                $body = (string) $response->getBody();
                $data = \json_decode($body, true);

                if (! \is_array($data)) {
                    throw new \RuntimeException(
                        'Radarr API returned unexpected response format',
                    );
                }

                return $data;
            },
            static function (\Throwable $error): never {
                if ($error instanceof ResponseException) {
                    $response = $error->getResponse();
                    throw new \RuntimeException(
                        \sprintf(
                            'Radarr API error: %d %s',
                            $response->getStatusCode(),
                            $response->getReasonPhrase(),
                        ),
                        $response->getStatusCode(),
                        $error,
                    );
                }

                throw new \RuntimeException(
                    \sprintf('Radarr API error: %s', $error->getMessage()),
                    (int) $error->getCode(),
                    $error,
                );
            },
        );
    }

    /**
     * Return the configured Radarr base URL, or null if not configured.
     *
     * This is the internal URL used for API calls.
     */
    public function getBaseUrl(): ?string
    {
        return $this->instance->url;
    }

    public function getPublicUrl(): ?string
    {
        return $this->instance->publicUrl;
    }
}
