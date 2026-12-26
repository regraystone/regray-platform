/**
 * Working days as App\Support\WorkingDays counts them: Monday to Saturday,
 * without holidays, plus the Sundays and holidays added to a project. Dates
 * are "YYYY-MM-DD" strings, read as calendar days with no time zone.
 */

const DAY = 86_400_000;

export const toDate = (day: string) => new Date(`${day}T00:00:00Z`);

export const fromDate = (date: Date) => date.toISOString().slice(0, 10);

export const addDays = (day: string, days: number) =>
    fromDate(new Date(toDate(day).getTime() + days * DAY));

/** Whole days from one date to the other. */
export const daysBetween = (from: string, to: string) =>
    Math.round((toDate(to).getTime() - toDate(from).getTime()) / DAY);

export const isDay = (day: string) =>
    /^\d{4}-\d{2}-\d{2}$/.test(day) && !Number.isNaN(toDate(day).getTime());

export const isSunday = (day: string) => toDate(day).getUTCDay() === 0;

const format = (day: string, options: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', ...options }).format(
        toDate(day),
    );

/** "Wed, Jan 20". */
export const longDay = (day: string) =>
    format(day, { weekday: 'short', month: 'short', day: 'numeric' });

/** "Jan 20". */
export const shortDay = (day: string) =>
    format(day, { month: 'short', day: 'numeric' });

/** "Jan 7 to 13", "Jan 28 to Feb 3", or "Jan 7". */
export function range(from: string, to: string) {
    if (from === to) {
        return shortDay(from);
    }

    return from.slice(0, 7) === to.slice(0, 7)
        ? `${shortDay(from)} to ${toDate(to).getUTCDate()}`
        : `${shortDay(from)} to ${shortDay(to)}`;
}

/** "Jan 18", "Jan 18 and 19" or "Jan 18 to 21". */
export const clashDays = (from: string, to: string) =>
    addDays(from, 1) === to
        ? `${shortDay(from)} and ${from.slice(0, 7) === to.slice(0, 7) ? toDate(to).getUTCDate() : shortDay(to)}`
        : range(from, to);

export function workingDays(holidays: string[], max: number) {
    const closed = new Set(holidays);
    const isWorking = (day: string, extra: string[] = []) =>
        extra.includes(day) || (!isSunday(day) && !closed.has(day));

    return {
        isHoliday: (day: string) => closed.has(day),
        isWorking,
        /** The day it ends, starting on `start` and running `days` working days. */
        end(start: string, days: number, extra: string[] = []) {
            let left = Math.max(1, Math.min(days, max));
            let day = start;

            for (let i = 0; i < max * 2; i++, day = addDays(day, 1)) {
                if (isWorking(day, extra) && --left === 0) {
                    return day;
                }
            }

            return day;
        },
    };
}
