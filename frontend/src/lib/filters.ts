import type { CalendarEntry } from './api.js';
import type { ServiceFilter, StatusFilter } from './settings.js';

export const ALL_FILTER = 'all';

export interface EntryFilters {
  service: ServiceFilter;
  status: StatusFilter;
  genre: string;
  tag: string;
}

export function hasActiveFilters(filters: EntryFilters): boolean {
  return (
    filters.service !== ALL_FILTER ||
    filters.status !== ALL_FILTER ||
    filters.genre !== ALL_FILTER ||
    filters.tag !== ALL_FILTER
  );
}

export function filterEntries(entries: CalendarEntry[], filters: EntryFilters): CalendarEntry[] {
  if (!hasActiveFilters(filters)) return entries;
  return entries.filter((entry) => {
    if (filters.service !== ALL_FILTER && entry.instanceId !== filters.service) return false;
    if (filters.status !== ALL_FILTER && entry.status !== filters.status) return false;
    if (filters.genre !== ALL_FILTER && !entry.genres.includes(filters.genre)) return false;
    if (filters.tag !== ALL_FILTER && !entry.tags.includes(filters.tag)) return false;
    return true;
  });
}

export function collectFilterOptions(entries: CalendarEntry[]): {
  genres: string[];
  tags: string[];
} {
  const genres = new Set<string>();
  const tags = new Set<string>();
  for (const entry of entries) {
    for (const genre of entry.genres) genres.add(genre);
    for (const tag of entry.tags) tags.add(tag);
  }
  const sort = (values: Set<string>) =>
    Array.from(values).sort((a, b) => a.localeCompare(b));
  return { genres: sort(genres), tags: sort(tags) };
}

export function withSelectedOption(options: string[], selected: string): string[] {
  if (selected === ALL_FILTER || options.includes(selected)) return options;
  return [...options, selected].sort((a, b) => a.localeCompare(b));
}
