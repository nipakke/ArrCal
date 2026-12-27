<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\EpisodeEntry;
use ArrCal\Domain\EpisodeRecord;
use ArrCal\Domain\MediaStatus;
use ArrCal\Domain\MovieEntry;
use ArrCal\Domain\MovieRecord;
use ArrCal\Domain\QueueRecord;
use React\Promise\PromiseInterface;

/**
 * Core orchestrator that unifies Radarr and Sonarr calendar data.
 *
 * Takes one CalendarSource per instance to support multi-instance setups
 * (e.g. HD + 4K Radarr, Main + Anime Sonarr). Entries are tagged with
 * instanceId so the browser can filter and group them.
 *
 * Gracefully degrades: if one instance fails, entries from the others are
 * still returned. If all fail, an empty result is provided.
 */
final class CalendarAggregator
{
    private const float SIDE_FETCH_WAIT_SECONDS = 1.0;

    /**
     * @param  list<CalendarSource>  $sources
     */
    public function __construct(
        private readonly array $sources,
    ) {}

    /**
     * Fetch the unified calendar for the month containing $monthStart.
     *
     * Entries cover the 7 days before the 1st through the 43 days after it,
     * in UTC.
     *
     * @return PromiseInterface<array{month: string, entries: list<array<string, mixed>>, services: list<array{id: string, type: string, label: string|null, enabled: bool, error: string|null, fetchedAt: string|null, refreshing: bool}>}>
     */
    public function getCalendar(\DateTimeImmutable $monthStart, bool $refresh = false): PromiseInterface
    {
        $utc = new \DateTimeZone('UTC');
        $monthStart = new \DateTimeImmutable($monthStart->format('Y-m-01'), $utc);
        $rangeStart = $monthStart->modify('-7 days');
        $rangeEnd = $monthStart->modify('+43 days');
        $fetchEnd = $rangeEnd->modify('+1 day');

        $promises = [];

        foreach ($this->sources as $source) {
            $promises[] = $this->buildSourcePromise(
                $source,
                $rangeStart,
                $fetchEnd,
                $rangeEnd,
                $refresh,
            );
        }

        if ($promises === []) {
            return \React\Promise\resolve(
                $this->buildResult([], $monthStart, []),
            );
        }

        /** @var PromiseInterface<array<int, array{instance: ArrInstance, entries: list<MovieEntry|EpisodeEntry>, error: string|null, fetchedAt: int|null, refreshing: bool}>> $all */
        $all = \React\Promise\all($promises);

        return $all->then(function (array $results) use ($monthStart): array {
            return $this->processResults($results, $monthStart);
        });
    }

    /**
     * @return PromiseInterface<array{instance: ArrInstance, entries: list<MovieEntry|EpisodeEntry>, error: string|null, fetchedAt: int|null, refreshing: bool}>
     */
    private function buildSourcePromise(
        CalendarSource $source,
        \DateTimeImmutable $rangeStart,
        \DateTimeImmutable $fetchEnd,
        \DateTimeImmutable $rangeEnd,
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
        $calendar = $source->fetch($rangeStart, $fetchEnd, $refresh);
        $queue = \React\Promise\Timer\timeout(
            $source->fetchQueue($refresh),
            self::SIDE_FETCH_WAIT_SECONDS,
        )->then(
            static fn (array $result): array => $result,
            static fn (\Throwable $error): array => [
                'records' => $source->getLastKnownQueueRecords(),
                'departed' => false,
            ],
        );
        $tags = $calendar->then(
            function (array $result) use ($source, $refresh): PromiseInterface {
                if (! $this->hasTags($result['records'])) {
                    return \React\Promise\resolve([]);
                }

                return \React\Promise\Timer\timeout(
                    $source->fetchTags($refresh),
                    self::SIDE_FETCH_WAIT_SECONDS,
                )->then(
                    static fn (array $labels): array => $labels,
                    static fn (\Throwable $error): array => $source->getLastKnownTagLabels(),
                );
            },
        );

        return \React\Promise\all([$calendar, $queue, $tags])->then(
            function (array $results) use ($instance, $mapper, $source, $rangeStart, $rangeEnd, $fetchEnd): array {
                /** @var array{0: array{records: array<int, mixed>, fetchedAt: int|null, error: string|null, refreshing: bool}, 1: array{records: list<QueueRecord>, departed: bool}, 2: array<int, string>} $results */
                [$result, $queueResult, $tagLabels] = $results;
                $records = $result['records'];
                $refreshing = $result['refreshing'];

                if ($queueResult['departed'] && $source->refreshStaleCalendar($rangeStart, $fetchEnd)) {
                    $refreshing = true;
                }

                return [
                    'instance' => $instance,
                    'entries' => $records === []
                        ? []
                        : $mapper->toEntries(
                            $records,
                            $instance,
                            $rangeStart,
                            $rangeEnd,
                            $this->queueStatuses($queueResult['records']),
                            $tagLabels,
                        ),
                    'error' => $result['error'],
                    'fetchedAt' => $result['fetchedAt'],
                    'refreshing' => $refreshing,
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
     * @param  array<int, mixed>  $records
     */
    private function hasTags(array $records): bool
    {
        foreach ($records as $record) {
            if ($record instanceof MovieRecord || $record instanceof EpisodeRecord) {
                if ($record->tags !== []) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<QueueRecord>  $records
     * @return array<int, MediaStatus>
     */
    private function queueStatuses(array $records): array
    {
        $statuses = [];

        foreach ($records as $record) {
            $status = $record->mediaStatus();

            if ($status === null) {
                continue;
            }

            if (($statuses[$record->id] ?? null) === MediaStatus::Downloading) {
                continue;
            }

            $statuses[$record->id] = $status;
        }

        return $statuses;
    }

    /**
     * @param  array<int, array{instance: ArrInstance, entries: list<MovieEntry|EpisodeEntry>, error: string|null, fetchedAt: int|null, refreshing: bool}>  $results
     * @return array{month: string, entries: list<array<string, mixed>>, services: list<array{id: string, type: string, label: string|null, enabled: bool, error: string|null, fetchedAt: string|null, refreshing: bool}>}
     */
    private function processResults(array $results, \DateTimeImmutable $monthStart): array
    {
        $entries = [];
        $services = [];

        foreach ($results as $result) {
            $instance = $result['instance'];
            $fetchedAt = $result['fetchedAt'];

            $services[] = [
                'id' => $instance->id,
                'type' => $instance->type->value,
                'label' => $instance->label,
                'enabled' => $instance->isEnabled(),
                'error' => $result['error'],
                'fetchedAt' => $fetchedAt === null ? null : \gmdate('Y-m-d\TH:i:s\Z', $fetchedAt),
                'refreshing' => $result['refreshing'],
            ];

            $entries = \array_merge($entries, $result['entries']);
        }

        return $this->buildResult($entries, $monthStart, $services);
    }

    /**
     * Sort entries by date/air time and serialise the flat response.
     *
     * @param  list<MovieEntry|EpisodeEntry>  $entries
     * @param  list<array{id: string, type: string, label: string|null, enabled: bool, error: string|null, fetchedAt: string|null, refreshing: bool}>  $services
     * @return array{month: string, entries: list<array<string, mixed>>, services: list<array{id: string, type: string, label: string|null, enabled: bool, error: string|null, fetchedAt: string|null, refreshing: bool}>}
     */
    private function buildResult(
        array $entries,
        \DateTimeImmutable $monthStart,
        array $services,
    ): array {
        \usort(
            $entries,
            static fn (MovieEntry|EpisodeEntry $a, MovieEntry|EpisodeEntry $b): int => $a->sortKey() <=> $b->sortKey(),
        );

        return [
            'month' => $monthStart->format('Y-m'),
            'entries' => \array_map(
                static fn (MovieEntry|EpisodeEntry $entry): array => $entry->toArray(),
                $entries,
            ),
            'services' => $services,
        ];
    }
}
