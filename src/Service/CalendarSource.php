<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use React\Promise\Deferred;
use React\Promise\Promise;
use React\Promise\PromiseInterface;

/**
 * @phpstan-type FetchOutcome array{records: array<int, mixed>|null, error: string|null, fetchedAt: int|null}
 * @phpstan-type CachedEntry array{records: array<int, mixed>, fetchedAt: int}
 * @phpstan-type SourceResult array{records: array<int, mixed>, fetchedAt: int|null, error: string|null, refreshing: bool}
 */
final class CalendarSource
{
    private const int FAILURE_RETRY_SECONDS = 15;

    private const int STALE_SECONDS = 86400;

    /** @var array<string, PromiseInterface<FetchOutcome>> */
    private array $inFlight = [];

    /** @var array<string, array{at: int, error: string}> */
    private array $failures = [];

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
                $this->startFetch($key, $start, $end);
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

            if ($age < $this->cache->getTtl()) {
                return \React\Promise\resolve($this->cachedResult($entry, null, false));
            }

            if (! isset($this->inFlight[$key])) {
                $this->startFetch($key, $start, $end);
                if (! isset($this->inFlight[$key])) {
                    return $this->fetch($start, $end);
                }
            }

            return \React\Promise\resolve($this->cachedResult($entry, null, true));
        }

        return $this->awaitOutcome($key, $start, $end);
    }

    /**
     * @return PromiseInterface<SourceResult>
     */
    private function awaitOutcome(
        string $key,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
    ): PromiseInterface {
        $outcome = $this->inFlight[$key] ?? $this->startFetch($key, $start, $end);

        return $this->shield($outcome)->then(
            fn (array $result): array => $this->resultFromOutcome($key, $result),
        );
    }

    /**
     * @return PromiseInterface<FetchOutcome>
     */
    private function startFetch(
        string $key,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
    ): PromiseInterface {
        $deferred = new Deferred;
        $outcome = $deferred->promise();
        $this->inFlight[$key] = $outcome;

        try {
            $recordsPromise = $this->client->fetchCalendar($this->instance, $start, $end)
                ->then(fn (array $raw): array => $this->mapper->toRecords($raw));
        } catch (\Throwable $error) {
            $deferred->resolve($this->recordFailure($key, $error));

            return $outcome;
        }

        $recordsPromise->then(
            function (array $records) use ($key, $deferred): void {
                $fetchedAt = $this->now();
                unset($this->inFlight[$key]);
                unset($this->failures[$key]);

                if ($this->cache->getTtl() > 0) {
                    $this->cache->set(
                        $key,
                        ['records' => $records, 'fetchedAt' => $fetchedAt],
                        $this->retentionSeconds(),
                    );
                }

                $deferred->resolve([
                    'records' => $records,
                    'error' => null,
                    'fetchedAt' => $fetchedAt,
                ]);
            },
            function (\Throwable $error) use ($key, $deferred): void {
                $deferred->resolve($this->recordFailure($key, $error));
            },
        );

        return $outcome;
    }

    /**
     * @return array{records: null, error: string, fetchedAt: null}
     */
    private function recordFailure(string $key, \Throwable $error): array
    {
        unset($this->inFlight[$key]);

        $message = $error->getMessage();
        \error_log(
            'CalendarSource: '.$this->instance->type->serviceName().' instance '.$this->instance->id.' error: '.$message,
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

        return ['records' => null, 'error' => $message, 'fetchedAt' => null];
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
    private function getCachedEntry(string $key, int $now): ?array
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

        if ($now - $fetchedAt > $this->retentionSeconds()) {
            return null;
        }

        return ['records' => $records, 'fetchedAt' => $fetchedAt];
    }

    private function retentionSeconds(): int
    {
        return \max(self::STALE_SECONDS, $this->cache->getTtl());
    }

    private function now(): int
    {
        return ($this->clock)();
    }

    private function cacheKey(\DateTimeImmutable $start, \DateTimeImmutable $end): string
    {
        return $this->instance->type->value.':'.$this->instance->id.':'.$start->format('Y-m-d').':'.$end->format('Y-m-d');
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
