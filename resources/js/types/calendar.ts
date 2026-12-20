export type CalendarDay = {
    date: string;
    weekday: string;
    number: number;
    label: string;
    in_month: boolean;
    is_today: boolean;
    is_sunday: boolean;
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
    reference: string | null;
    note: string;
    with: string | null;
    url: string | null;
};

export type CalendarData = {
    view: 'day' | 'week' | 'weeks' | 'month';
    day: string;
    today: string;
    title: string;
    previous: string;
    next: string;
    days: CalendarDay[];
    visits: CalendarVisit[];
};
