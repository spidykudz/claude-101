const LOCALE = 'en-GB';

/**
 * "2026-12-01 09:30:00", "2026-12-01T09:30" or "2026-12-01" -> local Date.
 * Parsed by hand because Safari returns Invalid Date for space-separated strings.
 */
export function parseDateTime(value: string): Date {
  const [datePart = '', timePart = ''] = value.replace('T', ' ').split(' ');
  const [year = 1970, month = 1, day = 1] = datePart.split('-').map(Number);
  const [hours = 0, minutes = 0, seconds = 0] = timePart.split(':').map(Number);
  return new Date(year, month - 1, day, hours, minutes, seconds);
}

/** 1234.5 or "1234.50" -> "$1,234.50" */
export function formatMoney(value: number | string, currency = 'USD'): string {
  const amount = typeof value === 'string' ? Number(value) : value;
  return new Intl.NumberFormat('en-US', { style: 'currency', currency }).format(
    Number.isFinite(amount) ? amount : 0,
  );
}

/** 12400 -> "12.4K" */
export function formatCompact(value: number): string {
  return new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(value);
}

/** "2026-12-01" -> "1 Dec 2026" */
export function formatDate(value: string): string {
  return new Intl.DateTimeFormat(LOCALE, { day: 'numeric', month: 'short', year: 'numeric' }).format(
    parseDateTime(value),
  );
}

/** "2026-12-03 15:00:00" -> "15:00" */
export function formatTime(value: string): string {
  return new Intl.DateTimeFormat(LOCALE, { hour: '2-digit', minute: '2-digit', hour12: false }).format(
    parseDateTime(value),
  );
}

/** Date -> "Thursday 3 December 2026" */
export function formatLongDate(date: Date): string {
  return new Intl.DateTimeFormat(LOCALE, {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(date);
}

/** Local "YYYY-MM-DD" key of a Date. */
export function toDateKey(date: Date): string {
  const pad = (part: number) => String(part).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** "bank_transfer" -> "Bank transfer" */
export function humanize(code: string): string {
  const text = code.replace(/_/g, ' ');
  return text.charAt(0).toUpperCase() + text.slice(1);
}

/** Joins first and last name, leaving out empty parts. */
export function fullName(first: string, last: string): string {
  return `${first} ${last}`.trim();
}
