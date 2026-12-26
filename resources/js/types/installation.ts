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

export type InstallerPage = InstallerRow & {
    since: string;
    facts: { label: string; value: string; note: string }[];
    schedule: {
        weeks: string[];
        /** "Dec 21, 2026 to Jan 31, 2027". */
        title: string;
        /** The Mondays the buttons go to. */
        previous: string;
        this_week: string;
        next: string;
        /** How far today is, in percent. Null when it is not in these weeks. */
        today: number | null;
        rows: {
            reference: string;
            title: string;
            label: string;
            /** The Project Coordinator set its dates. */
            set: boolean;
            /** Its inquiry is completed. */
            done: boolean;
            /** In percent. Null when it is not in these weeks. */
            left: number | null;
            width: number | null;
        }[];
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
