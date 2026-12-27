<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use React\Promise\Deferred;
use React\Promise\Promise;
use React\Promise\PromiseInterface;

final class CalendarSource
{
    /** @var array<string, PromiseInterface<array<int, mixed>>> */
    private array $inFlight = [];

    public function __construct(
        private readonly ArrInstance $instance,
        private readonly ArrClient $client,
        private readonly ArrMapper $mapper,
        private readonly CacheStore $cache,
    ) {}

    public function getInstance(): ArrInstance
    {
        return $this->instance;
    }

    public function getMapper(): ArrMapper
    {
        return $this->mapper;
    }

    /**
     * @return PromiseInterface<array<int, mixed>>
     */
    public function fetch(\DateTimeImmutable $start, \DateTimeImmutable $end): PromiseInterface
    {
        $key = $this->cacheKey($start, $end);
        $cached = $this->cache->get($key);

        if ($cached !== null) {
            /** @var array<int, mixed> $cached */
            return \React\Promise\resolve($cached);
        }

        if (isset($this->inFlight[$key])) {
            return $this->shield($this->inFlight[$key]);
        }

        $deferred = new Deferred;
        $shared = $deferred->promise();
        $this->inFlight[$key] = $shared;

        try {
            $recordsPromise = $this->client->fetchCalendar($this->instance, $start, $end)
                ->then(fn (array $raw): array => $this->mapper->toRecords($raw));
        } catch (\Throwable $error) {
            unset($this->inFlight[$key]);
            $deferred->reject($error);

            return $this->shield($shared);
        }

        $recordsPromise->then(
            function (array $records) use ($key, $deferred): void {
                unset($this->inFlight[$key]);
                $this->cache->set($key, $records);
                $deferred->resolve($records);
            },
            function (\Throwable $error) use ($key, $deferred): void {
                unset($this->inFlight[$key]);
                $deferred->reject($error);
            },
        );

        return $this->shield($shared);
    }

    private function cacheKey(\DateTimeImmutable $start, \DateTimeImmutable $end): string
    {
        return $this->instance->type->value.':'.$this->instance->id.':'.$start->format('Y-m-d').':'.$end->format('Y-m-d');
    }

    /**
     * @param  PromiseInterface<array<int, mixed>>  $shared
     * @return PromiseInterface<array<int, mixed>>
     */
    private function shield(PromiseInterface $shared): PromiseInterface
    {
        return new Promise(static function (callable $resolve, callable $reject) use ($shared): void {
            $shared->then($resolve, $reject);
        });
    }
}
