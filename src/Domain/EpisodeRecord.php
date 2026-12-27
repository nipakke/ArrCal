<?php

declare(strict_types=1);

namespace ArrCal\Domain;

final readonly class EpisodeRecord
{
    public function __construct(
        public int $id,
        public string $title,
        public bool $hasFile,
        public string $airDateUtc,
        public ?string $seriesTitle,
        public ?string $seriesSlug,
        public ?int $seasonNumber,
        public ?int $episodeNumber,
        public ?int $seriesId,
        public bool $hasPoster,
        public ?string $posterVersion,
    ) {}
}
