import type { CalendarResponse } from './api.js';

export class ApiError extends Error {
  readonly status: number;
  /** Retry-After delay in seconds, or null when the response had none. */
  readonly retryAfter: number | null;

  constructor(message: string, status: number, retryAfter: number | null = null) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.retryAfter = retryAfter;
  }
}

export function parseRetryAfter(value: string | null): number | null {
  if (value === null || value.trim() === '') return null;
  const seconds = Number(value.trim());
  if (Number.isFinite(seconds) && seconds >= 0) return Math.ceil(seconds);
  const date = Date.parse(value);
  if (Number.isNaN(date)) return null;
  return Math.max(0, Math.ceil((date - Date.now()) / 1000));
}

/** Retry network errors and 5xx at most once; never retry a 4xx response. */
export function shouldRetryApiError(failureCount: number, error: unknown): boolean {
  if (error instanceof ApiError && error.status >= 400 && error.status < 500) return false;
  return failureCount < 1;
}

type CalendarFetcher = (
  month: string,
  options: { signal?: AbortSignal; refresh?: boolean },
) => Promise<CalendarResponse>;

export interface CalendarRequestOptions {
  manual: boolean;
  refresh: boolean;
}

export interface CalendarRequester {
  request(
    month: string,
    signal: AbortSignal | undefined,
    options: CalendarRequestOptions,
  ): Promise<CalendarResponse>;
  canAutoRefetch(): boolean;
  dispose(): void;
}

export function createCalendarRequester(
  fetcher: CalendarFetcher,
  onCooldownEnd?: () => void,
): CalendarRequester {
  let rateLimitedUntil = 0;
  let cooldownTimer: ReturnType<typeof setTimeout> | undefined;

  function startCooldown(seconds: number) {
    const delay = Math.max(0, seconds) * 1000;
    if (delay === 0) return;
    const until = Date.now() + delay;
    if (until <= rateLimitedUntil) return;
    rateLimitedUntil = until;
    clearTimeout(cooldownTimer);
    cooldownTimer = setTimeout(() => {
      cooldownTimer = undefined;
      rateLimitedUntil = 0;
      onCooldownEnd?.();
    }, delay);
  }

  return {
    async request(month, signal, options) {
      if (!options.manual && Date.now() < rateLimitedUntil) {
        const wait = Math.ceil((rateLimitedUntil - Date.now()) / 1000);
        throw new ApiError('Too many requests', 429, wait);
      }
      try {
        return await fetcher(month, { signal, refresh: options.refresh });
      } catch (error) {
        if (error instanceof ApiError && error.status === 429) {
          startCooldown(error.retryAfter ?? 60);
        }
        throw error;
      }
    },
    canAutoRefetch: () => Date.now() >= rateLimitedUntil,
    dispose() {
      clearTimeout(cooldownTimer);
    },
  };
}
