<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use Psr\Http\Message\ResponseInterface;
use React\Http\Browser;
use React\Http\Message\ResponseException;
use React\Promise\PromiseInterface;

/**
 * Async HTTP client for the Sonarr API (v3).
 *
 * Wraps ReactPHP's Browser to provide non-blocking access to Sonarr
 * endpoints.
 */
final class SonarrService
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
     * Fetch calendar entries from Sonarr for the given date range.
     *
     * Returns an empty array if Sonarr is not configured.
     *
     * @return PromiseInterface<array> Resolves to the decoded JSON response array
     */
    public function fetchCalendar(
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
    ): PromiseInterface {
        if (! $this->instance->isEnabled()) {
            return \React\Promise\resolve([]);
        }

        $utc = new \DateTimeZone('UTC');
        $url = \sprintf(
            '%s/api/v3/calendar?start=%s&end=%s&unmonitored=false&includeSeries=true',
            $this->instance->url,
            $start->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
            $end->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
        );

        $headers = [
            'X-Api-Key' => $this->instance->apiKey,
            'Accept' => 'application/json',
        ];

        /** @var PromiseInterface<array> */
        return $this->browser->get($url, $headers)->then(
            $this->handleSuccess(...),
            $this->handleError(...),
        );
    }

    public function getBaseUrl(): ?string
    {
        return $this->instance->url;
    }

    public function getPublicUrl(): ?string
    {
        return $this->instance->publicUrl;
    }

    /**
     * Process a successful HTTP response and decode the JSON body.
     */
    private function handleSuccess(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        /** @var array|null $data */
        $data = \json_decode($body, true);

        if (! \is_array($data)) {
            throw new \RuntimeException('Sonarr API error: Invalid JSON response');
        }

        return $data;
    }

    /**
     * Wrap connection or HTTP errors into a descriptive RuntimeException.
     */
    private function handleError(\Throwable $error): never
    {
        if ($error instanceof ResponseException) {
            $response = $error->getResponse();
            throw new \RuntimeException(
                \sprintf(
                    'Sonarr API error: %d %s',
                    $response->getStatusCode(),
                    $response->getReasonPhrase(),
                ),
                $response->getStatusCode(),
                $error,
            );
        }

        throw new \RuntimeException(
            \sprintf('Sonarr API error: %s', $error->getMessage()),
            (int) $error->getCode(),
            $error,
        );
    }
}
