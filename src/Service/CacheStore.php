<?php

declare(strict_types=1);

namespace ArrCal\Service;

/**
 * Shared in-memory TTL cache with LRU eviction.
 *
 * Stores at most 200 entries in total. Expired entries are purged on access.
 * Configured via CACHE_TTL: unset or empty means 300 seconds, 0 disables storage.
 */
final class CacheStore
{
    private const int MAX_ENTRIES = 200;

    private readonly int $defaultTtl;

    /** @var \Closure(): int */
    private readonly \Closure $clock;

    /** @var array<string, array{value: mixed, expires: int}> */
    private array $entries = [];

    public function __construct(?int $ttl = null, ?callable $clock = null)
    {
        if ($ttl === null) {
            $env = \getenv('CACHE_TTL');
            $ttl = $env === false || $env === '' ? 300 : (int) $env;
        }

        $this->defaultTtl = $ttl;
        $this->clock = $clock !== null
            ? \Closure::fromCallable($clock)
            : static fn (): int => \time();
    }

    public function getTtl(): int
    {
        return $this->defaultTtl;
    }

    /** Does not count as a use for the eviction order. */
    public function has(string $key): bool
    {
        return isset($this->entries[$key]);
    }

    public function get(string $key): mixed
    {
        if ($this->defaultTtl <= 0) {
            return null;
        }

        $this->purgeExpired();

        if (! isset($this->entries[$key])) {
            return null;
        }

        $entry = $this->entries[$key];
        unset($this->entries[$key]);
        $this->entries[$key] = $entry;

        return $entry['value'];
    }

    public function set(string $key, mixed $value, ?int $ttl = null): void
    {
        $ttl ??= $this->defaultTtl;

        if ($this->defaultTtl <= 0 || $ttl <= 0) {
            return;
        }

        $this->purgeExpired();
        unset($this->entries[$key]);
        $this->entries[$key] = [
            'value' => $value,
            'expires' => ($this->clock)() + $ttl,
        ];

        while (\count($this->entries) > self::MAX_ENTRIES) {
            foreach ($this->entries as $oldestKey => $_entry) {
                unset($this->entries[$oldestKey]);
                break;
            }
        }
    }

    private function purgeExpired(): void
    {
        $now = ($this->clock)();

        foreach ($this->entries as $key => $entry) {
            if ($entry['expires'] < $now) {
                unset($this->entries[$key]);
            }
        }
    }
}
