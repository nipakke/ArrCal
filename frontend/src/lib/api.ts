import { ApiError, parseRetryAfter } from './calendarRequest.js';

export type MediaStatus = 'downloaded' | 'downloading' | 'queued' | 'missing' | 'upcoming' | 'error';

export type ReleaseType = 'cinema' | 'digital' | 'physical';

export type ServiceType = 'radarr' | 'sonarr';

interface EntryBase {
  id: string;
  instanceId: string;
  status: MediaStatus;
  url: string | null;
  title: string;
}

export interface MovieEntry extends EntryBase {
  type: 'movie';
  date: string;
  releaseType: ReleaseType;
  genres: string[];
  tags: string[];
}

export interface EpisodeEntry extends EntryBase {
  type: 'episode';
  seriesTitle: string | null;
  season: number | null;
  episode: number | null;
  airDateUtc: string;
  genres: string[];
  tags: string[];
}

export type CalendarEntry = MovieEntry | EpisodeEntry;

export const RELEASE_TYPE_LABELS: Record<ReleaseType, string> = {
  cinema: 'In Cinemas',
  digital: 'Digital',
  physical: 'Physical',
};

export interface ServiceStatus {
  id: string;
  type: ServiceType;
  label: string | null;
  enabled: boolean;
  error: string | null;
  fetchedAt: string | null;
  refreshing: boolean;
}

export interface CalendarResponse {
  month: string;
  entries: CalendarEntry[];
  services: ServiceStatus[];
}

const BASE = '/api';

/**
 * Fetch calendar data for a given month.
 * @param month - YYYY-MM format
 * @param options - abort signal and force-refresh flag
 */
export async function fetchCalendar(
  month: string,
  options: { signal?: AbortSignal; refresh?: boolean } = {},
): Promise<CalendarResponse> {
  const { signal, refresh = false } = options;

  // DEMO mode: deterministic mock data, no network — dynamic import allows Vite
  // to tree-shake the entire demo-calendar module from production builds
  if (import.meta.env.VITE_DEMO) {
    const { generateDemoCalendar } = await import('./demo-calendar.js');
    return generateDemoCalendar(month);
  }

  // PRODUCTION: fetch from server
  const params = new URLSearchParams({ month });
  if (refresh) params.set('refresh', '1');
  const res = await fetch(`${BASE}/calendar?${params}`, { signal });

  if (!res.ok) {
    const body = await res.json().catch(() => ({ error: null }));
    const message =
      typeof body?.error === 'string' && body.error ? body.error : `HTTP ${res.status}`;
    throw new ApiError(message, res.status, parseRetryAfter(res.headers.get('Retry-After')));
  }

  return res.json() as Promise<CalendarResponse>;
}
