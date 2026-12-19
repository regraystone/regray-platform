export type CalendarDay = {
    date: string;
    weekday: string;
    number: number;
    label: string;
    in_month: boolean;
    is_today: boolean;
    holiday: string | null;
};

export type CalendarVisit = {
    key: string;
    kind: 'showroom' | 'site';
    state: 'waiting' | 'confirmed' | 'mark' | 'done';
    day: string;
    /** Minutes after midnight. */
    start: number;
    minutes: number;
    time: string;
    ends: string;
    client: string;
    note: string;
    with: string | null;
    url: string | null;
};

export type CalendarData = {
    view: 'day' | 'week' | 'month';
    day: string;
    today: string;
    title: string;
    previous: string;
    next: string;
    days: CalendarDay[];
    visits: CalendarVisit[];
};
