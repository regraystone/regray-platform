import type { Option, PrivateFile, StatusBadge } from '@/types/marketing';

/** What the client has to pay now, and what Accounting can do about it. */
export type Due = {
    label: string;
    /** "Initial, 30%" */
    for: string;
    amount: string;
    note: string;
    is_late: boolean;
    statement: PrivateFile | null;
    can_send: boolean;
    can_remind: boolean;
    reminded: string | null;
    /** What was asked for. Clients pay exactly one of the amounts. */
    request: { id: number; amounts: Option[] } | null;
    /** A check that has not cleared. */
    check: {
        id: number;
        amount: string;
        number: string | null;
        received: string | null;
        received_on: string;
        has_receipt: boolean;
    } | null;
};

export type PaymentRow = {
    id: number;
    reference: string;
    title: string;
    client: string;
    amount: string;
    for: string;
    how: string;
    number: string | null;
    received: string | null;
    confirmed: string | null;
    state: StatusBadge;
    is_correction: boolean;
    receipt: PrivateFile | null;
    invoice: PrivateFile | null;
    needs_invoice: boolean;
    can_correct: boolean;
    fields: { amount: string; reference_number: string; received_on: string };
};

export type RefundRow = {
    id: number;
    amount: string;
    why: string;
    state: StatusBadge;
    reason: string | null;
    requested: string;
    decided: string | null;
    decision_reason: string | null;
    parts: {
        id: number;
        how: string;
        amount: string;
        number: string | null;
        when: string;
        failed: boolean;
        proof: PrivateFile | null;
    }[];
};

/** The money of one inquiry. */
export type Money = {
    status: StatusBadge | null;
    total: string;
    received: string;
    refunded: string | null;
    /** Null when nothing is owed any more. */
    balance: string | null;
    due: Due | null;
    payments: PaymentRow[];
    refunds: RefundRow[];
};

/** An inquiry that has something to pay. */
export type DueRow = {
    reference: string;
    title: string;
    client: string;
    total: string;
    status: StatusBadge | null;
    due: Due | null;
};

export type Tile = {
    label: string;
    value: string;
    note: string;
    tone: 'rose' | null;
};

export type RefundCard = {
    id: number;
    reference: string;
    client: string;
    title: string;
    amount: string;
    approved: string;
    state: StatusBadge;
    paid: string | null;
    how: string;
};

/** A refund to pay back: what goes through PayMongo, and what by hand. */
export type Payout = RefundRow & {
    client: string;
    reference: string;
    title: string;
    left: string;
    online: { how: string; amount: string; refused: boolean }[];
    online_total: string | null;
    by_hand: string | null;
};
