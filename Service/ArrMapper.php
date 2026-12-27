<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\EpisodeEntry;
use ArrCal\Domain\MovieEntry;

interface ArrMapper
{
    /**
     * @param  array<int, mixed>  $raw
     * @return array<int, mixed>
     */
    public function toRecords(array $raw): array;

    /**
     * @param  array<int, mixed>  $records
     * @return list<MovieEntry|EpisodeEntry>
     */
    public function toEntries(
        array $records,
        ArrInstance $instance,
        \DateTimeImmutable $rangeStart,
        \DateTimeImmutable $rangeEnd,
    ): array;
}
