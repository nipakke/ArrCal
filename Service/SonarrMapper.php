<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\CalendarEntry;
use ArrCal\Domain\EpisodeRecord;
use ArrCal\Domain\MediaStatus;
use ArrCal\Domain\MediaType;

final class SonarrMapper implements ArrMapper
{
    /**
     * @param  array<int, mixed>  $raw
     * @return list<EpisodeRecord>
     */
    public function toRecords(array $raw): array
    {
        $records = [];
        $utc = new \DateTimeZone('UTC');

        foreach ($raw as $episode) {
            if (! \is_array($episode)) {
                continue;
            }

            $airDateUtc = $episode['airDateUtc'] ?? null;

            if (! \is_string($airDateUtc)) {
                continue;
            }

            try {
                new \DateTimeImmutable($airDateUtc, $utc);
            } catch (\Throwable) {
                continue;
            }

            $series = \is_array($episode['series'] ?? null) ? $episode['series'] : [];

            $records[] = new EpisodeRecord(
                title: (string) ($episode['title'] ?? ''),
                monitored: (bool) ($episode['monitored'] ?? false),
                hasFile: ($episode['episodeFileId'] ?? 0) > 0,
                airDateUtc: $airDateUtc,
                seriesTitle: $series['title'] ?? null,
                seriesSlug: $series['titleSlug'] ?? $series['slug'] ?? null,
                seasonNumber: $episode['seasonNumber'] ?? null,
                episodeNumber: $episode['episodeNumber'] ?? null,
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
        $utc = new \DateTimeZone('UTC');
        $gridStartDate = $gridStart->format('Y-m-d');
        $gridEndDate = $gridEnd->format('Y-m-d');
        $publicUrl = $instance->publicUrl ?? '';

        foreach ($records as $record) {
            if (! $record instanceof EpisodeRecord) {
                continue;
            }

            $dateStr = (new \DateTimeImmutable($record->airDateUtc, $utc))
                ->setTimezone($timezone)
                ->format('Y-m-d');

            if ($dateStr < $gridStartDate || $dateStr > $gridEndDate) {
                continue;
            }

            $mediaStatus = match (true) {
                $record->hasFile => MediaStatus::Downloaded,
                new \DateTimeImmutable($record->airDateUtc) > new \DateTimeImmutable('now') => MediaStatus::Upcoming,
                default => MediaStatus::Missing,
            };

            $slug = $record->seriesSlug;
            $url = $slug !== null ? "{$publicUrl}/series/{$slug}" : null;

            $entries[] = new CalendarEntry(
                date: new \DateTimeImmutable($dateStr, $utc),
                title: $record->title,
                type: MediaType::Episode,
                status: $mediaStatus,
                serviceSource: 'sonarr',
                monitored: $record->monitored,
                url: $url,
                metadata: [
                    'seriesTitle' => $record->seriesTitle,
                    'seasonNumber' => $record->seasonNumber,
                    'episodeNumber' => $record->episodeNumber,
                    'airDateUtc' => $record->airDateUtc,
                ],
                instanceId: $instance->id,
                instanceLabel: $instance->label,
            );
        }

        return $entries;
    }
}
