import { RELEASE_TYPE_LABELS, type CalendarEntry, type MediaStatus } from './api.js';
import { addLocalDays, formatLocalDate } from './calendar.js';

export interface StatusDisplay {
  label: string;
  textClass: string;
  /** SVG path data for a 24×24 viewBox drawn with currentColor stroke. */
  iconPaths: readonly string[];
}

const CIRCLE = 'M12 2a10 10 0 1 0 0 20 10 10 0 1 0 0-20';

export const STATUS_DISPLAY: Record<MediaStatus, StatusDisplay> = {
  downloaded: {
    label: 'Downloaded',
    textClass: 'text-success',
    iconPaths: [CIRCLE, 'm8.5 12.5 2.5 2.5 4.5-5'],
  },
  downloading: {
    label: 'Downloading',
    textClass: 'text-primary',
    iconPaths: [CIRCLE, 'M12 7v9', 'm8.5 12.5 3.5 3.5 3.5-3.5'],
  },
  queued: {
    label: 'Queued',
    textClass: 'text-secondary',
    iconPaths: [CIRCLE, 'M8 12h.01', 'M12 12h.01', 'M16 12h.01'],
  },
  missing: {
    label: 'Missing',
    textClass: 'text-error',
    iconPaths: [CIRCLE, 'M8 12h8'],
  },
  upcoming: {
    label: 'Upcoming',
    textClass: 'text-info',
    iconPaths: [CIRCLE, 'M12 6v6l4 2'],
  },
  error: {
    label: 'Error',
    textClass: 'text-warning',
    iconPaths: ['M12 3 2 21h20L12 3z', 'M12 9v5', 'M12 17h.01'],
  },
};

export const STATUS_ORDER: readonly MediaStatus[] = Object.keys(
  STATUS_DISPLAY,
) as MediaStatus[];

export function displayTitle(entry: CalendarEntry): string {
  return entry.type === 'episode' ? entry.seriesTitle || entry.title : entry.title;
}

export function subtitle(entry: CalendarEntry): string | null {
  return entry.type === 'episode' ? entry.title : null;
}

export function episodeTag(entry: CalendarEntry): string | null {
  if (entry.type === 'episode' && entry.season != null && entry.episode != null) {
    return `${entry.season}x${entry.episode}`;
  }
  return null;
}

export function releaseTypeLabel(entry: CalendarEntry): string | null {
  return entry.type === 'movie' ? RELEASE_TYPE_LABELS[entry.releaseType] : null;
}

export function formatAirTime(entry: CalendarEntry): string | null {
  if (entry.type !== 'episode') return null;
  const date = new Date(entry.airDateUtc);
  if (Number.isNaN(date.getTime())) return null;
  return date.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
}

const GROUP_STATUS_PRIORITY: readonly MediaStatus[] = [
  'error',
  'missing',
  'downloading',
  'queued',
  'upcoming',
  'downloaded',
];

export function groupStatus(entries: readonly CalendarEntry[]): MediaStatus {
  for (const status of GROUP_STATUS_PRIORITY) {
    if (entries.some((entry) => entry.status === status)) return status;
  }
  return entries[0]?.status ?? 'upcoming';
}

export function episodeRangeLabel(entries: readonly CalendarEntry[]): string | null {
  const tagged = entries.filter(
    (entry): entry is CalendarEntry & { type: 'episode'; season: number; episode: number } =>
      episodeTag(entry) !== null &&
      entry.type === 'episode' &&
      entry.season !== null &&
      entry.episode !== null,
  );
  if (tagged.length === 0) return null;
  if (tagged.length === 1) return episodeTag(tagged[0]);

  const season = tagged[0].season;
  const sorted = [...tagged].sort((a, b) => a.episode - b.episode);
  const consecutive =
    tagged.every((entry) => entry.season === season) &&
    sorted.every((entry, i) => i === 0 || entry.episode === sorted[i - 1].episode + 1);
  if (consecutive) {
    return `${season}x${sorted[0].episode}-${sorted[sorted.length - 1].episode}`;
  }
  return tagged.map((entry) => episodeTag(entry)).join(', ');
}

export function groupAirTimeLabel(entries: readonly CalendarEntry[]): string | null {
  if (entries.length === 0) return null;
  const episodes = entries.filter((entry) => entry.type === 'episode');
  if (episodes.length === 0) return null;
  const sorted = [...episodes].sort((a, b) =>
    a.type === 'episode' && b.type === 'episode'
      ? a.airDateUtc.localeCompare(b.airDateUtc)
      : 0,
  );
  const first = formatAirTime(sorted[0]);
  const last = formatAirTime(sorted[sorted.length - 1]);
  if (first === last) return first;
  if (first === null) return last;
  if (last === null) return first;
  return `${first}–${last}`;
}

export function groupSummaryTooltip(entries: readonly CalendarEntry[]): string | null {
  if (entries.length <= 1) return null;
  return entries
    .map((entry) => {
      const tag = episodeTag(entry);
      return `${tag ? `${tag} ` : ''}${entry.title} (${STATUS_DISPLAY[entry.status].label})`;
    })
    .join('\n');
}

export function formatFetchedAt(fetchedAt: string, today: string): string {
  const date = new Date(fetchedAt);
  if (Number.isNaN(date.getTime())) return fetchedAt;

  const time = date.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
  if (formatLocalDate(date) === today) return time;

  const sameYear = date.getFullYear() === Number(today.slice(0, 4));
  const day = date.toLocaleDateString(
    undefined,
    sameYear ? { month: 'short', day: 'numeric' } : { year: 'numeric', month: 'short', day: 'numeric' },
  );
  return `${day} ${time}`;
}

export function formatMonth(month: string): string {
  const [year, monthNumber] = month.split('-').map(Number);
  return new Date(year, monthNumber - 1, 1).toLocaleDateString(undefined, {
    year: 'numeric',
    month: 'long',
  });
}

export function formatDayHeading(dateStr: string, today: string): string {
  if (dateStr === today) return 'Today';
  if (dateStr === addLocalDays(today, 1)) return 'Tomorrow';
  return formatShortDate(dateStr, { weekday: 'long' });
}

export function formatShortDate(
  dateStr: string,
  extra: Intl.DateTimeFormatOptions = {},
): string {
  const date = new Date(`${dateStr}T12:00:00`);
  return date.toLocaleDateString(undefined, {
    ...extra,
    month: 'short',
    day: 'numeric',
  });
}

/** Localized short weekday names, starting at `weekStart` (0 = Sunday). */
export function weekdayLabels(weekStart: number): string[] {
  const format = new Intl.DateTimeFormat(undefined, { weekday: 'short' });
  return Array.from({ length: 7 }, (_, index) => {
    const day = ((weekStart + index) % 7) + 7;
    return format.format(new Date(2024, 0, day));
  });
}
