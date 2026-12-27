<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\MediaStatus;
use ArrCal\Domain\MovieEntry;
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

            $id = $movie['id'] ?? null;
            if (! \is_int($id)) {
                continue;
            }

            $inCinemas = self::normalizeDate($movie['inCinemas'] ?? null);
            $digitalRelease = self::normalizeDate($movie['digitalRelease'] ?? null);
            $physicalRelease = self::normalizeDate($movie['physicalRelease'] ?? null);

            if ($inCinemas === null && $digitalRelease === null && $physicalRelease === null) {
                continue;
            }

            $titleSlug = $movie['titleSlug'] ?? null;

            $records[] = new MovieRecord(
                id: $id,
                title: (string) ($movie['title'] ?? ''),
                titleSlug: \is_string($titleSlug) ? $titleSlug : null,
                genres: self::normalizeGenres($movie['genres'] ?? null),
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
     * @return list<MovieEntry>
     */
    public function toEntries(
        array $records,
        ArrInstance $instance,
        \DateTimeImmutable $rangeStart,
        \DateTimeImmutable $rangeEnd,
    ): array {
        $entries = [];
        $rangeStartDate = $rangeStart->format('Y-m-d');
        $rangeEndDate = $rangeEnd->format('Y-m-d');

        foreach ($records as $record) {
            if (! $record instanceof MovieRecord) {
                continue;
            }

            $releaseDates = [
                [$record->inCinemas, 'cinema'],
                [$record->digitalRelease, 'digital'],
                [$record->physicalRelease, 'physical'],
            ];

            foreach ($releaseDates as [$date, $releaseType]) {
                if ($date === null || $date < $rangeStartDate || $date > $rangeEndDate) {
                    continue;
                }

                $entries[] = $this->toEntry($record, $date, $releaseType, $instance);
            }
        }

        return $entries;
    }

    private function toEntry(
        MovieRecord $record,
        string $date,
        string $releaseType,
        ArrInstance $instance,
    ): MovieEntry {
        $mediaStatus = match (true) {
            $record->hasFile => MediaStatus::Downloaded,
            $record->status === 'deleted' => MediaStatus::Error,
            $record->isAvailable => MediaStatus::Missing,
            default => MediaStatus::Upcoming,
        };

        $slug = $record->titleSlug ?? (string) $record->id;
        $url = $instance->publicUrl !== null ? "{$instance->publicUrl}/movie/{$slug}" : null;

        return new MovieEntry(
            id: "{$instance->id}:{$record->id}:{$releaseType}",
            instanceId: $instance->id,
            status: $mediaStatus,
            url: $url,
            title: $record->title,
            date: $date,
            releaseType: $releaseType,
            genres: $record->genres,
        );
    }

    /**
     * @return list<string>
     */
    private static function normalizeGenres(mixed $value): array
    {
        if (! \is_array($value)) {
            return [];
        }

        $genres = [];

        foreach ($value as $genre) {
            if (\is_string($genre)) {
                $genres[] = $genre;
            }
        }

        return $genres;
    }

    private static function normalizeDate(mixed $value): ?string
    {
        if (! \is_string($value) || \preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $parts) !== 1) {
            return null;
        }

        return \checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $parts[0] : null;
    }
}
