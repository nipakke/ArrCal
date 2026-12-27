import type { CalendarCell } from './api.js';

export function formatLocalDate(date: Date): string {
  return `${String(date.getFullYear()).padStart(4, '0')}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

export function localDateToday(now: Date = new Date()): string {
  return formatLocalDate(now);
}

export function msUntilLocalMidnight(now: Date = new Date()): number {
  const next = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
  return next.getTime() - now.getTime();
}

export function addLocalDays(dateStr: string, days: number): string {
  const [year, month, day] = dateStr.split('-').map(Number);
  return formatLocalDate(new Date(year, month - 1, day + days));
}

export function buildEmptyCalendarCells(yearMonth: string): CalendarCell[] {
  const [year, month] = yearMonth.split('-').map(Number);
  const monthStart = new Date(year, month - 1, 1);
  const gridStart = new Date(year, month - 1, 1 - monthStart.getDay());
  const cells: CalendarCell[] = [];

  for (let offset = 0; offset < 42; offset++) {
    const date = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + offset);
    cells.push({
      date: formatLocalDate(date),
      day: date.getDate(),
      entries: [],
    });
  }

  return cells;
}
