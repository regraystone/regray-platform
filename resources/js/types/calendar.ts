export type CalendarDay = {
    date: string;
    weekday: string;
    number: number;
    is_today: boolean;
    /** False for the days of the weeks around a month. */
    in_month: boolean;
    holiday: string | null;
};

/** What a schedule is, which its colour says. */
export type CalendarKind =
    | 'showroom'
    | 'site'
    | 'delivery'
    | 'project'
    | 'installer'
    | 'completion'
    | 'target';

/** How it stands, which its style says. */
export type CalendarState =
    | 'confirmed'
    | 'waiting'
    | 'attention'
    | 'done'
    | 'delayed'
    | 'hold';

/** One day of a schedule. */
export type CalendarVisit = {
    key: string;
    /** The days of one schedule share it, so they draw as one bar. It also finds its window. */
    bar: string;
    kind: CalendarKind;
    state: CalendarState;
    /** How it stands in words, such as "Overdue". Null when it is simply confirmed or approved. */
    word: string | null;
    day: string;
    /** Minutes after midnight. */
    start: number;
    /** 0 for what has no time in its day, so it is a bar across the top. */
    minutes: number;
    /** "10:00 AM", or null without a time. */
    time: string | null;
    /** "Delivery", "Kitchen counter", "Installer". */
    name: string;
    /** The second line: the client, the installer, or on a client's own calendar the project. */
    who: string;
    /** Goes straight there instead of opening its window. */
    url: string | null;
};

/** What opens when a schedule is clicked. */
export type CalendarWindow = {
    title: string;
    /** "Wed, Jan 13 to Wed, Jan 20", or "Tue, Jan 12, 10:00 AM to 12:00 PM". */
    when: string;
    /** "INQ-1051, Outdoor kitchen", or "No inquiry yet". */
    text: string;
    rows: [label: string, value: string][];
    note: string | null;
    /** The inquiry, only for who can open it. */
    url: string | null;
    /** The main button, when there is more to do than open the inquiry. */
    action: { label: string; url: string } | null;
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
    /** On a client's own calendar everything from today on, for the list on a phone. Empty for staff. */
    coming: CalendarVisit[];
    /** By the bar of each visit, also of what is coming. */
    windows: Record<string, CalendarWindow>;
    /** The kinds its role can see, for the legend. */
    kinds: CalendarKind[];
    /** Whether it is a client's own, which has fewer states and says "your". */
    is_client: boolean;
};
