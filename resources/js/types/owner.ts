import type { PrivateFile, StatusBadge } from '@/types/marketing';

export type ApprovalCard = {
    id: number;
    kind: 'Quotation' | 'Revision';
    /** How long it has waited: "3 hours". */
    waiting: string;
    reference: string;
    name: string;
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
    valid_days: number;
    note: string | null;
    revision_reason: string | null;
    letter: PrivateFile | null;
    drawings: PrivateFile[];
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
    /** The quotation that waits for the Owner. */
    review: { id: number; name: string } | null;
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
