import type { LeadNote } from '@/components/staff/lead-notes';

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
    /** The permissions of a staff member. */
    can?: string[];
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
    can_qualify: boolean;
    view: LeadView;
};

/** What the view window of a lead shows. */
export type LeadView = {
    client_id: number;
    phone: string | null;
    email: string | null;
    company: string | null;
    has_account: boolean;
    chat_id: number | null;
    owner: string | null;
    owner_id: number | null;
    claimed_at: string | null;
    lost_reason: string | null;
    inquiries: {
        reference: string;
        title: string;
        sent: string;
        status: StatusBadge;
    }[];
    /** The ones coming up. */
    visits: {
        id: number;
        when: string;
        sales: string | null;
        status: StatusBadge;
    }[];
    notes: LeadNote[];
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

/** A visit of the user's own lead that needs a sales person. */
export type VisitToAssign = VisitRow & {
    hours: string;
    /** Who turned down this time last. */
    declined: { name: string; reason: string | null } | null;
    people: VisitPerson[];
};

/** A visit in the tables, with what its view window shows. */
export type ListedVisit = VisitRow & {
    client_id: number;
    chat_id: number | null;
    phone: string | null;
    email: string | null;
    /** "2027-03-03" and "11:00", as the date and time fields take them. */
    date: string;
    starts: string;
    full_day: string;
    ends: string;
    inquiry: string | null;
    notes: string | null;
    owner: string | null;
    booked: string;
    /** What Sales answered, newest first. */
    answers: {
        id: number;
        name: string;
        declined: boolean;
        when: string;
        reason: string | null;
    }[];
};

/** What the windows that move and cancel a visit need. */
export type VisitToChange = Pick<
    ListedVisit,
    'id' | 'client' | 'day' | 'time' | 'sales' | 'status' | 'date' | 'starts'
>;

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

/** One thing in a list of what waits for a decision. */
export type WaitingItem = {
    url: string;
    /** "Quotation", "Refund" or the status of an order. */
    kind: string;
    /** How long it has waited: "3 hours". */
    waiting: string | null;
    heading: string;
    who: string;
    amount: string;
};

export type PrivateFile = {
    id: number;
    name: string;
    size: string;
    is_image: boolean;
    url: string;
};
