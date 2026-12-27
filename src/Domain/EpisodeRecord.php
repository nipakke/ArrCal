<?php

declare(strict_types=1);

namespace ArrCal\Domain;

final readonly class EpisodeRecord
{
    /**
     * @param  list<string>  $genres
     * @param  list<int>  $tags
     */
    public function __construct(
        public int $id,
        public string $title,
        public bool $hasFile,
        public string $airDateUtc,
        public ?string $seriesTitle,
        public ?string $seriesSlug,
        public ?int $seasonNumber,
        public ?int $episodeNumber,
        public array $genres,
        public array $tags,
    ) {}
}
