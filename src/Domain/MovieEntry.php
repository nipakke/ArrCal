<?php

declare(strict_types=1);

namespace ArrCal\Domain;

final readonly class MovieEntry
{
    /**
     * @param  list<string>  $genres
     */
    public function __construct(
        public string $id,
        public string $instanceId,
        public MediaStatus $status,
        public ?string $url,
        public ?string $coverUrl,
        public string $title,
        public string $date,
        public string $releaseType,
        public array $genres,
    ) {}

    /**
     * @return array{id: string, type: string, instanceId: string, status: string, url: string|null, coverUrl: string|null, title: string, date: string, releaseType: string, genres: list<string>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => 'movie',
            'instanceId' => $this->instanceId,
            'status' => $this->status->value,
            'url' => $this->url,
            'coverUrl' => $this->coverUrl,
            'title' => $this->title,
            'date' => $this->date,
            'releaseType' => $this->releaseType,
            'genres' => $this->genres,
        ];
    }

    public function sortKey(): string
    {
        return $this->date.'T00:00:00Z';
    }
}
