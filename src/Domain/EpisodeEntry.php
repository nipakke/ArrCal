<?php

declare(strict_types=1);

namespace ArrCal\Domain;

final readonly class EpisodeEntry
{
    public function __construct(
        public string $id,
        public string $instanceId,
        public MediaStatus $status,
        public ?string $url,
        public ?string $coverUrl,
        public string $title,
        public ?string $seriesTitle,
        public ?int $season,
        public ?int $episode,
        public string $airDateUtc,
        public ?int $seriesId,
    ) {}

    /**
     * @return array{id: string, type: string, instanceId: string, status: string, url: string|null, coverUrl: string|null, title: string, seriesTitle: string|null, season: int|null, episode: int|null, airDateUtc: string, seriesId: int|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => 'episode',
            'instanceId' => $this->instanceId,
            'status' => $this->status->value,
            'url' => $this->url,
            'coverUrl' => $this->coverUrl,
            'title' => $this->title,
            'seriesTitle' => $this->seriesTitle,
            'season' => $this->season,
            'episode' => $this->episode,
            'airDateUtc' => $this->airDateUtc,
            'seriesId' => $this->seriesId,
        ];
    }

    public function sortKey(): string
    {
        return $this->airDateUtc;
    }
}
