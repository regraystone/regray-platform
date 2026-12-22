/** The colours a status badge can have. */
export type Tone =
    | 'amber'
    | 'blue'
    | 'green'
    | 'rose'
    | 'sky'
    | 'slate'
    | 'violet'
    | 'yellow';

export type StatusBadge = { label: string; tone: Tone };

export type Option = { value: string; label: string };

/** The open page of a list, and which rows it shows. */
export type Paging = {
    page: number;
    last: number;
    from: number | null;
    to: number | null;
    total: number;
};

/** What the staff menu and bell need, shared with every staff page. */
export type StaffShared = {
    role: string | null;
    /** Decides on quotations: the owner, or their backup while there is one. */
    approves: boolean;
    /** What waits for the user, by the name of its menu item. */
    counts: Record<string, number>;
    unread_notices: number;
    notices: {
        id: string;
        title: string;
        body: string;
        when: string;
        unread: boolean;
    }[];
};

export type UnclaimedLead = {
    id: number;
    name: string;
    since: string;
    source: string;
    label: string;
    detail: string;
};

export type LeadRow = {
    id: number;
    name: string;
    claimed: string | null;
    inquiry: { reference: string; title: string } | null;
    source: string;
    status: 'unclaimed' | 'claimed' | 'qualified' | 'lost';
    next: { kind: string; label: string; action: string; url: string };
};

export type StaffOption = { id: number; name: string; open: number };

export type VisitRow = {
    id: number;
    lead_id: number;
    client: string;
    about: string;
    day: string;
    time: string;
    soon: string | null;
    hint: string | null;
    unclaimed: boolean;
    status: StatusBadge;
    sales: string | null;
    since: string | null;
};

export type BusyBlock = { left: number; width: number; label: string };

export type VisitPerson = {
    id: number;
    name: string;
    note: string;
    free: boolean;
    declined: boolean;
    busy: BusyBlock[];
};

export type SelectedVisit = VisitRow & {
    title: string;
    notes: string | null;
    sales_id: number | null;
    declined: string | null;
    date: string;
    starts: string;
    block: BusyBlock;
    people: VisitPerson[];
    asked: boolean;
};

export type ClosedDay = { id: number; day: string; name: string };

export type PrivateFile = {
    id: number;
    name: string;
    size: string;
    is_image: boolean;
    url: string;
};
