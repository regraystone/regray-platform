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
