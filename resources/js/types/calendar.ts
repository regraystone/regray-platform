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
    kind: 'showroom' | 'site' | 'target';
    state:
        | 'waiting'
        | 'another_date'
        | 'confirmed'
        | 'mark'
        | 'done'
        | 'passed'
        | 'target';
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
    title: string;
    previous: string;
    next: string;
    days: CalendarDay[];
    visits: CalendarVisit[];
};
