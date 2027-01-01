import type { CalendarEntry } from './api.js';

export interface DayGroup {
  key: string;
  entries: CalendarEntry[];
}

function seriesMergeKey(entry: CalendarEntry): string | null {
  if (entry.type !== 'episode') return null;
  if (entry.seriesId !== null) return `ep:${entry.instanceId}:${entry.seriesId}`;
  if (entry.seriesTitle) return `title:${entry.instanceId}:${entry.seriesTitle}`;
  return null;
}

export function groupDayEntries(entries: readonly CalendarEntry[]): DayGroup[] {
  const groups: DayGroup[] = [];
  const byId = new Map<string, DayGroup>();

  for (const entry of entries) {
    const id = seriesMergeKey(entry);
    const existing = id ? byId.get(id) : undefined;
    if (existing) {
      existing.entries.push(entry);
      if (existing.entries.length === 2) existing.key = `group:${id}`;
    } else {
      const group: DayGroup = { key: entry.id, entries: [entry] };
      groups.push(group);
      if (id) byId.set(id, group);
    }
  }

  for (const group of groups) {
    if (group.entries.length > 1) {
      group.entries.sort((a, b) => {
        const at = a.type === 'episode' ? a.airDateUtc : '';
        const bt = b.type === 'episode' ? b.airDateUtc : '';
        if (at !== bt) return at.localeCompare(bt);
        const as = a.type === 'episode' ? (a.season ?? 0) : 0;
        const bs = b.type === 'episode' ? (b.season ?? 0) : 0;
        if (as !== bs) return as - bs;
        const ae = a.type === 'episode' ? (a.episode ?? 0) : 0;
        const be = b.type === 'episode' ? (b.episode ?? 0) : 0;
        return ae - be;
      });
    }
  }

  return groups;
}
