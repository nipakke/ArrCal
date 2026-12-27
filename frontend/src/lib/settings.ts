export const VIEW_VALUES = ['month', 'agenda'] as const;
export type ViewMode = (typeof VIEW_VALUES)[number];

export const STATUS_VALUES = ['all', 'downloaded', 'missing', 'upcoming'] as const;
export type StatusFilter = (typeof STATUS_VALUES)[number];

export type ServiceFilter = 'all' | (string & {});

export interface Settings {
  view: ViewMode;
  service: ServiceFilter;
  status: StatusFilter;
}

export const DEFAULT_SETTINGS: Settings = {
  view: 'month',
  service: 'all',
  status: 'all',
};

function allowed<T extends string>(value: unknown, values: readonly T[], fallback: T): T {
  return typeof value === 'string' && (values as readonly string[]).includes(value)
    ? (value as T)
    : fallback;
}

export function normalizeSettings(raw: unknown, fallback: Settings = DEFAULT_SETTINGS): Settings {
  const source = (raw ?? {}) as Record<string, unknown>;
  return {
    view: allowed(source.view, VIEW_VALUES, fallback.view),
    service:
      typeof source.service === 'string' && source.service.length > 0
        ? source.service
        : fallback.service,
    status: allowed(source.status, STATUS_VALUES, fallback.status),
  };
}
