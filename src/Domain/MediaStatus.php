<?php

declare(strict_types=1);

namespace ArrCal\Domain;

enum MediaStatus: string
{
    case Downloaded = 'downloaded';
    case Downloading = 'downloading';
    case Queued = 'queued';
    case Missing = 'missing';
    case Upcoming = 'upcoming';
    case Error = 'error';
}
