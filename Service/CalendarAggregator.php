<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\CalendarEntry;
use React\Promise\PromiseInterface;

/**
 * Core orchestrator that unifies Radarr and Sonarr calendar data.
 *
 * Accepts arrays of RadarrService and SonarrService instances to support
 * multi-instance setups (e.g., HD + 4K Radarr, Main + Anime Sonarr).
 * Each instance is fetched independently with per-instance cache keys.
 * Entries are tagged with instanceId and instanceLabel for frontend filtering.
 *
 * Gracefully degrades: if one instance fails, entries from the others are
 * still returned. If all fail, an empty result is provided.
 */
final class CalendarAggregator
{
    /**
     * @param  RadarrService[]  $radarrServices
     * @param  SonarrService[]  $sonarrServices
     */
    public function __construct(
        private readonly array $radarrServices,
        private readonly array $sonarrServices,
        private readonly ApiCache $cache,
    ) {}

    /**
     * Fetch the unified calendar for the month containing $monthStart.
     *
     * The visible 42-cell grid starts on the Sunday on or before the 1st.
     * Upstream data is fetched for the grid buffered by one day before and
     * two days after, in midnight UTC, so entries from UTC-12 to UTC+14 are
     * covered. The fetch range does not depend on the request timezone, which
     * keeps raw-data cache entries shared across timezones.
     *
     * Iterates over all RadarrService and SonarrService instances, fetching
     * calendar data for each independently. Per-instance cache keys prevent
     * collisions. All fetches are collected into a single Promise\all() for
     * maximum concurrency.
     *
     * @return PromiseInterface<array{calendarCells: array<int, array{date: string, day: int, entries: array}>, services: array{radarr: array<int, array{id: string, label: string|null, enabled: bool, url: string|null, error: string|null}>, sonarr: array<int, array{id: string, label: string|null, enabled: bool, url: string|null, error: string|null}>}}>
     */
    public function getCalendar(\DateTimeImmutable $monthStart, \DateTimeZone $timezone): PromiseInterface
    {
        $utc = new \DateTimeZone('UTC');
        $monthStart = new \DateTimeImmutable($monthStart->format('Y-m-01'), $utc);
        $firstDayOfWeek = (int) $monthStart->format('w');
        $gridStart = $monthStart->modify('-'.$firstDayOfWeek.' days');
        $gridEnd = $gridStart->modify('+41 days');
        $fetchStart = $gridStart->modify('-1 day');
        $fetchEnd = $gridEnd->modify('+2 days');

        $promises = [];

        // Build one promise per Radarr instance.
        foreach ($this->radarrServices as $instance) {
            $promises[] = $this->buildRadarrPromise($instance, $fetchStart, $fetchEnd);
        }

        // Build one promise per Sonarr instance.
        foreach ($this->sonarrServices as $instance) {
            $promises[] = $this->buildSonarrPromise($instance, $fetchStart, $fetchEnd);
        }

        // If no services are configured at all, resolve immediately.
        if ($promises === []) {
            return \React\Promise\resolve($this->buildEmptyResult($monthStart));
        }

        /** @var PromiseInterface<array{calendarCells: array<int, array{date: string, day: int, entries: array}>, services: array{radarr: array<int, array{id: string, label: string|null, enabled: bool, url: string|null, error: string|null}>, sonarr: array<int, array{id: string, label: string|null, enabled: bool, url: string|null, error: string|null}>}}> */
        return \React\Promise\all($promises)
            ->then(function (array $results) use ($monthStart, $gridStart, $gridEnd, $timezone): array {
                return $this->processResults($results, $monthStart, $gridStart, $gridEnd, $timezone);
            });
    }

    /**
     * Build a safe promise for a single RadarrService instance.
     *
     * If disabled, resolves immediately with the config error. If enabled,
     * fetches through the cache layer and catches any runtime errors so a
     * single broken instance never rejects the overall Promise\all().
     *
     * @return PromiseInterface<array{type: string, instanceId: string, instanceLabel: string|null, isEnabled: bool, baseUrl: string|null, configError: string|null, fetchError: string|null, data: array}>
     */
    private function buildRadarrPromise(
        RadarrService $instance,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
    ): PromiseInterface {
        $instanceId = $instance->getId();
        $instanceLabel = $instance->getLabel();
        $base = [
            'type' => 'radarr',
            'instanceId' => $instanceId,
            'instanceLabel' => $instanceLabel,
            'isEnabled' => $instance->isEnabled(),
            'baseUrl' => $instance->getBaseUrl(),
            'publicUrl' => $instance->getPublicUrl(),
            'configError' => $instance->getError(),
            'fetchError' => null,
            'data' => [],
        ];

        if (! $instance->isEnabled()) {
            return \React\Promise\resolve($base);
        }

        return $this->fetchWithCache(
            'radarr',
            $instanceId,
            fn (): PromiseInterface => $instance->fetchCalendar($start, $end),
            $start,
            $end,
        )->then(
            function (array $data) use ($base): array {
                return \array_merge($base, ['data' => $data, 'fetchError' => null]);
            },
            function (\Throwable $e) use ($base): array {
                $msg = $e->getMessage();
                \error_log('CalendarAggregator: Radarr instance '.$base['instanceId'].' error: '.$msg);

                return \array_merge($base, ['data' => [], 'fetchError' => $msg]);
            },
        );
    }

    /**
     * Build a safe promise for a single SonarrService instance.
     *
     * If disabled, resolves immediately with the config error. If enabled,
     * fetches through the cache layer and catches any runtime errors so a
     * single broken instance never rejects the overall Promise\all().
     *
     * @return PromiseInterface<array{type: string, instanceId: string, instanceLabel: string|null, isEnabled: bool, baseUrl: string|null, publicUrl: string|null, configError: string|null, calendarError: string|null, data: array}>
     */
    private function buildSonarrPromise(
        SonarrService $instance,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
    ): PromiseInterface {
        $instanceId = $instance->getId();
        $instanceLabel = $instance->getLabel();
        $base = [
            'type' => 'sonarr',
            'instanceId' => $instanceId,
            'instanceLabel' => $instanceLabel,
            'isEnabled' => $instance->isEnabled(),
            'baseUrl' => $instance->getBaseUrl(),
            'publicUrl' => $instance->getPublicUrl(),
            'configError' => $instance->getError(),
            'calendarError' => null,
            'data' => [],
        ];

        if (! $instance->isEnabled()) {
            return \React\Promise\resolve($base);
        }

        return $this->fetchWithCache(
            'sonarr',
            $instanceId,
            fn (): PromiseInterface => $instance->fetchCalendar($start, $end),
            $start,
            $end,
        )->then(
            function (array $data) use ($base): array {
                return \array_merge($base, ['data' => $data, 'calendarError' => null]);
            },
            function (\Throwable $e) use ($base): array {
                $msg = $e->getMessage();
                \error_log('CalendarAggregator: Sonarr instance '.$base['instanceId'].' error: '.$msg);

                return \array_merge($base, ['data' => [], 'calendarError' => $msg]);
            },
        );
    }

    /**
     * Process the resolved instance results: transform entries, build service
     * status arrays, sort, group, and assemble the final result.
     *
     * @param  array<int, array>  $results  Resolved per-instance promise results
     * @return array{calendarCells: array, services: array{radarr: array, sonarr: array}}
     */
    private function processResults(
        array $results,
        \DateTimeImmutable $monthStart,
        \DateTimeImmutable $gridStart,
        \DateTimeImmutable $gridEnd,
        \DateTimeZone $timezone,
    ): array {
        $entries = [];
        $radarrServices = [];
        $sonarrServices = [];

        foreach ($results as $result) {
            $type = $result['type'];

            if ($type === 'radarr') {
                $radarrServices[] = $this->buildRadarrStatus($result);
                $entries = \array_merge(
                    $entries,
                    $this->transformRadarrEntries(
                        $result['data'],
                        (string) ($result['publicUrl'] ?? $result['baseUrl'] ?? ''),
                        $result['instanceId'],
                        $result['instanceLabel'],
                        $gridStart,
                        $gridEnd,
                        $timezone,
                    ),
                );
            } else {
                // sonarr
                $sonarrServices[] = $this->buildSonarrStatus($result);

                $entries = \array_merge(
                    $entries,
                    $this->transformSonarrEntries(
                        $result['data'],
                        (string) ($result['publicUrl'] ?? $result['baseUrl'] ?? ''),
                        $result['instanceId'],
                        $result['instanceLabel'],
                        $timezone,
                    ),
                );
            }
        }

        return $this->buildResult($entries, $monthStart, $radarrServices, $sonarrServices);
    }

    /**
     * Extract a Radarr service-status object from an instance result.
     *
     * The `url` field exposed to the frontend is the public URL (or falls back
     * to the internal URL if no public URL was configured).
     *
     * @param  array{instanceId: string, instanceLabel: string|null, isEnabled: bool, baseUrl: string|null, publicUrl: string|null, configError: string|null, fetchError: string|null}  $result
     * @return array{id: string, label: string|null, enabled: bool, url: string|null, error: string|null}
     */
    private function buildRadarrStatus(array $result): array
    {
        return [
            'id' => $result['instanceId'],
            'label' => $result['instanceLabel'],
            'enabled' => $result['isEnabled'],
            'url' => $result['publicUrl'] ?? $result['baseUrl'],
            'error' => $result['fetchError'] ?? $result['configError'],
        ];
    }

    /**
     * Extract a Sonarr service-status object from an instance result.
     *
     * The `url` field exposed to the frontend is the public URL (or falls back
     * to the internal URL if no public URL was configured).
     *
     * @param  array{instanceId: string, instanceLabel: string|null, isEnabled: bool, baseUrl: string|null, publicUrl: string|null, configError: string|null, calendarError: string|null}  $result
     * @return array{id: string, label: string|null, enabled: bool, url: string|null, error: string|null}
     */
    private function buildSonarrStatus(array $result): array
    {
        $error = $result['calendarError'] ?? $result['configError'];

        return [
            'id' => $result['instanceId'],
            'label' => $result['instanceLabel'],
            'enabled' => $result['isEnabled'],
            'url' => $result['publicUrl'] ?? $result['baseUrl'],
            'error' => $error,
        ];
    }

    /**
     * Build an empty result when no services are configured at all.
     *
     * @return array{calendarCells: array, services: array{radarr: array, sonarr: array}}
     */
    private function buildEmptyResult(\DateTimeImmutable $start): array
    {
        $monthMeta = $this->buildMonthMeta($start);
        $calendarCells = $this->buildCalendarCells([], $monthMeta);

        return [
            'calendarCells' => $calendarCells,
            'services' => [
                'radarr' => [],
                'sonarr' => [],
            ],
        ];
    }

    /**
     * Build the calendar-day cell grid for template rendering.
     *
     * Generates a 6-week grid (42 cells max) starting from Sunday. Each cell
     * contains the date, day number, flags for current-month and today, and
     * any entries belonging to that day (converted to template-safe arrays).
     *
     * Pure function — no side effects.
     *
     * @param  array<string, CalendarEntry[]>  $groupedEntries  Entries keyed by 'Y-m-d'
     * @param  array<string, mixed>  $monthMeta  Calendar metadata from buildMonthMeta()
     * @return array<int, array{date: string, day: int, entries: array}>
     */
    public function buildCalendarCells(array $groupedEntries, array $monthMeta): array
    {
        $year = (int) $monthMeta['year'];
        $month = (int) $monthMeta['month'];
        $firstDayOfWeek = (int) $monthMeta['firstDayOfWeek'];
        $daysInMonth = (int) $monthMeta['daysInMonth'];
        $prevMonthDays = (int) $monthMeta['prevMonthDays'];

        $cells = [];

        // Previous month's trailing days (fills cells before the 1st)
        $prevMonthStart = $prevMonthDays - $firstDayOfWeek + 1;
        $prevYear = $month === 1 ? $year - 1 : $year;
        $prevMonth = $month === 1 ? 12 : $month - 1;

        for ($day = $prevMonthStart; $day <= $prevMonthDays; $day++) {
            $dateStr = \sprintf('%04d-%02d-%02d', $prevYear, $prevMonth, $day);
            $cells[] = $this->buildCell($dateStr, $day, $groupedEntries);
        }

        // Current month
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $dateStr = \sprintf('%04d-%02d-%02d', $year, $month, $day);
            $cells[] = $this->buildCell($dateStr, $day, $groupedEntries);
        }

        // Next month (fill remaining cells to reach 42)
        $remaining = 42 - \count($cells);
        $nextYear = $month === 12 ? $year + 1 : $year;
        $nextMonth = $month === 12 ? 1 : $month + 1;

        for ($day = 1; $day <= $remaining; $day++) {
            $dateStr = \sprintf('%04d-%02d-%02d', $nextYear, $nextMonth, $day);
            $cells[] = $this->buildCell($dateStr, $day, $groupedEntries);
        }

        return $cells;
    }

    /**
     * Fetch data from a service, using cache if available.
     *
     * Cache keys now include the instance ID to avoid collisions between
     * multiple instances of the same service type.
     *
     * @param  string  $service  Service identifier ('radarr', 'sonarr')
     * @param  string  $instanceId  Per-instance discriminator for cache key
     * @param  callable(): PromiseInterface  $fetcher  Async function returning a promise
     * @return PromiseInterface<array>
     */
    private function fetchWithCache(
        string $service,
        string $instanceId,
        callable $fetcher,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
    ): PromiseInterface {
        $cacheKey = $service.':'.$instanceId.':'.$start->format('Y-m-d').':'.$end->format('Y-m-d');
        $cached = $this->cache->get($cacheKey);

        if ($cached !== null) {
            /** @var array $cached */
            return \React\Promise\resolve($cached);
        }

        /** @var PromiseInterface<array> */
        $promise = $fetcher();

        return $promise->then(function (array $result) use ($cacheKey): array {
            $this->cache->set($cacheKey, $result);

            return $result;
        });
    }

    /**
     * Transform raw Radarr API responses into CalendarEntry DTOs.
     *
     * Emits one entry per non-null release date, using the date part as-is
     * since Radarr release dates are calendar dates. Dates outside the visible
     * grid are skipped.
     *
     * The $publicUrl parameter is used to construct clickable links to
     * media items in the Radarr web UI. This may differ from the internal
     * API URL used by RadarrService for API calls.
     *
     * @param  array<int, array<string, mixed>>  $rawMovies
     * @return CalendarEntry[]
     */
    private function transformRadarrEntries(
        array $rawMovies,
        string $publicUrl = '',
        ?string $instanceId = null,
        ?string $instanceLabel = null,
        ?\DateTimeImmutable $gridStart = null,
        ?\DateTimeImmutable $gridEnd = null,
        ?\DateTimeZone $timezone = null,
    ): array {
        $entries = [];
        $gridStartDate = $gridStart?->format('Y-m-d');
        $gridEndDate = $gridEnd?->format('Y-m-d');

        $releaseFields = [
            'inCinemas' => 'In Cinemas',
            'digitalRelease' => 'Digital',
            'physicalRelease' => 'Physical',
        ];

        foreach ($rawMovies as $movie) {
            foreach ($releaseFields as $field => $releaseType) {
                $rawDate = $movie[$field] ?? null;

                if (! \is_string($rawDate) || \preg_match('/^\d{4}-\d{2}-\d{2}/', $rawDate) !== 1) {
                    continue;
                }

                $date = \substr($rawDate, 0, 10);

                if ($gridStartDate !== null && $date < $gridStartDate) {
                    continue;
                }

                if ($gridEndDate !== null && $date > $gridEndDate) {
                    continue;
                }

                $entries[] = CalendarEntry::fromRadarrResponse(
                    $movie,
                    $date,
                    $publicUrl,
                    $releaseType,
                    $instanceId,
                    $instanceLabel,
                    $timezone,
                );
            }
        }

        return $entries;
    }

    /**
     * Transform raw Sonarr API responses into CalendarEntry DTOs.
     *
     * Groups each episode by the calendar day of its airDateUtc in the
     * request timezone.
     *
     * The $publicUrl parameter is used to construct clickable links to
     * media items in the Sonarr web UI. This may differ from the internal
     * API URL used by SonarrService for API calls.
     *
     * @param  array<int, array<string, mixed>>  $rawEpisodes
     * @return CalendarEntry[]
     */
    private function transformSonarrEntries(
        array $rawEpisodes,
        string $publicUrl = '',
        ?string $instanceId = null,
        ?string $instanceLabel = null,
        ?\DateTimeZone $timezone = null,
    ): array {
        $entries = [];
        $timezone ??= new \DateTimeZone('UTC');
        $utc = new \DateTimeZone('UTC');

        foreach ($rawEpisodes as $episode) {
            $airDateUtc = $episode['airDateUtc'] ?? null;

            if (! \is_string($airDateUtc)) {
                continue;
            }

            $dateStr = (new \DateTimeImmutable($airDateUtc, $utc))
                ->setTimezone($timezone)
                ->format('Y-m-d');
            $entries[] = CalendarEntry::fromSonarrResponse(
                $episode,
                $dateStr,
                $publicUrl,
                $instanceId,
                $instanceLabel,
            );
        }

        return $entries;
    }

    /**
     * Merge entries, sort by date, group, and build the complete result array.
     *
     * @param  CalendarEntry[]  $entries
     * @param  array<int, array{id: string, label: string|null, enabled: bool, url: string|null, error: string|null}>  $radarrServices
     * @param  array<int, array{id: string, label: string|null, enabled: bool, url: string|null, error: string|null}>  $sonarrServices
     * @return array{calendarCells: array, services: array{radarr: array, sonarr: array}}
     */
    private function buildResult(
        array $entries,
        \DateTimeImmutable $monthStart,
        array $radarrServices,
        array $sonarrServices,
    ): array {
        // Sort by date ascending
        \usort($entries, static fn (CalendarEntry $a, CalendarEntry $b): int => $a->date <=> $b->date);

        // Group by date
        $groupedEntries = [];

        foreach ($entries as $entry) {
            $key = $entry->date->format('Y-m-d');
            $groupedEntries[$key][] = $entry;
        }

        $monthMeta = $this->buildMonthMeta($monthStart);

        $calendarCells = $this->buildCalendarCells($groupedEntries, $monthMeta);

        return [
            'calendarCells' => $calendarCells,
            'services' => [
                'radarr' => $radarrServices,
                'sonarr' => $sonarrServices,
            ],
        ];
    }

    /**
     * Build the month metadata array for template rendering.
     *
     * @return array<string, mixed>
     */
    private function buildMonthMeta(\DateTimeImmutable $start): array
    {
        $firstDay = $start->modify('first day of this month');

        return [
            'year' => (int) $start->format('Y'),
            'month' => (int) $start->format('n'),
            'monthName' => $start->format('F'),
            'yearMonth' => $start->format('Y-m'),
            'firstDayOfWeek' => (int) $firstDay->format('w'),
            'daysInMonth' => (int) $firstDay->format('t'),
            'prevMonthDays' => (int) $start->modify('first day of last month')->format('t'),
            'prevYearMonth' => $start->modify('first day of last month')->format('Y-m'),
            'nextYearMonth' => $start->modify('first day of next month')->format('Y-m'),
        ];
    }

    /**
     * Build a single calendar cell.
     *
     * @param  array<string, CalendarEntry[]>  $groupedEntries
     * @return array{date: string, day: int, entries: array}
     */
    private function buildCell(
        string $dateStr,
        int $day,
        array $groupedEntries,
    ): array {
        return [
            'date' => $dateStr,
            'day' => $day,
            'entries' => \array_map(
                static fn (CalendarEntry $entry): array => $entry->toArray(),
                $groupedEntries[$dateStr] ?? [],
            ),
        ];
    }
}
