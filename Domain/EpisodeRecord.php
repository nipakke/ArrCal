<?php

declare(strict_types=1);

namespace ArrCal\Domain;

final readonly class EpisodeRecord
{
    public function __construct(
        public string $title,
        public bool $monitored,
        public bool $hasFile,
        public string $airDateUtc,
        public mixed $seriesTitle,
        public mixed $seriesSlug,
        public mixed $seasonNumber,
        public mixed $episodeNumber,
    ) {}
}
