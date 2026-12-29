import type { PrivateFile, StatusBadge } from '@/types/marketing';
import type { Money } from '@/types/payments';

export type SalesInquiryRow = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    /** What happens next, and whether it waits for the sales person. */
    next: string;
    mine: boolean;
    sent: string;
};

/** What a revision means for a client who already paid. */
export type RevisionEffect = {
    /** "Client adds now" or "Client gets back" */
    label: string;
    amount: string;
    paid: string;
    balance: string;
};

/** Where Sales can move an inquiry. */
export type StatusAction = {
    action: string;
    label: string;
    note: string;
    /** The question to answer first, when it needs a reason. */
    reason: string | null;
    /** Why it cannot be picked yet. */
    blocked: string | null;
    /** For a refund: the most that can go back. */
    amount: { most: string; paid: string } | null;
};

export type StatusUpdate = {
    /** The inquiry status, and the payment status once there is one. */
    badges: StatusBadge[];
    actions: StatusAction[];
    /** Why there is nowhere to move it. */
    why: string;
};

/** A row of the inquiries list. */
/** The columns the inquiry lists of the roles share. */
export type ListedInquiry = {
    reference: string;
    title: string;
    client: string;
    contact: string | null;
    date: string;
    due: StatusBadge | null;
    /** The inquiry status, and the payment status once the client approved. */
    badges: StatusBadge[];
};

export type InquiryListRow = ListedInquiry & {
    update: StatusUpdate;
    can_edit: boolean;
    chat_id: number | null;
};

export type InquiryStep = {
    label: string;
    who: string;
    when: string;
    state: 'done' | 'current' | 'skipped' | 'locked';
};

export type InquiryDocument = PrivateFile & {
    download_url: string;
    for: string;
    by: string;
    added: string;
    /** The project it was sent for. */
    project_id: number | null;
};

/** Where an inquiry stands, on the pages of Sales and the Owner. */
export type InquiryProgress = {
    /** The day it was sent: "Dec 5, 2026". */
    sent: string;
    facts: {
        label: string;
        value: string;
        note: string;
        badge: StatusBadge | null;
    }[];
    next: {
        title: string;
        text: string;
        tone: 'amber' | 'rose' | 'slate' | 'green';
        /** It waits for the user. */
        mine: boolean;
        visit: { id: number; label: string } | null;
    };
    steps: InquiryStep[];
    /** The inquiry status, and the payment status once there is one. */
    badges: StatusBadge[];
    /** Every revision, the latest first. */
    quotations: QuotationSummary[];
    /** The lines and costs of the latest one. */
    breakdown: {
        notes: { label: string; text: string }[];
        items: {
            project: string;
            details: string;
            quantity: string;
            price: string | null;
            amount: string;
        }[];
        costs: { label: string; value: string }[];
    } | null;
    documents: { title: string; files: InquiryDocument[] }[];
    /** What was asked and paid, once the client approved a quotation. */
    payments: Money | null;
};

/** What the sales person's page of an inquiry adds. */
export type SalesInquiry = Omit<InquiryProgress, 'badges'> & {
    update: StatusUpdate;
    quote: QuoteAction;
    can_visit: boolean;
};

/** The button that opens the quotation to work on. */
export type QuoteAction = {
    label: string;
    /** A draft to open. Null starts a new revision. */
    revision: number | null;
    needs_reason: boolean;
    blocked: string | null;
};

export type QuotationSummary = {
    id: number;
    reference: string;
    title: string;
    client: string;
    revision: number;
    name: string;
    status: StatusBadge;
    total: string;
    initial: string | null;
    valid_until: string | null;
    sent: string | null;
    when: string;
    by: string | null;
    /** Who gave the reason: "Andrea on R1, Dec 15". */
    said: string | null;
    /** Why the owner returned it, or what the client said. */
    reason: string | null;
    letter: PrivateFile | null;
    /** What withdrawing it does, while it waits for the owner. */
    withdraw: string | null;
    effect: RevisionEffect | null;
};

export type SiteVisitRow = {
    id: number;
    reference: string;
    title: string;
    client: string;
    /** Without one, the client hears of it only from the staff. */
    has_account: boolean;
    address: string | null;
    when: string;
    status: StatusBadge;
    /** The date the client asked for instead: "Tue, Jan 19, 10:00 AM". */
    prefers: string | null;
    reason: string | null;
    draftsman: string | null;
    date: string;
    time: string;
    minutes: number;
    can_mark: boolean;
    can_change: boolean;
    /** The client asked for another date, or did not answer in time. */
    needs_date: boolean;
    /** Marking it moves the inquiry to Site visited. */
    moves_inquiry: boolean;
    note: string | null;
};

/** A visit that waits for the user, as a bar above the calendar. */
export type WaitingVisit = {
    id: number;
    title: string;
    text: string;
} & (
    | { kind: 'answer' | 'attendance'; visit: ShowroomVisitBrief }
    | { kind: 'visited' | 'move'; visit: SiteVisitRow }
);

/** What the windows that confirm an answer to a showroom visit say. */
export type ShowroomVisitBrief = {
    id: number;
    client: string;
    /** "Tue, Jan 12, 2:00 PM to 3:00 PM" */
    hours: string;
    inquiry: string | null;
    /** The lead owner, who assigned it. */
    owner: string | null;
    /** Without one, the client hears of it only from the staff. */
    has_account: boolean;
    /** The user's other visits that day, while it waits for an answer. */
    day: string | null;
};

/** A showroom visit given to the user. */
export type ShowroomVisit = ShowroomVisitBrief & {
    status: StatusBadge;
    notes: string | null;
    assigned: string | null;
    can_answer: boolean;
    can_mark: boolean;
};

/** An inquiry a site visit can be booked for. */
export type SiteVisitChoice = {
    reference: string;
    title: string;
    client: string;
    has_account: boolean;
    address: string | null;
    landmark: string | null;
    pin: { lat: number; lng: number } | null;
    /** Why it cannot be booked now. */
    blocked: string | null;
};
