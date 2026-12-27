<?php

declare(strict_types=1);

namespace ArrCal\Domain;

final readonly class EpisodeEntry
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
        public ?string $seriesTitle,
        public ?int $season,
        public ?int $episode,
        public string $airDateUtc,
        public array $genres,
        public array $tags,
    ) {}

    /**
     * @return array{id: string, type: string, instanceId: string, status: string, url: string|null, title: string, seriesTitle: string|null, season: int|null, episode: int|null, airDateUtc: string, genres: list<string>, tags: list<string>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => 'episode',
            'instanceId' => $this->instanceId,
            'status' => $this->status->value,
            'url' => $this->url,
            'title' => $this->title,
            'seriesTitle' => $this->seriesTitle,
            'season' => $this->season,
            'episode' => $this->episode,
            'airDateUtc' => $this->airDateUtc,
            'genres' => $this->genres,
            'tags' => $this->tags,
        ];
    }

    public function sortKey(): string
    {
        return $this->airDateUtc;
    }
}
