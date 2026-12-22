import type { PrivateFile, StatusBadge } from '@/types/marketing';
import type { RevisionEffect } from '@/types/sales';

export type ApprovalCard = {
    id: number;
    url: string;
    kind: 'Quotation' | 'Revision' | 'Refund';
    /** "INQ-2026-0133, quotation R2" */
    heading: string;
    /** How long it has waited: "3 hours". */
    waiting: string;
    reference: string;
    /** The revision. A refund has none. */
    name: string | null;
    client: string;
    by: string | null;
    total: string;
};

export type ApprovalDetail = ApprovalCard & {
    version: number;
    title: string;
    sent: string;
    /** The revision before it: "R1". */
    before: string | null;
    changes: { label: string; old: string; new: string; change: string }[];
    is_upload: boolean;
    items: {
        project: string;
        text: string;
        photo: string | null;
        preorder: boolean;
        amount: string | null;
    }[];
    cost: { label: string; amount: string }[];
    initial: { label: string; amount: string };
    balance: string;
    effect: RevisionEffect | null;
    valid_days: number;
    note: string | null;
    revision_reason: string | null;
    letter: PrivateFile | null;
    drawings: PrivateFile[];
};

export type RefundDetail = ApprovalCard & {
    title: string;
    status: StatusBadge;
    requested: string;
    reason: string;
    /** The client gets nothing back. */
    is_zero: boolean;
    quotation: string;
    quotation_total: string;
    paid: string;
    kept: string;
    payments: { how: string; when: string; amount: string }[];
    /** The status it returns to when it is declined. */
    back_to: string | null;
};

/** What waits for the Owner about an inquiry. */
export type Review = {
    url: string;
    title: string;
    text: string;
    button: string;
};

export type Backup = {
    id: number;
    name: string;
    from: string;
    to: string;
    days: string;
    started: boolean;
};

export type OwnerInquiryRow = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    /** Why it is on hold, delayed or cancelled. */
    why: string | null;
    sales: string | null;
    total: string | null;
    review: Review | null;
};

export type AuditEntry = {
    id: number;
    kind: StatusBadge;
    title: string;
    detail: string | null;
    /** The status before and after, when a status changed. */
    from: string | null;
    to: string | null;
    who: string;
    role: string;
    /** "2:41 PM" and "Dec 17". */
    time: string;
    day: string;
    /** "Today", "Yesterday" or the day of the week. */
    heading: string;
    date: string;
    /** The time with its seconds. */
    exact: string;
    ip: string | null;
    values: { label: string; old: string | null; new: string | null }[];
    reason: string | null;
    /** The inquiry's reference, or else the client. */
    about: string | null;
    reference: string | null;
};
