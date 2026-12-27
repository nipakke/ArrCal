export const MONTH_MIN = '2020-01';
export const MONTH_MAX = '2099-12';

const MONTH_PATTERN = /^\d{4}-\d{2}$/;

export function parseMonth(value: string | null | undefined): string | null {
  if (!value || !MONTH_PATTERN.test(value)) return null;
  const month = Number(value.slice(5, 7));
  if (month < 1 || month > 12) return null;
  if (value < MONTH_MIN || value > MONTH_MAX) return null;
  return value;
}

export function readMonthFromUrl(search: string): string | null {
  return parseMonth(new URLSearchParams(search).get('month'));
}

/**
 * Write the month query parameter on the current document URL, keeping any
 * base path (such as the demo's `/ArrCal/`) and unrelated parameters.
 */
export function writeMonthToUrl(month: string | null, mode: 'push' | 'replace'): boolean {
  const original = window.location.href;
  const url = new URL(original);
  if (month === null) url.searchParams.delete('month');
  else url.searchParams.set('month', month);
  if (url.href === original) return false;

  const next = `${url.pathname}${url.search}${url.hash}`;
  if (mode === 'push') history.pushState(null, '', next);
  else history.replaceState(null, '', next);
  return true;
}
