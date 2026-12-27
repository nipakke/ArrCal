<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\CalendarEntry;
use ArrCal\Domain\MediaStatus;
use ArrCal\Domain\MediaType;
use ArrCal\Domain\MovieRecord;

final class RadarrMapper implements ArrMapper
{
    /**
     * @param  array<int, mixed>  $raw
     * @return list<MovieRecord>
     */
    public function toRecords(array $raw): array
    {
        $records = [];

        foreach ($raw as $movie) {
            if (! \is_array($movie)) {
                continue;
            }

            $inCinemas = self::normalizeDate($movie['inCinemas'] ?? null);
            $digitalRelease = self::normalizeDate($movie['digitalRelease'] ?? null);
            $physicalRelease = self::normalizeDate($movie['physicalRelease'] ?? null);

            if ($inCinemas === null && $digitalRelease === null && $physicalRelease === null) {
                continue;
            }

            $records[] = new MovieRecord(
                id: $movie['id'] ?? null,
                title: (string) ($movie['title'] ?? ''),
                titleSlug: $movie['titleSlug'] ?? null,
                year: $movie['year'] ?? null,
                genres: $movie['genres'] ?? [],
                monitored: (bool) ($movie['monitored'] ?? false),
                hasFile: (bool) ($movie['hasFile'] ?? false),
                status: (string) ($movie['status'] ?? ''),
                isAvailable: (bool) ($movie['isAvailable'] ?? false),
                inCinemas: $inCinemas,
                digitalRelease: $digitalRelease,
                physicalRelease: $physicalRelease,
            );
        }

        return $records;
    }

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
    ): array {
        $entries = [];
        $publicUrl = $instance->publicUrl ?? '';
        $gridStartDate = $gridStart->format('Y-m-d');
        $gridEndDate = $gridEnd->format('Y-m-d');

        foreach ($records as $record) {
            if (! $record instanceof MovieRecord) {
                continue;
            }

            $releaseDates = [
                [$record->inCinemas, 'In Cinemas'],
                [$record->digitalRelease, 'Digital'],
                [$record->physicalRelease, 'Physical'],
            ];

            foreach ($releaseDates as [$date, $releaseType]) {
                if ($date === null || $date < $gridStartDate || $date > $gridEndDate) {
                    continue;
                }

                $entries[] = $this->toEntry($record, $date, $releaseType, $instance, $publicUrl);
            }
        }

        return $entries;
    }

    private function toEntry(
        MovieRecord $record,
        string $date,
        string $releaseType,
        ArrInstance $instance,
        string $publicUrl,
    ): CalendarEntry {
        $mediaStatus = match (true) {
            $record->hasFile => MediaStatus::Downloaded,
            $record->status === 'deleted' => MediaStatus::Error,
            $record->isAvailable => MediaStatus::Missing,
            default => MediaStatus::Upcoming,
        };

        $slug = $record->titleSlug ?? $record->id;
        $url = $slug !== null ? "{$publicUrl}/movie/{$slug}" : null;

        return new CalendarEntry(
            date: new \DateTimeImmutable($date, new \DateTimeZone('UTC')),
            title: $record->title,
            type: MediaType::Movie,
            status: $mediaStatus,
            serviceSource: 'radarr',
            monitored: $record->monitored,
            url: $url,
            metadata: [
                'movieId' => $record->id,
                'movieSlug' => $record->titleSlug,
                'year' => $record->year,
                'genres' => $record->genres,
                'releaseType' => $releaseType,
            ],
            instanceId: $instance->id,
            instanceLabel: $instance->label,
        );
    }

    private static function normalizeDate(mixed $value): ?string
    {
        if (! \is_string($value) || \preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $parts) !== 1) {
            return null;
        }

        return \checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $parts[0] : null;
    }
}
