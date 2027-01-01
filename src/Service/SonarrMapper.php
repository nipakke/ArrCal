<?php

declare(strict_types=1);

namespace ArrCal\Service;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\EpisodeEntry;
use ArrCal\Domain\EpisodeRecord;
use ArrCal\Domain\MediaStatus;
use ArrCal\Domain\QueueRecord;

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

            $id = $episode['id'] ?? null;
            if (! \is_int($id)) {
                continue;
            }

            $airDateUtc = $episode['airDateUtc'] ?? null;

            if (! \is_string($airDateUtc)) {
                continue;
            }

            try {
                $airDateUtc = (new \DateTimeImmutable($airDateUtc, $utc))
                    ->setTimezone($utc)
                    ->format('Y-m-d\TH:i:s\Z');
            } catch (\Throwable) {
                continue;
            }

            $series = \is_array($episode['series'] ?? null) ? $episode['series'] : [];

            $seriesTitle = $series['title'] ?? null;
            $seriesSlug = $series['titleSlug'] ?? $series['slug'] ?? null;
            $seasonNumber = $episode['seasonNumber'] ?? null;
            $episodeNumber = $episode['episodeNumber'] ?? null;
            $seriesId = $series['id'] ?? null;
            $poster = CoverUrl::posterInfo($series['images'] ?? null);

            $records[] = new EpisodeRecord(
                id: $id,
                title: (string) ($episode['title'] ?? ''),
                hasFile: (int) ($episode['episodeFileId'] ?? 0) > 0,
                airDateUtc: $airDateUtc,
                seriesTitle: \is_string($seriesTitle) ? $seriesTitle : null,
                seriesSlug: \is_string($seriesSlug) ? $seriesSlug : null,
                seasonNumber: \is_int($seasonNumber) ? $seasonNumber : null,
                episodeNumber: \is_int($episodeNumber) ? $episodeNumber : null,
                seriesId: \is_int($seriesId) ? $seriesId : null,
                hasPoster: $poster['hasPoster'],
                posterVersion: $poster['version'],
            );
        }

        return $records;
    }

    /**
     * @param  array<int, mixed>  $raw
     * @return list<QueueRecord>
     */
    public function toQueueRecords(array $raw): array
    {
        $records = [];

        foreach ($raw as $item) {
            if (! \is_array($item)) {
                continue;
            }

            $id = $item['episodeId'] ?? null;
            if (! \is_int($id)) {
                continue;
            }

            $status = $item['status'] ?? null;
            $state = $item['trackedDownloadState'] ?? null;

            $records[] = new QueueRecord(
                id: $id,
                status: \is_string($status) ? $status : '',
                trackedDownloadState: \is_string($state) ? $state : '',
            );
        }

        return $records;
    }

    /**
     * @param  array<int, mixed>  $records
     * @param  array<int, MediaStatus>  $queueStatuses
     * @return list<EpisodeEntry>
     */
    public function toEntries(
        array $records,
        ArrInstance $instance,
        \DateTimeImmutable $rangeStart,
        \DateTimeImmutable $rangeEnd,
        array $queueStatuses = [],
    ): array {
        $entries = [];
        $rangeStartDate = $rangeStart->format('Y-m-d');
        $rangeEndDate = $rangeEnd->format('Y-m-d');
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        foreach ($records as $record) {
            if (! $record instanceof EpisodeRecord) {
                continue;
            }

            $dateStr = \substr($record->airDateUtc, 0, 10);

            if ($dateStr < $rangeStartDate || $dateStr > $rangeEndDate) {
                continue;
            }

            $queueStatus = $queueStatuses[$record->id] ?? null;

            $mediaStatus = match (true) {
                $record->hasFile => MediaStatus::Downloaded,
                $queueStatus === MediaStatus::Downloading => MediaStatus::Downloading,
                $queueStatus === MediaStatus::Queued => MediaStatus::Queued,
                new \DateTimeImmutable($record->airDateUtc) > $now => MediaStatus::Upcoming,
                default => MediaStatus::Missing,
            };

            $url = $record->seriesSlug !== null && $instance->publicUrl !== null
                ? "{$instance->publicUrl}/series/{$record->seriesSlug}"
                : null;
            $coverUrl = $record->seriesId !== null && $record->hasPoster
                ? CoverUrl::forEntry($instance->id, $record->seriesId, $record->posterVersion)
                : null;

            $entries[] = new EpisodeEntry(
                id: "{$instance->id}:{$record->id}",
                instanceId: $instance->id,
                status: $mediaStatus,
                url: $url,
                coverUrl: $coverUrl,
                title: $record->title,
                seriesTitle: $record->seriesTitle,
                season: $record->seasonNumber,
                episode: $record->episodeNumber,
                airDateUtc: $record->airDateUtc,
                seriesId: $record->seriesId,
            );
        }

        return $entries;
    }
}
