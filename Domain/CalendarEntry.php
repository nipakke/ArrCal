<?php

declare(strict_types=1);

namespace ArrCal\Domain;

/**
 * A single entry in the unified calendar — either a movie or an episode.
 *
 * Carries typed data from Radarr/Sonarr API responses up through the
 * application layers for JSON serialization, without exposing domain internals.
 */
final readonly class CalendarEntry
{
    /**
     * @param  array<string, mixed>  $metadata  Extra info: series name, season/episode, year, genres, etc.
     */
    public function __construct(
        public \DateTimeImmutable $date,
        public string $title,
        public MediaType $type,
        public MediaStatus $status,
        public string $serviceSource,
        public bool $monitored,
        public ?string $url = null,
        public array $metadata = [],
        public ?string $instanceId = null,
        public ?string $instanceLabel = null,
    ) {}

    /**
     * Convert to a plain array for JSON serialization.
     *
     * Only semantic data is exposed — the frontend maps status values to
     * its own UI classes.
     *
     * @return array{date: string, title: string, type: string, status: string, statusLabel: string, serviceSource: string, monitored: bool, url: string|null, metadata: array, instanceId: string|null, instanceLabel: string|null}
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date->format('Y-m-d'),
            'title' => $this->title,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'serviceSource' => $this->serviceSource,
            'monitored' => $this->monitored,
            'url' => $this->url,
            'metadata' => $this->metadata,
            'instanceId' => $this->instanceId,
            'instanceLabel' => $this->instanceLabel,
        ];
    }
}
