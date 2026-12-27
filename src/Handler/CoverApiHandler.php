<?php

declare(strict_types=1);

namespace ArrCal\Handler;

use ArrCal\Domain\ArrInstance;
use ArrCal\Service\ArrClient;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use React\EventLoop\Loop;
use React\Http\Message\Response;
use React\Promise\PromiseInterface;
use React\Stream\ReadableStreamInterface;
use React\Stream\ThroughStream;

/**
 * Streams a poster from a configured Radarr or Sonarr instance.
 *
 * The upstream URL is built here from the validated instance and media id, so
 * the browser cannot make ArrCal request arbitrary upstream paths. The body is
 * streamed through without buffering and closed when the client disconnects.
 */
final class CoverApiHandler
{
    private const int MAX_BYTES = 5 * 1024 * 1024;

    private const float STREAM_TIMEOUT_SECONDS = 15.0;

    private const int VERSIONED_MAX_AGE = 31536000;

    private const int UNVERSIONED_MAX_AGE = 300;

    /** @var list<string> */
    private const array ALLOWED_IMAGE_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

    /** @var array<string, ArrInstance> */
    private readonly array $instances;

    /**
     * @param  array<string, ArrInstance>  $instances
     */
    public function __construct(
        private readonly ArrClient $client,
        array $instances,
    ) {
        $this->instances = $instances;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return PromiseInterface<Response>
     */
    public function __invoke(ServerRequestInterface $request, array $params = []): PromiseInterface
    {
        $instanceId = $params['instanceId'] ?? null;
        $mediaIdParam = $params['mediaId'] ?? null;

        if (
            ! \is_string($instanceId)
            || ! \is_string($mediaIdParam)
            || \preg_match('/\A[1-9]\d{0,9}\z/', $mediaIdParam) !== 1
        ) {
            return \React\Promise\resolve($this->errorResponse(404, 'Cover not found'));
        }

        $instance = $this->instances[$instanceId] ?? null;

        if (! $instance instanceof ArrInstance || ! $instance->isEnabled()) {
            return \React\Promise\resolve($this->errorResponse(404, 'Cover not found'));
        }

        $version = $request->getQueryParams()['v'] ?? null;
        $cacheControl = \is_string($version) && $version !== ''
            ? 'public, max-age='.self::VERSIONED_MAX_AGE.', immutable'
            : 'public, max-age='.self::UNVERSIONED_MAX_AGE;

        $mediaId = (int) $mediaIdParam;

        return $this->client->fetchCover($instance, $mediaId)->then(
            fn (ResponseInterface $upstream): Response => $this->upstreamResponse($upstream, $cacheControl),
            function (\Throwable $error) use ($instance, $mediaId): Response {
                \error_log('CoverApiHandler: '.$instance->id.'/'.$mediaId.': '.$error->getMessage());

                return $this->errorResponse(502, 'Cover unavailable');
            },
        );
    }

    private function upstreamResponse(ResponseInterface $upstream, string $cacheControl): Response
    {
        $body = $upstream->getBody();
        $stream = $body instanceof ReadableStreamInterface ? $body : null;

        if ($upstream->getStatusCode() === 404) {
            $stream?->close();

            return $this->errorResponse(404, 'Cover not found');
        }

        if ($upstream->getStatusCode() !== 200 || $stream === null) {
            $stream?->close();

            return $this->errorResponse(502, 'Cover unavailable');
        }

        $contentType = $this->imageContentType($upstream->getHeaderLine('Content-Type'));

        if ($contentType === null) {
            $stream->close();

            return $this->errorResponse(502, 'Cover unavailable');
        }

        $lengthHeader = \trim($upstream->getHeaderLine('Content-Length'));
        $contentLength = \ctype_digit($lengthHeader) ? (int) $lengthHeader : null;

        if ($contentLength !== null && ($contentLength <= 0 || $contentLength > self::MAX_BYTES)) {
            $stream->close();

            return $this->errorResponse(502, 'Cover unavailable');
        }

        $headers = [
            'Content-Type' => $contentType,
            'Cache-Control' => $cacheControl,
            'X-Content-Type-Options' => 'nosniff',
            'Connection' => 'close',
        ];

        if ($contentLength !== null) {
            $headers['Content-Length'] = (string) $contentLength;
        }

        return new Response(200, $headers, $this->limitStream($stream, self::MAX_BYTES));
    }

    private function limitStream(ReadableStreamInterface $upstream, int $maxBytes): ThroughStream
    {
        $received = 0;
        /** @var ?ThroughStream $output */
        $output = null;
        $output = new ThroughStream(function (mixed $data) use (&$received, &$output, $upstream, $maxBytes): string {
            $chunk = (string) $data;
            $received += \strlen($chunk);

            if ($received > $maxBytes) {
                $upstream->close();
                $output?->end();

                return '';
            }

            return $chunk;
        });

        $timer = Loop::addTimer(self::STREAM_TIMEOUT_SECONDS, function () use ($output, $upstream): void {
            $upstream->close();
            $output->end();
        });

        $output->on('close', function () use ($timer, $upstream): void {
            Loop::cancelTimer($timer);
            $upstream->close();
        });

        $upstream->on('close', function () use ($output, $timer): void {
            Loop::cancelTimer($timer);
            $output->end();
        });

        $upstream->pipe($output);

        return $output;
    }

    private function imageContentType(string $header): ?string
    {
        $type = \strtolower(\trim(\explode(';', $header, 2)[0]));

        return \in_array($type, self::ALLOWED_IMAGE_TYPES, true) ? $type : null;
    }

    private function errorResponse(int $status, string $message): Response
    {
        return new Response(
            $status,
            [
                'Content-Type' => 'application/json',
                'Cache-Control' => 'no-store',
            ],
            \json_encode(['error' => $message], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );
    }
}
