import type { WeekStartSetting } from './settings.js';

export function formatLocalDate(date: Date): string {
  return `${String(date.getFullYear()).padStart(4, '0')}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

export function msUntilLocalMidnight(now: Date = new Date()): number {
  const next = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
  return next.getTime() - now.getTime();
}

export function addLocalDays(dateStr: string, days: number): string {
  const [year, month, day] = dateStr.split('-').map(Number);
  return formatLocalDate(new Date(year, month - 1, day + days));
}

/**
 * Resolve the first weekday for the grid: 0 = Sunday … 6 = Saturday.
 * `auto` uses the locale's first day and falls back to Sunday without Intl.Locale week info.
 */
export function resolveWeekStart(setting: WeekStartSetting, locale?: string): number {
  if (setting === 'sunday') return 0;
  if (setting === 'monday') return 1;

  try {
    if (typeof Intl.Locale !== 'function') return 0;
    const localeInfo = new Intl.Locale(locale ?? navigator.language);
    const withWeekInfo = localeInfo as Intl.Locale & {
      getWeekInfo?: () => { firstDay?: unknown };
      weekInfo?: { firstDay?: unknown };
    };
    const weekInfo =
      typeof withWeekInfo.getWeekInfo === 'function' ? withWeekInfo.getWeekInfo() : withWeekInfo.weekInfo;
    const firstDay = weekInfo?.firstDay;
    if (typeof firstDay === 'number' && firstDay >= 1 && firstDay <= 7) {
      return firstDay % 7;
    }
  } catch {
    // Invalid locale or missing week info: fall back to Sunday.
  }
  return 0;
}
