<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\CalendarEntry;

interface ArrMapper
{
    /**
     * @param  array<int, mixed>  $raw
     * @return array<int, mixed>
     */
    public function toRecords(array $raw): array;

    /**
     * @param  array<int, mixed>  $records
     * @return list<CalendarEntry>
     */
    public function toEntries(
        array $records,
        ArrInstance $instance,
        \DateTimeImmutable $gridStart,
        \DateTimeImmutable $gridEnd,
        \DateTimeZone $timezone,
    ): array;
}
