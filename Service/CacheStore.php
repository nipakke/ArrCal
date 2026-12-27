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

    /** @var array<string, array{value: mixed, expires: int}> */
    private array $entries = [];

    public function __construct(?int $ttl = null)
    {
        if ($ttl === null) {
            $env = \getenv('CACHE_TTL');
            $ttl = $env === false || $env === '' ? 300 : (int) $env;
        }

        $this->defaultTtl = $ttl;
    }

    public function get(string $key): mixed
    {
        if ($this->defaultTtl === 0) {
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

    public function set(string $key, mixed $value): void
    {
        if ($this->defaultTtl <= 0) {
            return;
        }

        $this->purgeExpired();
        unset($this->entries[$key]);
        $this->entries[$key] = [
            'value' => $value,
            'expires' => time() + $this->defaultTtl,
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
        $now = time();

        foreach ($this->entries as $key => $entry) {
            if ($entry['expires'] < $now) {
                unset($this->entries[$key]);
            }
        }
    }
}
