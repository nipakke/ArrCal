<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\QueueRecord;
use React\Promise\Deferred;
use React\Promise\Promise;
use React\Promise\PromiseInterface;

/**
 * @phpstan-type FetchOutcome array{records: array<int, mixed>|null, error: string|null, fetchedAt: int|null, departed?: bool}
 * @phpstan-type CachedEntry array{records: array<int, mixed>, fetchedAt: int}
 * @phpstan-type SourceResult array{records: array<int, mixed>, fetchedAt: int|null, error: string|null, refreshing: bool}
 * @phpstan-type QueueResult array{records: list<QueueRecord>, departed: bool}
 * @phpstan-type TagLabels array<int, string>
 */
final class CalendarSource
{
    private const int FAILURE_RETRY_SECONDS = 15;

    private const int STALE_SECONDS = 86400;

    private const int QUEUE_TTL_SECONDS = 30;

    private const int QUEUE_STALE_SECONDS = 300;

    /** @var array<string, PromiseInterface<FetchOutcome>> */
    private array $inFlight = [];

    /** @var array<string, array{at: int, error: string}> */
    private array $failures = [];

    /** @var array<int, true>|null */
    private ?array $lastActiveQueueIds = null;

    private int $calendarGeneration = 0;

    /** @var array<string, int> */
    private array $calendarSeenGeneration = [];

    /** @var \Closure(): int */
    private readonly \Closure $clock;

    public function __construct(
        private readonly ArrInstance $instance,
        private readonly ArrClient $client,
        private readonly ArrMapper $mapper,
        private readonly CacheStore $cache,
        ?callable $clock = null,
    ) {
        $this->clock = $clock !== null
            ? \Closure::fromCallable($clock)
            : static fn (): int => \time();
    }

    public function getInstance(): ArrInstance
    {
        return $this->instance;
    }

    public function getMapper(): ArrMapper
    {
        return $this->mapper;
    }

    /**
     * @return PromiseInterface<SourceResult>
     */
    public function fetch(\DateTimeImmutable $start, \DateTimeImmutable $end, bool $refresh = false): PromiseInterface
    {
        $key = $this->cacheKey($start, $end);

        if ($refresh) {
            return $this->awaitOutcome($key, $start, $end);
        }

        $now = $this->now();
        $entry = $this->getCachedEntry($key, $now);
        $failure = $this->failures[$key] ?? null;

        if ($failure !== null) {
            $retryAllowed = $now - $failure['at'] >= self::FAILURE_RETRY_SECONDS;

            if ($entry === null) {
                if (! $retryAllowed) {
                    return \React\Promise\resolve([
                        'records' => [],
                        'fetchedAt' => null,
                        'error' => $failure['error'],
                        'refreshing' => false,
                    ]);
                }

                return $this->awaitOutcome($key, $start, $end);
            }

            if ($retryAllowed && ! isset($this->inFlight[$key])) {
                $this->startCalendarFetch($key, $start, $end);
                if (! isset($this->inFlight[$key])) {
                    return $this->fetch($start, $end);
                }
            }

            return \React\Promise\resolve(
                $this->cachedResult($entry, $failure['error'], isset($this->inFlight[$key])),
            );
        }

        if ($entry !== null) {
            $age = $now - $entry['fetchedAt'];

            if ($age < $this->cache->getTtl() && ! $this->isCalendarStale($key)) {
                return \React\Promise\resolve($this->cachedResult($entry, null, false));
            }

            if (! isset($this->inFlight[$key])) {
                $this->startCalendarFetch($key, $start, $end);
                if (! isset($this->inFlight[$key])) {
                    return $this->fetch($start, $end);
                }
            }

            return \React\Promise\resolve($this->cachedResult($entry, null, true));
        }

        return $this->awaitOutcome($key, $start, $end);
    }

    /**
     * @return PromiseInterface<QueueResult>
     */
    public function fetchQueue(bool $refresh = false): PromiseInterface
    {
        $key = $this->queueCacheKey();

        if ($refresh) {
            return $this->awaitQueueOutcome($key);
        }

        $now = $this->now();
        $entry = $this->getCachedEntry($key, $now, self::QUEUE_STALE_SECONDS);
        $failure = $this->failures[$key] ?? null;

        if ($failure !== null && $now - $failure['at'] < self::FAILURE_RETRY_SECONDS) {
            return \React\Promise\resolve([
                'records' => $entry === null ? [] : $this->queueRecords($entry['records']),
                'departed' => false,
            ]);
        }

        if ($failure === null && $entry !== null && $now - $entry['fetchedAt'] < $this->queueFreshSeconds()) {
            return \React\Promise\resolve([
                'records' => $this->queueRecords($entry['records']),
                'departed' => false,
            ]);
        }

        return $this->awaitQueueOutcome($key);
    }

    /**
     * Last cached queue records, capped at five minutes of reuse.
     *
     * @return list<QueueRecord>
     */
    public function getLastKnownQueueRecords(): array
    {
        $entry = $this->getCachedEntry($this->queueCacheKey(), $this->now(), self::QUEUE_STALE_SECONDS);

        return $entry === null ? [] : $this->queueRecords($entry['records']);
    }

    /**
     * @return PromiseInterface<TagLabels>
     */
    public function fetchTags(bool $refresh = false): PromiseInterface
    {
        $key = $this->tagCacheKey();

        if ($refresh) {
            return $this->awaitTagOutcome($key);
        }

        $now = $this->now();
        $entry = $this->getCachedEntry($key, $now);
        $failure = $this->failures[$key] ?? null;

        if ($failure !== null) {
            if ($entry === null) {
                if ($now - $failure['at'] < self::FAILURE_RETRY_SECONDS) {
                    return \React\Promise\resolve([]);
                }

                return $this->awaitTagOutcome($key);
            }

            if ($now - $failure['at'] >= self::FAILURE_RETRY_SECONDS && ! isset($this->inFlight[$key])) {
                $this->startTagFetch($key);
            }

            return \React\Promise\resolve($this->tagLabels($entry['records']));
        }

        if ($entry !== null) {
            if ($now - $entry['fetchedAt'] < $this->cache->getTtl()) {
                return \React\Promise\resolve($this->tagLabels($entry['records']));
            }

            if (! isset($this->inFlight[$key])) {
                $this->startTagFetch($key);
            }

            return \React\Promise\resolve($this->tagLabels($entry['records']));
        }

        return $this->awaitTagOutcome($key);
    }

    /**
     * Last cached tag labels, capped at the same retention as cached tags.
     *
     * @return TagLabels
     */
    public function getLastKnownTagLabels(): array
    {
        $entry = $this->getCachedEntry($this->tagCacheKey(), $this->now());

        return $entry === null ? [] : $this->tagLabels($entry['records']);
    }

    /**
     * Start a background calendar refresh for this range if a queue departure
     * marked its cached data stale. Returns whether the caller should report
     * the instance as refreshing.
     */
    public function refreshStaleCalendar(\DateTimeImmutable $start, \DateTimeImmutable $end): bool
    {
        if ($this->cache->getTtl() <= 0) {
            return false;
        }

        $key = $this->cacheKey($start, $end);

        if (! $this->isCalendarStale($key)) {
            return false;
        }

        $entry = $this->getCachedEntry($key, $this->now());
        if ($entry === null) {
            return false;
        }

        $failure = $this->failures[$key] ?? null;
        if ($failure !== null && $this->now() - $failure['at'] < self::FAILURE_RETRY_SECONDS) {
            return false;
        }

        if (! isset($this->inFlight[$key])) {
            $this->startCalendarFetch($key, $start, $end);
            if (! isset($this->inFlight[$key])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return PromiseInterface<SourceResult>
     */
    private function awaitOutcome(
        string $key,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
    ): PromiseInterface {
        $outcome = $this->inFlight[$key] ?? $this->startCalendarFetch($key, $start, $end);

        return $this->shield($outcome)->then(
            fn (array $result): array => $this->resultFromOutcome($key, $result),
        );
    }

    /**
     * @return PromiseInterface<QueueResult>
     */
    private function awaitQueueOutcome(string $key): PromiseInterface
    {
        $outcome = $this->inFlight[$key] ?? $this->startFetch(
            $key,
            fn (): PromiseInterface => $this->client->fetchQueue($this->instance)
                ->then(fn (array $raw): array => $this->mapper->toQueueRecords($raw)),
            'queue error',
            fn (array $records): bool => $this->detectQueueDeparture($records),
            self::QUEUE_STALE_SECONDS,
        );

        return $this->shield($outcome)->then(function (array $result): array {
            if ($result['error'] === null) {
                return [
                    'records' => $this->queueRecords($result['records'] ?? []),
                    'departed' => (bool) ($result['departed'] ?? false),
                ];
            }

            return [
                'records' => $this->getLastKnownQueueRecords(),
                'departed' => false,
            ];
        });
    }

    /**
     * @return PromiseInterface<TagLabels>
     */
    private function awaitTagOutcome(string $key): PromiseInterface
    {
        $outcome = $this->inFlight[$key] ?? $this->startTagFetch($key);

        return $this->shield($outcome)->then(function (array $result): array {
            if ($result['error'] === null) {
                return $this->tagLabels($result['records'] ?? []);
            }

            return $this->getLastKnownTagLabels();
        });
    }

    /**
     * @return PromiseInterface<FetchOutcome>
     */
    private function startTagFetch(string $key): PromiseInterface
    {
        return $this->startFetch(
            $key,
            fn (): PromiseInterface => $this->client->fetchTags($this->instance)
                ->then(fn (array $raw): array => RecordFields::tagLabels($raw)),
            'tag error',
        );
    }

    /**
     * @return PromiseInterface<FetchOutcome>
     */
    private function startCalendarFetch(
        string $key,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
    ): PromiseInterface {
        $generation = $this->calendarGeneration;

        return $this->startFetch(
            $key,
            fn (): PromiseInterface => $this->client->fetchCalendar($this->instance, $start, $end)
                ->then(function (array $raw) use ($key, $generation): array {
                    $records = $this->mapper->toRecords($raw);
                    $this->calendarSeenGeneration[$key] = $generation;

                    return $records;
                }),
        );
    }

    /**
     * @param  \Closure(): PromiseInterface<array<int, mixed>>  $producer
     * @param  ?\Closure(array<int, mixed>): bool  $onRecords
     * @return PromiseInterface<FetchOutcome>
     */
    private function startFetch(
        string $key,
        \Closure $producer,
        string $context = 'error',
        ?\Closure $onRecords = null,
        ?int $retentionSeconds = null,
    ): PromiseInterface {
        $deferred = new Deferred;
        $outcome = $deferred->promise();
        $this->inFlight[$key] = $outcome;

        try {
            $recordsPromise = $producer();
        } catch (\Throwable $error) {
            $deferred->resolve($this->recordFailure($key, $error, $context));

            return $outcome;
        }

        $recordsPromise->then(
            function (array $records) use ($key, $deferred, $onRecords, $retentionSeconds): void {
                $fetchedAt = $this->now();
                unset($this->inFlight[$key]);
                unset($this->failures[$key]);
                $departed = $onRecords !== null ? (bool) $onRecords($records) : false;

                if ($this->cache->getTtl() > 0) {
                    $this->cache->set(
                        $key,
                        ['records' => $records, 'fetchedAt' => $fetchedAt],
                        $retentionSeconds ?? $this->retentionSeconds(),
                    );
                }

                $deferred->resolve([
                    'records' => $records,
                    'error' => null,
                    'fetchedAt' => $fetchedAt,
                    'departed' => $departed,
                ]);
            },
            function (\Throwable $error) use ($key, $deferred, $context): void {
                $deferred->resolve($this->recordFailure($key, $error, $context));
            },
        );

        return $outcome;
    }

    /**
     * @param  array<int, mixed>  $records
     */
    private function detectQueueDeparture(array $records): bool
    {
        if ($this->cache->getTtl() <= 0) {
            return false;
        }

        $active = [];

        foreach ($this->queueRecords($records) as $record) {
            if ($record->mediaStatus() !== null) {
                $active[$record->id] = true;
            }
        }

        $previous = $this->lastActiveQueueIds;
        $this->lastActiveQueueIds = $active;

        if ($previous === null) {
            return false;
        }

        foreach ($previous as $id => $_active) {
            if (! isset($active[$id])) {
                $this->calendarGeneration++;

                return true;
            }
        }

        return false;
    }

    /**
     * @return array{records: null, error: string, fetchedAt: null, departed: false}
     */
    private function recordFailure(string $key, \Throwable $error, string $context = 'error'): array
    {
        unset($this->inFlight[$key]);

        $message = $error->getMessage();
        \error_log(
            'CalendarSource: '.$this->instance->type->serviceName().' instance '.$this->instance->id.' '.$context.': '.$message,
        );

        if ($this->cache->getTtl() > 0) {
            $now = $this->now();
            $this->failures = \array_filter(
                $this->failures,
                fn (array $failure, string $failedKey): bool => $now - $failure['at'] < self::FAILURE_RETRY_SECONDS
                    || $this->cache->has($failedKey),
                ARRAY_FILTER_USE_BOTH,
            );
            $this->failures[$key] = ['at' => $now, 'error' => $message];
        }

        return ['records' => null, 'error' => $message, 'fetchedAt' => null, 'departed' => false];
    }

    /**
     * @param  FetchOutcome  $outcome
     * @return SourceResult
     */
    private function resultFromOutcome(string $key, array $outcome): array
    {
        if ($outcome['error'] === null) {
            return [
                'records' => $outcome['records'] ?? [],
                'fetchedAt' => $outcome['fetchedAt'],
                'error' => null,
                'refreshing' => false,
            ];
        }

        $entry = $this->getCachedEntry($key, $this->now());
        if ($entry !== null) {
            return $this->cachedResult($entry, $outcome['error'], false);
        }

        return [
            'records' => [],
            'fetchedAt' => null,
            'error' => $outcome['error'],
            'refreshing' => false,
        ];
    }

    /**
     * @param  CachedEntry  $entry
     * @return SourceResult
     */
    private function cachedResult(array $entry, ?string $error, bool $refreshing): array
    {
        return [
            'records' => $entry['records'],
            'fetchedAt' => $entry['fetchedAt'],
            'error' => $error,
            'refreshing' => $refreshing,
        ];
    }

    /**
     * @return CachedEntry|null
     */
    private function getCachedEntry(string $key, int $now, ?int $retentionSeconds = null): ?array
    {
        if ($this->cache->getTtl() <= 0) {
            return null;
        }

        $value = $this->cache->get($key);
        if (! \is_array($value)) {
            return null;
        }

        $records = $value['records'] ?? null;
        $fetchedAt = $value['fetchedAt'] ?? null;
        if (! \is_array($records) || ! \is_int($fetchedAt)) {
            return null;
        }

        if ($now - $fetchedAt > ($retentionSeconds ?? $this->retentionSeconds())) {
            return null;
        }

        return ['records' => $records, 'fetchedAt' => $fetchedAt];
    }

    /**
     * @param  array<int, mixed>  $records
     * @return list<QueueRecord>
     */
    private function queueRecords(array $records): array
    {
        $result = [];

        foreach ($records as $record) {
            if ($record instanceof QueueRecord) {
                $result[] = $record;
            }
        }

        return $result;
    }

    private function retentionSeconds(): int
    {
        return \max(self::STALE_SECONDS, $this->cache->getTtl());
    }

    /**
     * @param  array<int, mixed>  $records
     * @return TagLabels
     */
    private function tagLabels(array $records): array
    {
        $labels = [];

        foreach ($records as $id => $label) {
            if (\is_string($label)) {
                $labels[$id] = $label;
            }
        }

        return $labels;
    }

    private function queueFreshSeconds(): int
    {
        return \min(self::QUEUE_TTL_SECONDS, $this->cache->getTtl());
    }

    private function isCalendarStale(string $key): bool
    {
        return ($this->calendarSeenGeneration[$key] ?? 0) < $this->calendarGeneration;
    }

    private function now(): int
    {
        return ($this->clock)();
    }

    private function cacheKey(\DateTimeImmutable $start, \DateTimeImmutable $end): string
    {
        return $this->instance->type->value.':'.$this->instance->id.':'.$start->format('Y-m-d').':'.$end->format('Y-m-d');
    }

    private function queueCacheKey(): string
    {
        return $this->instance->type->value.':'.$this->instance->id.':queue';
    }

    private function tagCacheKey(): string
    {
        return $this->instance->type->value.':'.$this->instance->id.':tags';
    }

    /**
     * @param  PromiseInterface<FetchOutcome>  $shared
     * @return PromiseInterface<FetchOutcome>
     */
    private function shield(PromiseInterface $shared): PromiseInterface
    {
        return new Promise(static function (callable $resolve, callable $reject) use ($shared): void {
            $shared->then($resolve, $reject);
        });
    }
}
