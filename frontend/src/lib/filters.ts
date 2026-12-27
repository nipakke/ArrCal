import type { CalendarEntry } from './api.js';
import type { ServiceFilter, StatusFilter } from './settings.js';

export const ALL_FILTER = 'all';

export interface EntryFilters {
  service: ServiceFilter;
  status: StatusFilter;
  tag: string;
}

export function hasActiveFilters(filters: EntryFilters): boolean {
  return (
    filters.service !== ALL_FILTER ||
    filters.status !== ALL_FILTER ||
    filters.tag !== ALL_FILTER
  );
}

export function filterEntries(entries: CalendarEntry[], filters: EntryFilters): CalendarEntry[] {
  if (!hasActiveFilters(filters)) return entries;
  return entries.filter((entry) => {
    if (filters.service !== ALL_FILTER && entry.instanceId !== filters.service) return false;
    if (filters.status !== ALL_FILTER && entry.status !== filters.status) return false;
    if (filters.tag !== ALL_FILTER && !entry.tags.includes(filters.tag)) return false;
    return true;
  });
}

export function collectTags(entries: CalendarEntry[]): string[] {
  return Array.from(new Set(entries.flatMap((entry) => entry.tags))).sort((a, b) => a.localeCompare(b));
}

export function withSelectedOption(options: string[], selected: string): string[] {
  if (selected === ALL_FILTER || options.includes(selected)) return options;
  return [...options, selected].sort((a, b) => a.localeCompare(b));
}
