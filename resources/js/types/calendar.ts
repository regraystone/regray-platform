export type CalendarDay = {
    date: string;
    weekday: string;
    number: number;
    is_today: boolean;
    /** False for the days of the weeks around a month. */
    in_month: boolean;
    holiday: string | null;
};

export type CalendarView = 'day' | 'week' | 'month';

/** A visit, or the date a client asked for, which has no time. */
export type CalendarVisit = {
    key: string;
    /** The days of one project or installer share it, so they draw as one bar. */
    bar: string;
    kind: 'showroom' | 'site' | 'target' | 'delivery' | 'project' | 'installer';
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
    view: CalendarView;
    title: string;
    previous: string;
    next: string;
    days: CalendarDay[];
    /** What the user can filter by. An empty list is not offered. */
    filters: {
        installers: CalendarOption[];
        coordinators: CalendarOption[];
        statuses: CalendarOption[];
    };
    /** The filters in use, empty when not. */
    chosen: { installer: string; coordinator: string; status: string };
    visits: CalendarVisit[];
};

export type CalendarOption = { value: string; label: string };
