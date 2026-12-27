<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\ArrInstanceType;
use Psr\Http\Message\ResponseInterface;
use React\Http\Browser;
use React\Http\Message\ResponseException;
use React\Promise\PromiseInterface;

final class ArrClient
{
    public function __construct(
        private readonly Browser $browser,
    ) {}

    /**
     * @return PromiseInterface<array<int, mixed>>
     */
    public function fetchCalendar(
        ArrInstance $instance,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
    ): PromiseInterface {
        $utc = new \DateTimeZone('UTC');
        $url = \sprintf(
            '%s/api/v3/calendar?start=%s&end=%s&unmonitored=false%s',
            $instance->url,
            $start->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
            $end->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
            $instance->type === ArrInstanceType::Sonarr ? '&includeSeries=true' : '',
        );

        return $this->getJson($instance, $url);
    }

    /**
     * @return PromiseInterface<array<int, mixed>>
     */
    public function fetchQueue(ArrInstance $instance): PromiseInterface
    {
        return $this->getJson($instance, \sprintf('%s/api/v3/queue/details', $instance->url));
    }

    /**
     * @return PromiseInterface<array<int, mixed>>
     */
    private function getJson(ArrInstance $instance, string $url): PromiseInterface
    {
        $service = $instance->type->serviceName();

        return $this->browser->get(
            $url,
            [
                'X-Api-Key' => $instance->apiKey,
                'Accept' => 'application/json',
            ],
        )->then(
            static function (ResponseInterface $response) use ($service): array {
                $body = (string) $response->getBody();
                $data = \json_decode($body, true);

                if (! \is_array($data) || ! \array_is_list($data)) {
                    throw new \RuntimeException("{$service} API error: Invalid JSON response");
                }

                return $data;
            },
            static function (\Throwable $error) use ($service): never {
                if ($error instanceof ResponseException) {
                    $response = $error->getResponse();
                    throw new \RuntimeException(
                        \sprintf(
                            '%s API error: %d %s',
                            $service,
                            $response->getStatusCode(),
                            $response->getReasonPhrase(),
                        ),
                        $response->getStatusCode(),
                        $error,
                    );
                }

                throw new \RuntimeException(
                    \sprintf('%s API error: %s', $service, $error->getMessage()),
                    (int) $error->getCode(),
                    $error,
                );
            },
        );
    }

    /**
     * Request a small poster as a streaming response.
     *
     * Redirects are not followed so the API key is never sent to another host.
     *
     * @return PromiseInterface<ResponseInterface>
     */
    public function fetchCover(ArrInstance $instance, int $mediaId): PromiseInterface
    {
        $service = $instance->type->serviceName();
        $baseUrl = $instance->url;
        $apiKey = $instance->apiKey;

        if ($baseUrl === null || $apiKey === null) {
            return \React\Promise\reject(new \RuntimeException("{$service} API error: Instance is not configured"));
        }

        $url = \sprintf('%s/api/v3/mediacover/%d/poster-250.jpg', \rtrim($baseUrl, '/'), $mediaId);

        return $this->browser
            ->withFollowRedirects(false)
            ->withRejectErrorResponse(false)
            ->requestStreaming(
                'GET',
                $url,
                [
                    'X-Api-Key' => $apiKey,
                    'Accept' => 'image/jpeg, image/png, image/gif, image/webp',
                ],
            )->then(
                null,
                static function (\Throwable $error) use ($service): never {
                    throw new \RuntimeException(
                        \sprintf('%s API error: %s', $service, $error->getMessage()),
                        (int) $error->getCode(),
                        $error,
                    );
                },
            );
    }
}
