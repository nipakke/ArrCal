<?php

declare(strict_types=1);

namespace ArrCal\Service;

/**
 * In-memory token-bucket rate limiter — fits ReactPHP's single-process model.
 *
 * Each IP address gets a token bucket that refills at a constant rate.
 * A burst of up to RATE_LIMIT requests is allowed immediately; after that
 * requests are throttled to RATE_LIMIT per RATE_LIMIT_WINDOW seconds.
 *
 * Configured via env vars:
 *  - RATE_LIMIT        : max requests per window (default: 120, 0 disables)
 *  - RATE_LIMIT_WINDOW : window duration in seconds (default: 60)
 *
 * Stale buckets are pruned periodically to prevent memory growth.
 */
final class RateLimiter
{
    private readonly bool $enabled;

    private readonly int $maxTokens;

    private readonly float $refillRate;

    private readonly int $windowSeconds;

    /** @var array<string, array{tokens: float, lastRefill: float}> */
    private array $buckets = [];

    private float $lastPrune = 0.0;

    /**
     * Create a new rate limiter.
     *
     * Defaults to 120 requests per 60 seconds (2 req/s sustained, 120 burst).
     */
    public function __construct(?int $limit = null, ?int $window = null)
    {
        $limit ??= self::limitFromEnv();
        $window ??= self::windowFromEnv();

        $this->enabled = $limit > 0;
        $this->maxTokens = $limit;
        $this->windowSeconds = max(1, $window);
        $this->refillRate = $this->enabled ? $this->maxTokens / $this->windowSeconds : 0.0;
    }

    /**
     * Read a request limit from the environment.
     *
     * Leading digits only: the .env loader keeps inline comments in the value.
     */
    public static function limitFromEnv(string $name = 'RATE_LIMIT', int $default = 120): int
    {
        $raw = \getenv($name);

        return $raw !== false && \preg_match('/^\s*(\d+)/', $raw, $matches) === 1
            ? (int) $matches[1]
            : $default;
    }

    public static function windowFromEnv(string $name = 'RATE_LIMIT_WINDOW', int $default = 60): int
    {
        $raw = \getenv($name);

        return $raw === false || \trim($raw) === ''
            ? $default
            : (int) \trim($raw);
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Check whether the given IP is allowed to make a request.
     *
     * Returns true if allowed (and consumes a token); false if rate-limited.
     */
    public function isAllowed(string $ip): bool
    {
        if (! $this->enabled) {
            return true;
        }

        $this->pruneIfNeeded();

        if (! isset($this->buckets[$ip])) {
            // First request from this IP — initialize bucket full
            $this->buckets[$ip] = [
                'tokens' => (float) ($this->maxTokens - 1), // Consume 1 token
                'lastRefill' => $this->now(),
            ];

            return true;
        }

        $bucket = &$this->buckets[$ip];
        $now = $this->now();

        // Refill tokens based on elapsed time
        $elapsed = $now - $bucket['lastRefill'];
        $newTokens = min(
            (float) $this->maxTokens,
            $bucket['tokens'] + ($elapsed * $this->refillRate),
        );

        if ($newTokens < 1.0) {
            // Not enough tokens — rate limited
            $bucket['tokens'] = $newTokens;
            $bucket['lastRefill'] = $now;

            return false;
        }

        // Consume a token and allow
        $bucket['tokens'] = $newTokens - 1.0;
        $bucket['lastRefill'] = $now;

        return true;
    }

    /**
     * Get the number of seconds until this IP can make another request.
     *
     * Returns 0 if the IP is not currently being tracked or is already allowed.
     */
    public function getRetryAfterSeconds(string $ip): int
    {
        if (! $this->enabled || ! isset($this->buckets[$ip])) {
            return 0;
        }

        $bucket = $this->buckets[$ip];
        $tokens = $bucket['tokens'];

        if ($tokens >= 1.0) {
            return 0;
        }

        // Time needed to accumulate 1 full token
        $tokensNeeded = 1.0 - $tokens;
        $seconds = (int) ceil($tokensNeeded / $this->refillRate);

        return max(1, $seconds);
    }

    /**
     * Get the current timestamp in seconds with microsecond precision.
     */
    private function now(): float
    {
        return microtime(true);
    }

    /**
     * Prune stale buckets older than 2× the window to prevent memory leaks.
     *
     * Runs at most once per window duration.
     */
    private function pruneIfNeeded(): void
    {
        $now = $this->now();

        // Only prune once per window
        if ($now - $this->lastPrune < $this->windowSeconds) {
            return;
        }

        $this->lastPrune = $now;
        $cutoff = $now - ($this->windowSeconds * 2);

        foreach ($this->buckets as $ip => $bucket) {
            if ($bucket['lastRefill'] < $cutoff) {
                unset($this->buckets[$ip]);
            }
        }
    }
}
