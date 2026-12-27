<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\ArrInstanceType;

/**
 * Parses environment variables into validated ArrInstance values.
 *
 * Instance 1 uses legacy vars ({PREFIX}_URL, {PREFIX}_API_KEY, {PREFIX}_LABEL).
 * Numbered instances start at 2 and stop at the first gap. Each instance may
 * set {PREFIX}_PUBLIC_URL or {PREFIX}_{N}_PUBLIC_URL; otherwise the public URL
 * falls back to the internal URL.
 *
 * Invalid configurations become instances with an error and disabled state.
 * The env reader is injectable; the default reads getenv() then $_ENV.
 */
final readonly class InstanceConfig
{
    /** @var list<ArrInstance> */
    private array $instances;

    /**
     * @param  ?callable(string): ?string  $envReader
     */
    public function __construct(?callable $envReader = null)
    {
        $reader = $envReader ?? self::defaultReader(...);
        $this->instances = [
            ...$this->parseInstances(ArrInstanceType::Radarr, $reader),
            ...$this->parseInstances(ArrInstanceType::Sonarr, $reader),
        ];
    }

    private static function defaultReader(string $key): ?string
    {
        $value = \getenv($key);

        if ($value === false || $value === '') {
            $value = $_ENV[$key] ?? null;
        }

        return \is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  callable(string): ?string  $reader
     * @return list<ArrInstance>
     */
    private function parseInstances(ArrInstanceType $type, callable $reader): array
    {
        $instances = [];
        $prefix = \strtoupper($type->value);
        $serviceId = $type->value;

        $url = $reader("{$prefix}_URL");

        if ($url !== null) {
            $instances[] = $this->buildInstance(
                id: "{$serviceId}-1",
                type: $type,
                url: $url,
                publicUrl: $reader("{$prefix}_PUBLIC_URL"),
                apiKey: $reader("{$prefix}_API_KEY"),
                label: $reader("{$prefix}_LABEL"),
            );
        }

        $n = 2;
        while (true) {
            $url = $reader("{$prefix}_{$n}_URL");

            if ($url === null) {
                break;
            }

            $instances[] = $this->buildInstance(
                id: "{$serviceId}-{$n}",
                type: $type,
                url: $url,
                publicUrl: $reader("{$prefix}_{$n}_PUBLIC_URL"),
                apiKey: $reader("{$prefix}_{$n}_API_KEY"),
                label: $reader("{$prefix}_{$n}_LABEL"),
            );
            $n++;
        }

        return $instances;
    }

    private function buildInstance(
        string $id,
        ArrInstanceType $type,
        string $url,
        ?string $publicUrl,
        ?string $apiKey,
        ?string $label,
    ): ArrInstance {
        $serviceName = $type->serviceName();
        $trimmedUrl = \rtrim($url, '/');

        if ($apiKey === null || $apiKey === '') {
            return new ArrInstance(
                id: $id,
                type: $type,
                label: $label,
                url: $trimmedUrl === '' ? null : $trimmedUrl,
                publicUrl: $trimmedUrl === '' ? null : $this->resolvePublicUrl($trimmedUrl, $publicUrl),
                apiKey: null,
                error: "{$serviceName} API key is missing",
            );
        }

        $parts = $trimmedUrl === '' ? false : \parse_url($trimmedUrl);

        if ($parts === false || ! isset($parts['host']) || $parts['host'] === '') {
            return new ArrInstance(
                id: $id,
                type: $type,
                label: $label,
                url: $trimmedUrl === '' ? null : $trimmedUrl,
                publicUrl: null,
                apiKey: null,
                error: "Invalid {$serviceName} URL: {$url}",
            );
        }

        return new ArrInstance(
            id: $id,
            type: $type,
            label: $label,
            url: $trimmedUrl,
            publicUrl: $this->resolvePublicUrl($trimmedUrl, $publicUrl),
            apiKey: $apiKey,
            error: null,
        );
    }

    private function resolvePublicUrl(string $baseUrl, ?string $publicUrl): string
    {
        return $publicUrl !== null && $publicUrl !== ''
            ? \rtrim($publicUrl, '/')
            : $baseUrl;
    }

    /** @return list<ArrInstance> */
    public function getInstances(): array
    {
        return $this->instances;
    }
}
