import type { CalendarEntry } from './api.js';
import { formatLocalDate } from './calendar.js';

export interface CalendarCell {
  date: string;
  day: number;
  entries: CalendarEntry[];
}

/**
 * Build a 42-cell grid for the local calendar month, starting on `weekStart`
 * (0 = Sunday … 6 = Saturday), and place entries on their local day. Movies
 * use their plain date; episodes use `airDateUtc` converted to the browser's
 * timezone. Only entries on days of `month` are placed; leading/trailing
 * neighbour-month spillover cells stay empty so the 6-week frame is preserved.
 */
export function buildCalendarGrid(
  month: string,
  entries: readonly CalendarEntry[],
  weekStart = 0,
): CalendarCell[] {
  const [year, monthNumber] = month.split('-').map(Number);
  const firstOfMonth = new Date(Date.UTC(year, monthNumber - 1, 1));
  const startOffset = (firstOfMonth.getUTCDay() - weekStart + 7) % 7;

  const cells: CalendarCell[] = [];
  const cellsByDate = new Map<string, CalendarCell>();

  for (let offset = 0; offset < 42; offset++) {
    const date = new Date(Date.UTC(year, monthNumber - 1, 1 - startOffset + offset));
    const dateString = `${String(date.getUTCFullYear()).padStart(4, '0')}-${String(date.getUTCMonth() + 1).padStart(2, '0')}-${String(date.getUTCDate()).padStart(2, '0')}`;
    const cell: CalendarCell = { date: dateString, day: date.getUTCDate(), entries: [] };
    cells.push(cell);
    cellsByDate.set(dateString, cell);
  }

  for (const entry of entries) {
    const date =
      entry.type === 'movie' ? entry.date : formatLocalDate(new Date(entry.airDateUtc));
    if (date.slice(0, 7) !== month) continue;
    cellsByDate.get(date)?.entries.push(entry);
  }

  for (const cell of cells) {
    cell.entries.sort((a, b) => (a.type === b.type ? 0 : a.type === 'movie' ? -1 : 1));
  }

  return cells;
}
