<?php

declare(strict_types=1);

namespace ArrCal\Service;

final class CoverUrl
{
    private const int VERSION_LENGTH = 20;

    /**
     * Extract the poster version from a *arr images list.
     *
     * The version is a prefix of the hash of the poster's remote URL, matching
     * the `h` parameter Radarr appends to its own cover URLs.
     *
     * @return array{hasPoster: bool, version: string|null}
     */
    public static function posterInfo(mixed $images): array
    {
        if (! \is_array($images)) {
            return ['hasPoster' => false, 'version' => null];
        }

        foreach ($images as $image) {
            if (! \is_array($image) || ($image['coverType'] ?? null) !== 'poster') {
                continue;
            }

            $remoteUrl = $image['remoteUrl'] ?? null;
            $version = \is_string($remoteUrl) && $remoteUrl !== ''
                ? \substr(\hash('sha256', $remoteUrl), 0, self::VERSION_LENGTH)
                : null;

            return ['hasPoster' => true, 'version' => $version];
        }

        return ['hasPoster' => false, 'version' => null];
    }

    public static function forEntry(string $instanceId, int $mediaId, ?string $version): string
    {
        $url = '/api/covers/'.\rawurlencode($instanceId).'/'.$mediaId;

        return $version === null ? $url : $url.'?v='.\rawurlencode($version);
    }
}
