<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\CalendarEntry;
use React\Promise\PromiseInterface;

/**
 * Core orchestrator that unifies Radarr and Sonarr calendar data.
 *
 * Accepts ArrInstance values to support multi-instance setups (e.g. HD + 4K
 * Radarr, Main + Anime Sonarr). Each instance is fetched independently with
 * per-instance cache keys. Entries are tagged with instanceId and
 * instanceLabel for frontend filtering.
 *
 * Gracefully degrades: if one instance fails, entries from the others are
 * still returned. If all fail, an empty result is provided.
 */
final class CalendarAggregator
{
    /**
     * @param  list<CalendarSource>  $sources
     */
    public function __construct(
        private readonly array $sources,
    ) {}

    /**
     * Fetch the unified calendar for the month containing $monthStart.
     *
     * The visible 42-cell grid starts on the Sunday on or before the 1st.
     * Upstream data is fetched for the grid buffered by one day before and
     * two days after, in midnight UTC, so entries from UTC-12 to UTC+14 are
     * covered. The fetch range does not depend on the request timezone, which
     * keeps cached records shared across timezones.
     *
     * @return PromiseInterface<array{calendarCells: array<int, array{date: string, day: int, entries: array}>, services: array{radarr: array<int, array{id: string, label: string|null, enabled: bool, url: string|null, error: string|null, fetchedAt: string|null, refreshing: bool}>, sonarr: array<int, array{id: string, label: string|null, enabled: bool, url: string|null, error: string|null, fetchedAt: string|null, refreshing: bool}>}}>
     */
    public function getCalendar(\DateTimeImmutable $monthStart, \DateTimeZone $timezone, bool $refresh = false): PromiseInterface
    {
        $utc = new \DateTimeZone('UTC');
        $monthStart = new \DateTimeImmutable($monthStart->format('Y-m-01'), $utc);
        $firstDayOfWeek = (int) $monthStart->format('w');
        $gridStart = $monthStart->modify('-'.$firstDayOfWeek.' days');
        $gridEnd = $gridStart->modify('+41 days');
        $fetchStart = $gridStart->modify('-1 day');
        $fetchEnd = $gridEnd->modify('+2 days');

        $promises = [];

        foreach ($this->sources as $source) {
            $promises[] = $this->buildSourcePromise(
                $source,
                $fetchStart,
                $fetchEnd,
                $gridStart,
                $gridEnd,
                $timezone,
                $refresh,
            );
        }

        if ($promises === []) {
            return \React\Promise\resolve(
                $this->buildResult([], $monthStart, ['radarr' => [], 'sonarr' => []]),
            );
        }

        /** @var PromiseInterface<array<int, array{instance: ArrInstance, entries: list<CalendarEntry>, error: string|null, fetchedAt: int|null, refreshing: bool}>> $all */
        $all = \React\Promise\all($promises);

        return $all->then(function (array $results) use ($monthStart): array {
            return $this->processResults($results, $monthStart);
        });
    }

    /**
     * @return PromiseInterface<array{instance: ArrInstance, entries: list<CalendarEntry>, error: string|null, fetchedAt: int|null, refreshing: bool}>
     */
    private function buildSourcePromise(
        CalendarSource $source,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
        \DateTimeImmutable $gridStart,
        \DateTimeImmutable $gridEnd,
        \DateTimeZone $timezone,
        bool $refresh,
    ): PromiseInterface {
        $instance = $source->getInstance();

        if (! $instance->isEnabled()) {
            return \React\Promise\resolve([
                'instance' => $instance,
                'entries' => [],
                'error' => $instance->error,
                'fetchedAt' => null,
                'refreshing' => false,
            ]);
        }

        $mapper = $source->getMapper();

        return $source->fetch($start, $end, $refresh)->then(
            function (array $result) use ($instance, $mapper, $gridStart, $gridEnd, $timezone): array {
                $records = $result['records'];

                return [
                    'instance' => $instance,
                    'entries' => $records === []
                        ? []
                        : $mapper->toEntries($records, $instance, $gridStart, $gridEnd, $timezone),
                    'error' => $result['error'],
                    'fetchedAt' => $result['fetchedAt'],
                    'refreshing' => $result['refreshing'],
                ];
            },
        )->catch(function (\Throwable $error) use ($instance): array {
            $serviceName = $instance->type->serviceName();
            \error_log('CalendarAggregator: '.$serviceName.' instance '.$instance->id.' error: '.$error->getMessage());

            return [
                'instance' => $instance,
                'entries' => [],
                'error' => $error->getMessage(),
                'fetchedAt' => null,
                'refreshing' => false,
            ];
        });
    }

    /**
     * @param  array<int, array{instance: ArrInstance, entries: list<CalendarEntry>, error: string|null, fetchedAt: int|null, refreshing: bool}>  $results
     * @return array{calendarCells: array, services: array{radarr: array, sonarr: array}}
     */
    private function processResults(array $results, \DateTimeImmutable $monthStart): array
    {
        $entries = [];
        $services = [
            'radarr' => [],
            'sonarr' => [],
        ];

        foreach ($results as $result) {
            $instance = $result['instance'];
            $fetchedAt = $result['fetchedAt'];

            $services[$instance->type->value][] = [
                'id' => $instance->id,
                'label' => $instance->label,
                'enabled' => $instance->isEnabled(),
                'url' => $instance->publicUrl,
                'error' => $result['error'],
                'fetchedAt' => $fetchedAt === null ? null : \gmdate('Y-m-d\TH:i:s\Z', $fetchedAt),
                'refreshing' => $result['refreshing'],
            ];

            $entries = \array_merge($entries, $result['entries']);
        }

        return $this->buildResult($entries, $monthStart, $services);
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
     * Merge entries, sort by date, group, and build the complete result array.
     *
     * @param  CalendarEntry[]  $entries
     * @param  array{radarr: array, sonarr: array}  $services
     * @return array{calendarCells: array, services: array{radarr: array, sonarr: array}}
     */
    private function buildResult(
        array $entries,
        \DateTimeImmutable $monthStart,
        array $services,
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
            'services' => $services,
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
