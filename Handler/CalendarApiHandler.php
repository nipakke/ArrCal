<?php

declare(strict_types=1);

namespace ArrCal\Handler;

use ArrCal\Service\CalendarAggregator;
use Psr\Http\Message\ServerRequestInterface;
use React\Http\Message\Response;
use React\Promise\PromiseInterface;

/**
 * JSON API handler for the calendar endpoint.
 *
 * Returns aggregated Radarr + Sonarr calendar data as JSON,
 * grouped by date with pre-computed calendar grid cells.
 * Used by the Svelte frontend.
 *
 * Query parameters:
 *   - month=2026-06  (YYYY-MM, defaults to the current month)
 *   - tz=America%2FNew_York  (IANA timezone, defaults to UTC)
 *   - refresh=1  (bypasses caches and waits for upstream)
 */
final class CalendarApiHandler
{
    private const int YEAR_MIN = 2020;

    private const int YEAR_MAX = 2099;

    public function __construct(
        private readonly CalendarAggregator $aggregator,
    ) {}

    public function __invoke(ServerRequestInterface $request): PromiseInterface
    {
        $params = $request->getQueryParams();
        $timezone = $this->parseTimezone($params);
        $monthStart = $this->parseMonthStart($params, $timezone);

        if ($monthStart instanceof Response) {
            return \React\Promise\resolve($monthStart);
        }

        $refresh = ($params['refresh'] ?? null) === '1';

        return $this->aggregator->getCalendar($monthStart, $timezone, $refresh)
            ->then(
                fn (array $result): Response => $this->jsonResponse($result),
                fn (\Throwable $e): Response => $this->errorResponse($e),
            );
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function parseMonthStart(array $params, \DateTimeZone $timezone): \DateTimeImmutable|Response
    {
        if (! \array_key_exists('month', $params) || $params['month'] === null || $params['month'] === '') {
            return new \DateTimeImmutable(
                (new \DateTimeImmutable('now', $timezone))->format('Y-m').'-01',
                new \DateTimeZone('UTC'),
            );
        }

        $monthParam = $params['month'];

        if (! \is_string($monthParam) || \preg_match('/\A(\d{4})-(\d{2})\z/', $monthParam, $matches) !== 1) {
            return $this->badRequestResponse('Invalid month parameter. Expected YYYY-MM.');
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];

        if ($year < self::YEAR_MIN || $year > self::YEAR_MAX || $month < 1 || $month > 12) {
            return $this->badRequestResponse('Invalid month parameter. Expected YYYY-MM between 2020-01 and 2099-12.');
        }

        return new \DateTimeImmutable(
            \sprintf('%04d-%02d-01', $year, $month),
            new \DateTimeZone('UTC'),
        );
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function parseTimezone(array $params): \DateTimeZone
    {
        $tz = $params['tz'] ?? null;

        if (\is_string($tz) && $tz !== '') {
            try {
                return new \DateTimeZone($tz);
            } catch (\Throwable) {
            }
        }

        return new \DateTimeZone('UTC');
    }

    private function jsonResponse(array $result): Response
    {
        $body = \json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new Response(
            200,
            ['Content-Type' => 'application/json', 'Access-Control-Allow-Origin' => '*'],
            $body,
        );
    }

    private function badRequestResponse(string $error): Response
    {
        return new Response(
            400,
            ['Content-Type' => 'application/json', 'Access-Control-Allow-Origin' => '*'],
            \json_encode(['error' => $error], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );
    }

    private function errorResponse(\Throwable $e): Response
    {
        $body = \json_encode([
            'error' => 'Unable to load calendar data.',
            'detail' => $e->getMessage(),
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new Response(
            500,
            ['Content-Type' => 'application/json', 'Access-Control-Allow-Origin' => '*'],
            $body,
        );
    }
}
