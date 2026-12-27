<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\EpisodeEntry;
use ArrCal\Domain\MediaStatus;
use ArrCal\Domain\MovieEntry;
use ArrCal\Domain\QueueRecord;

interface ArrMapper
{
    /**
     * @param  array<int, mixed>  $raw
     * @return array<int, mixed>
     */
    public function toRecords(array $raw): array;

    /**
     * @param  array<int, mixed>  $raw
     * @return list<QueueRecord>
     */
    public function toQueueRecords(array $raw): array;

    /**
     * @param  array<int, mixed>  $records
     * @param  array<int, MediaStatus>  $queueStatuses
     * @param  array<int, string>  $tagLabels
     * @return list<MovieEntry|EpisodeEntry>
     */
    public function toEntries(
        array $records,
        ArrInstance $instance,
        \DateTimeImmutable $rangeStart,
        \DateTimeImmutable $rangeEnd,
        array $queueStatuses = [],
        array $tagLabels = [],
    ): array;
}
