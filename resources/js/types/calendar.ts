export type CalendarDay = {
    date: string;
    weekday: string;
    number: number;
    is_today: boolean;
    holiday: string | null;
};

/** A visit, or the date a client asked for, which has no time. */
export type CalendarVisit = {
    key: string;
    kind: 'showroom' | 'site' | 'target' | 'delivery' | 'project';
    state:
        | 'waiting'
        | 'another_date'
        | 'confirmed'
        | 'mark'
        | 'done'
        | 'passed'
        | 'target'
        | 'project';
    day: string;
    /** Minutes after midnight. */
    start: number;
    minutes: number;
    time: string;
    ends: string | null;
    client: string;
    note: string;
    with: string | null;
    url: string | null;
};

export type CalendarData = {
    today: string;
    /** The day it was opened on, which its links keep. */
    day: string;
    title: string;
    previous: string;
    next: string;
    days: CalendarDay[];
    visits: CalendarVisit[];
};
