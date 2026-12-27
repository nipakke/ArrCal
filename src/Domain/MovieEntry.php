<?php

declare(strict_types=1);

namespace ArrCal\Domain;

final readonly class MovieEntry
{
    /**
     * @param  list<string>  $genres
     * @param  list<string>  $tags
     */
    public function __construct(
        public string $id,
        public string $instanceId,
        public MediaStatus $status,
        public ?string $url,
        public string $title,
        public string $date,
        public string $releaseType,
        public array $genres,
        public array $tags,
    ) {}

    /**
     * @return array{id: string, type: string, instanceId: string, status: string, url: string|null, title: string, date: string, releaseType: string, genres: list<string>, tags: list<string>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => 'movie',
            'instanceId' => $this->instanceId,
            'status' => $this->status->value,
            'url' => $this->url,
            'title' => $this->title,
            'date' => $this->date,
            'releaseType' => $this->releaseType,
            'genres' => $this->genres,
            'tags' => $this->tags,
        ];
    }

    public function sortKey(): string
    {
        return $this->date.'T00:00:00Z';
    }
}
