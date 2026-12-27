<?php

declare(strict_types=1);

namespace ArrCal\Domain;

final readonly class MovieRecord
{
    /**
     * @param  list<string>  $genres
     * @param  list<int>  $tags
     */
    public function __construct(
        public int $id,
        public string $title,
        public ?string $titleSlug,
        public array $genres,
        public array $tags,
        public bool $hasFile,
        public string $status,
        public bool $isAvailable,
        public ?string $inCinemas,
        public ?string $digitalRelease,
        public ?string $physicalRelease,
    ) {}
}
