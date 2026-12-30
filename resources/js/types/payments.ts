import type { PrivateFile, StatusBadge } from '@/types/marketing';

/** What the client has to pay now, and what Accounting can do about it. */
export type Due = {
    /** "Upon delivery" */
    label: string;
    step: {
        position: number;
        count: number;
        name: string;
        /** "30%", "₱100,000.00" or "What is left" */
        share: string | null;
    };
    amount: string;
    /** Everything that is left. */
    everything: string;
    received: string;
    /** "After this, ₱107,416.96 is left, for step 3, After completion." */
    after: string | null;
    note: string;
    is_late: boolean;
    /** When the open billing statement was sent. */
    billed: string | null;
    statement: PrivateFile | null;
    can_send: boolean;
    can_remind: boolean;
    reminded: string | null;
    /** The open billing statement. Clients pay its amount or everything. */
    request: { id: number; amount: string; everything: string } | null;
};

/** One step of the payment schedule, and how far it is. */
export type ScheduleStep = {
    name: string;
    share: string;
    amount: string;
    state: StatusBadge;
    note: string | null;
    is_current: boolean;
    statement: PrivateFile | null;
    sent: string | null;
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
    steps: ScheduleStep[];
    /** "Set by Paolo Santiago on R1" */
    schedule_by: string;
    payments: PaymentRow[];
    refunds: RefundRow[];
};

/** An inquiry whose client approved a quotation, and where its payment stands. */
export type DueRow = {
    reference: string;
    client: string;
    total: string;
    paid: string;
    balance: string;
    status: StatusBadge | null;
    due: Due | null;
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
    /** "GCash, paid Jan 25", and "Initial payment, ₱120,000.00 online" */
    online: { how: string; paid: string; amount: string; refused: boolean }[];
    online_total: string | null;
    by_hand: string | null;
    /** What the client paid in all. */
    paid: string;
    is_cancellation: boolean;
};

/** A refund on Accounting's list, or a lower revision that waits for the client. */
export type RefundListRow = {
    id: number | null;
    reference: string;
    client: string;
    title: string;
    /** "Cancellation" or "Revision R3" */
    reason: string;
    paid: string;
    amount: string;
    state: StatusBadge;
    /** Null for a revision that waits for the client, which has no refund yet. */
    payout: Payout | null;
    /** Something is left to send. */
    can_pay: boolean;
};
