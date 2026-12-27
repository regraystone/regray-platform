import type { StatusBadge } from '@/types/marketing';
import type { JobOrderFile } from '@/types/operations';

export type InstallationSupply = {
    id: number;
    product_id: string;
    name: string;
    quantity: string;
};

export type InstallationProject = {
    id: number;
    name: string;
    service: string;
    photo: string | null;
    lines: { name: string; details: string }[];
    /** The installer checked its stone and furniture on the job order. */
    checked: boolean;
    checked_by: string | null;
    supplies: InstallationSupply[];
};

export type InstallationJobOrder = {
    number: string;
    by: string;
    file: JobOrderFile | null;
};

export type OrderInstaller = { id: number; name: string; phone: string | null };

export type InstallationOrder = {
    reference: string;
    title: string;
    client: string;
    state: StatusBadge;
    waiting: string | null;
    job_order: InstallationJobOrder | null;
    /** The group chat, once they are in it. */
    chat_id: number | null;
    /** When the materials list went to Supply Operations. */
    listed: string | null;
    /** Supply Operations released the materials, so changes are limited. */
    released: boolean;
    /** Why nothing can change now. */
    locked: string | null;
    /** Why the list cannot be submitted yet. */
    blocker: string | null;
    installer: OrderInstaller | null;
    /** The Project Coordinator asked for someone else in their place. */
    change_asked: { by: string; reason: string; when: string } | null;
    past: { name: string; reason: string | null; when: string | null }[];
    projects: InstallationProject[];
    site: {
        address: string | null;
        contact: string | null;
        target_date: string | null;
        /** Without the year: "Jan 25". */
        target_day: string | null;
    };
};

/** The installer and materials list of an inquiry, for all staff to read. */
export type InstallationSummary = {
    state: StatusBadge;
    installer: { name: string; phone: string | null } | null;
    /** When the list went to Supply Operations, and who sent it. */
    listed: string | null;
    projects: {
        id: number;
        name: string;
        checked: boolean;
        supplies: InstallationSupply[];
    }[];
};

/** An active installer, and whether they are free around the order's target date. */
export type InstallerChoice = {
    id: number;
    name: string;
    free: StatusBadge;
    bookings: string[];
};

export type InstallerRow = {
    id: number;
    name: string;
    phone: string | null;
    phone_display: string | null;
    active: boolean;
    availability: StatusBadge;
    booked_on: { title: string; note: string } | null;
    next_free: string | null;
    /** The open inquiries they are on. */
    work: { reference: string; title: string; when: string }[];
};

export type ScheduleDay = {
    /** "2026-12-21". */
    date: string;
    day: number;
    /** "Monday, December 21, 2026". */
    label: string;
    in_month: boolean;
    today: boolean;
    holiday: string | null;
    /** A Sunday or a holiday. */
    off: boolean;
};

/** The days of one inquiry within one week. */
export type ScheduleBar = {
    reference: string;
    title: string;
    /** "Dec 21 to Jan 6", or "Target Jan 25". */
    label: string;
    /** Dates set, only a target date, or its inquiry is completed. */
    kind: 'set' | 'target' | 'done';
    /** The weekday it starts on, where Monday is 0, and how many days it takes. */
    start: number;
    days: number;
    /** Its row under the dates, from 0. Bars on the same days get their own. */
    lane: number;
    /** Whether it starts or ends in this week, or runs on past it. */
    starts: boolean;
    ends: boolean;
    /** Sundays and holidays not worked, counted from the start of the bar. */
    off: { at: number; label: 'Holiday' | 'Day off' }[];
};

export type InstallerPage = InstallerRow & {
    since: string;
    facts: { label: string; value: string; note: string }[];
    schedule: {
        /** "December 2026". */
        title: string;
        /** "1 inquiry with dates set", or that nothing is booked. */
        note: string;
        /** The months the buttons go to, as "2026-12". */
        previous: string;
        this_month: string;
        next: string;
        /** Whole weeks from a Monday, so the first and last can hold days of the months beside it. */
        weeks: { days: ScheduleDay[]; bars: ScheduleBar[] }[];
        /** All open work and when they are free, for a phone. */
        list: { when: string; title: string; badge: StatusBadge }[];
    };
    assigned: {
        reference: string;
        title: string;
        client: string;
        photo: string | null;
        status: StatusBadge;
        dates: string;
        projects: number;
        site: string | null;
        quotation: { name: string; url: string | null } | null;
    }[];
    past: { title: string; text: string; badge: StatusBadge }[];
    details: { added: string; added_by: string | null };
    changes: { title: string; text: string }[];
};
