export const SETTINGS_KEY = 'arrcal:settings';

export const VIEW_VALUES = ['month', 'agenda'] as const;
export type ViewMode = (typeof VIEW_VALUES)[number];

export const STATUS_VALUES = ['all', 'downloaded', 'downloading', 'queued', 'missing', 'upcoming', 'error'] as const;
export type StatusFilter = (typeof STATUS_VALUES)[number];

export const WEEK_START_VALUES = ['auto', 'sunday', 'monday'] as const;
export type WeekStartSetting = (typeof WEEK_START_VALUES)[number];

export const THEME_VALUES = ['dark', 'light', 'system'] as const;
export type ThemeSetting = (typeof THEME_VALUES)[number];

export type ServiceFilter = 'all' | (string & {});

export interface Settings {
  view: ViewMode;
  service: ServiceFilter;
  status: StatusFilter;
  weekStart: WeekStartSetting;
  theme: ThemeSetting;
}

function allowed<T extends string>(value: unknown, values: readonly T[]): T | undefined {
  return typeof value === 'string' && (values as readonly string[]).includes(value)
    ? (value as T)
    : undefined;
}

/** Saved settings hold only values the user explicitly chose. */
export function normalizeSavedSettings(raw: unknown): Partial<Settings> {
  if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) return {};
  const source = raw as Record<string, unknown>;
  const view = allowed(source.view, VIEW_VALUES);
  const status = allowed(source.status, STATUS_VALUES);
  const weekStart = allowed(source.weekStart, WEEK_START_VALUES);
  const theme = allowed(source.theme, THEME_VALUES);
  return {
    ...(view !== undefined ? { view } : {}),
    ...(typeof source.service === 'string' && source.service.length > 0
      ? { service: source.service }
      : {}),
    ...(status !== undefined ? { status } : {}),
    ...(weekStart !== undefined ? { weekStart } : {}),
    ...(theme !== undefined ? { theme } : {}),
  };
}
