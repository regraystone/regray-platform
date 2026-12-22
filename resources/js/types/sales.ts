import type { PrivateFile, StatusBadge } from '@/types/marketing';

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
    when: string;
    by: string | null;
    /** Why the owner returned it, or what the client said. */
    reason: string | null;
    letter: PrivateFile | null;
    drawings: PrivateFile[];
    can_withdraw: boolean;
    effect: RevisionEffect | null;
};

export type SiteVisitRow = {
    id: number;
    reference: string;
    client: string;
    address: string | null;
    when: string;
    status: StatusBadge;
    reason: string | null;
    draftsman: string | null;
    date: string;
    time: string;
    minutes: number;
    can_mark: boolean;
    can_change: boolean;
};

/** A visit that waits for the user, as a bar above the calendar. */
export type WaitingVisit = {
    kind: 'answer' | 'attendance' | 'visited' | 'move';
    id: number;
    title: string;
    text: string;
};

/** A showroom visit given to the user. */
export type ShowroomVisit = {
    id: number;
    client: string;
    when: string;
    status: StatusBadge;
    inquiry: string | null;
    notes: string | null;
    owner: string | null;
    assigned: string | null;
    /** Their other visits that day, while it waits for an answer. */
    day: string | null;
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
