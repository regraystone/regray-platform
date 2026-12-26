import type { StatusBadge } from '@/types/marketing';

/** A row of the Project Coordinator's list. */
export type ProjectRow = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    target: string;
    note: string | null;
    finished: number;
    projects: number;
    action: 'Schedule' | 'Open';
};

export type ScheduleInstaller = {
    id: number;
    installer_id: number;
    name: string;
    phone: string | null;
    lead: boolean;
    /** Why the Project Coordinator asked for someone else, while it is open. */
    change_asked: string | null;
};

export type ScheduleProject = {
    id: number;
    name: string;
    installed: boolean;
    finished: boolean;
    installers: ScheduleInstaller[];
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
    installers: { id: number; starts_on: string; days: string }[];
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

/** Another open order an installer is booked on. */
export type Booking = {
    installer_id: number;
    reference: string;
    project: string;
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
    site: {
        address: string | null;
        contact: string | null;
        map: string | null;
        /** The client dropped a pin, so the map opens on it. */
        pinned: boolean;
    };
    state: { label: string; tone: StatusBadge['tone']; text: string };
    projects: ScheduleProject[];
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
};

/** The progress page: each project, the status and completing the order. */
export type ProgressData = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    target: string | null;
    delivery: string | null;
    locked: string | null;
    state: { label: string; tone: StatusBadge['tone']; text: string };
    completed: boolean;
    reason: string | null;
    choices: { value: string; label: string; needs_reason: boolean }[];
    back_to: string | null;
    can_complete: boolean;
    left: number;
    projects: ProgressProject[];
};
