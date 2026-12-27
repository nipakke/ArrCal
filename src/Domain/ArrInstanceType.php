<?php

declare(strict_types=1);

namespace ArrCal\Domain;

enum ArrInstanceType: string
{
    case Radarr = 'radarr';
    case Sonarr = 'sonarr';

    public function serviceName(): string
    {
        return match ($this) {
            self::Radarr => 'Radarr',
            self::Sonarr => 'Sonarr',
        };
    }
}
