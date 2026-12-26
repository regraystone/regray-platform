import type { StatusBadge } from '@/types/marketing';
import type { JobOrderFile } from '@/types/operations';

/** Another project an installer is booked on. */
export type Booking = {
    reference: string;
    project: string;
    /** Its dates once the Project Coordinator sets them, or its target date until then. */
    when: string;
    lead: boolean;
};

export type AssignedInstaller = {
    /** The assignment. */
    id: number;
    installer_id: number;
    name: string;
    phone: string | null;
    lead: boolean;
    dates: string | null;
    /** The Project Coordinator asked for someone else in their place. */
    change_asked: { by: string; reason: string; when: string } | null;
};

export type InstallationProject = {
    id: number;
    name: string;
    service: string;
    photo: string | null;
    lines: { name: string; details: string | null; quantity: string }[];
    installers: AssignedInstaller[];
    past: { name: string; reason: string | null; when: string | null }[];
    supplies: {
        id: number;
        name: string;
        quantity: string;
        by: string;
        when: string;
    }[];
};

export type InstallationOrder = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    target_date: string | null;
    address: string | null;
    job_order: { number: string; file: JobOrderFile | null } | null;
    /** The materials list went to Supply Operations. */
    listed: boolean;
    /** Why nothing can change now. */
    locked: string | null;
    /** Why the list cannot be submitted yet, leaving out the installers' check. */
    blocker: string | null;
    projects: InstallationProject[];
};

/** An active installer, and whether they are free around the order's target date. */
export type InstallerChoice = {
    id: number;
    name: string;
    phone: string | null;
    free: StatusBadge;
    bookings: Booking[];
};

export type AssignmentRow = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    target_date: string | null;
    job_order: string | null;
    issued: string | null;
    projects: { name: string; installers: string | null }[];
    state: StatusBadge;
    action: 'Assign' | 'Continue' | 'Open' | 'Reassign';
    waiting: boolean;
};

export type InstallerRow = {
    id: number;
    name: string;
    phone: string;
    phone_display: string;
    active: boolean;
    /** The project they work on today. */
    working: string | null;
    next_free: string | null;
    bookings: Booking[];
    booked: boolean;
};
