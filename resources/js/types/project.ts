import type { StatusBadge } from '@/types/marketing';

/** The dates of one version, to draw its timeline. Days are "Y-m-d". */
export type TimelineData = {
    delivery: { from: string; to: string; text: string };
    projects: { name: string; from: string; to: string; days: number }[];
    installer: { name: string; from: string; to: string } | null;
    holidays: { date: string; name: string }[];
};

/** The order that is open on Projects. */
export type ProjectOrder = {
    /** What to do next: set dates, wait, set other dates, follow the work, or nothing. */
    stage: 'schedule' | 'sent' | 'another' | 'work' | 'closed';
    badge: StatusBadge;
    /** Delayed with its old dates, or its target completion passed. */
    late: 'needs_date' | 'overdue' | null;
    /** The approved target completion: "Jan 6". */
    due: string | null;
    /** "For Lorna Villanueva · materials released Dec 27" */
    line: string;
    /** Why it is delayed or on hold, or what the client asked for. */
    note: { title: string; text: string } | null;
    /** The version with the client, else the approved one, else the last one sent. */
    timeline: TimelineData | null;
    /** The last day of that version: "Jan 6, 2027". */
    planned_finish: string | null;
    /** "Dec 26, 3:00 PM", while the client is checking. */
    sent: string | null;
    schedule: ScheduleData;
    progress: ProgressData;
};

export type ScheduleInstaller = {
    id: number;
    name: string;
    phone: string | null;
    /** Why the Project Coordinator asked for someone else, while it is open. */
    change_asked: string | null;
};

export type ScheduleProject = {
    id: number;
    name: string;
    installed: boolean;
    /** "Finished Dec 25". Its dates can no longer change. */
    settled: string | null;
};

export type ScheduleForm = {
    delivery_date: string;
    delivery_time: string;
    delivery_hours: string;
    projects: {
        id: number;
        starts_on: string;
        days: string;
        extra: string[];
    }[];
    /** Null when nobody installs it. */
    installer: { starts_on: string; days: string } | null;
    reason: string;
};

export type ScheduleVersion = {
    name: string;
    sent: string;
    by: string;
    delivery: string;
    done: string | null;
    reason: string | null;
    answer: {
        label: string;
        tone: StatusBadge['tone'];
        reason: string | null;
        when: string;
        by: string | null;
    } | null;
    in_force: boolean;
};

/** Another open order the installer is booked on. */
export type Booking = {
    reference: string;
    from: string;
    to: string;
};

export type ScheduleData = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    target_date: string | null;
    pickup: boolean;
    locked: string | null;
    needs_reason: boolean;
    must_send: boolean;
    outstanding: string[];
    /** "Done Dec 19". The delivery can no longer change. */
    delivery_settled: string | null;
    site: {
        address: string | null;
        contact: string | null;
        map: string | null;
        /** The client dropped a pin, so the map opens on it. */
        pinned: boolean;
    };
    state: { label: string; tone: StatusBadge['tone']; text: string };
    projects: ScheduleProject[];
    /** Does every project installed on site. */
    installer: ScheduleInstaller | null;
    form: ScheduleForm;
    holidays: { date: string; name: string }[];
    bookings: Booking[];
    times: { value: string; label: string }[];
    versions: ScheduleVersion[];
    today: string;
    max_hours: number;
    max_days: number;
};

export type ProgressProject = {
    id: number;
    name: string;
    photo: string | null;
    state: StatusBadge;
    line: string;
    photos: { id: number; name: string; url: string; is_image: boolean }[];
    can_start: boolean;
    can_finish: boolean;
    can_undo_start: boolean;
    can_undo_finish: boolean;
};

/** The progress page: each project, the status and completing the order. */
export type ProgressData = {
    reference: string;
    status: StatusBadge;
    locked: string | null;
    state: { label: string; tone: StatusBadge['tone']; text: string };
    choices: { value: string; label: string; needs_reason: boolean }[];
    back_to: string | null;
    /** Why work cannot move forward, while the initial payment is unpaid. */
    unpaid: string | null;
    /** Every project is finished, but the order cannot be completed yet, and why. */
    blocked: string | null;
    can_complete: boolean;
    left: number;
    projects: ProgressProject[];
};
