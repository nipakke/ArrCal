<?php

declare(strict_types=1);

namespace ArrCal\Domain;

final readonly class MovieRecord
{
    public function __construct(
        public mixed $id,
        public string $title,
        public mixed $titleSlug,
        public mixed $year,
        public mixed $genres,
        public bool $monitored,
        public bool $hasFile,
        public string $status,
        public bool $isAvailable,
        public ?string $inCinemas,
        public ?string $digitalRelease,
        public ?string $physicalRelease,
    ) {}
}
