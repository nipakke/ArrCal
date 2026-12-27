<?php

declare(strict_types=1);

namespace ArrCal\Domain;

final readonly class QueueRecord
{
    public function __construct(
        public int $id,
        public string $status,
        public string $trackedDownloadState,
    ) {}

    public function mediaStatus(): ?MediaStatus
    {
        if (\in_array($this->trackedDownloadState, ['failedPending', 'failed', 'ignored', 'imported'], true)) {
            return null;
        }

        if (\in_array($this->status, ['failed', 'unknown'], true)) {
            return null;
        }

        if ($this->status === 'downloading' || \in_array($this->trackedDownloadState, ['importPending', 'importing'], true)) {
            return MediaStatus::Downloading;
        }

        if (\in_array($this->status, ['queued', 'paused', 'delay', 'downloadClientUnavailable', 'warning'], true)) {
            return MediaStatus::Queued;
        }

        return null;
    }
}
