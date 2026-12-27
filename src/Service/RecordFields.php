<?php

declare(strict_types=1);

namespace ArrCal\Service;

/**
 * Shared normalisation of upstream field values used by both mappers and the
 * tag label cache.
 */
final class RecordFields
{
    /**
     * @return list<string>
     */
    public static function genres(mixed $value): array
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

    /**
     * @return list<int>
     */
    public static function tagIds(mixed $value): array
    {
        if (! \is_array($value)) {
            return [];
        }

        $ids = [];

        foreach ($value as $id) {
            if (\is_int($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Trim a raw `/api/v3/tag` response to an id-to-label map.
     *
     * @return array<int, string>
     */
    public static function tagLabels(mixed $value): array
    {
        if (! \is_array($value)) {
            return [];
        }

        $labels = [];

        foreach ($value as $tag) {
            if (! \is_array($tag)) {
                continue;
            }

            $id = $tag['id'] ?? null;
            $label = $tag['label'] ?? null;

            if (\is_int($id) && \is_string($label) && $label !== '') {
                $labels[$id] = $label;
            }
        }

        return $labels;
    }

    /**
     * @param  list<int>  $tagIds
     * @param  array<int, string>  $labels
     * @return list<string>
     */
    public static function labelsFor(array $tagIds, array $labels): array
    {
        $result = [];

        foreach ($tagIds as $id) {
            if (isset($labels[$id])) {
                $result[] = $labels[$id];
            }
        }

        return $result;
    }
}
