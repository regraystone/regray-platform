import type { PrivateFile, StatusBadge, Tone } from '@/types/marketing';

/** One line of the Records Coordinator's checklist. */
export type CheckLine = {
    key: string;
    title: string;
    detail: string;
    /** What looks missing, if anything. */
    warning: string | null;
    link: { label: string; url: string };
};

export type CheckItem = {
    id: number;
    project: string;
    service: string | null;
    name: string;
    details: string | null;
    quantity: string;
    photo: string | null;
    stock: { label: string; tone: Tone; note: string | null };
};

export type OrderCheck = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    paid: string | null;
    /** How long it has waited. Null once it is checked. */
    waiting: string | null;
    url: string;
    checks: CheckLine[];
    items: CheckItem[];
    money: {
        total: string;
        received: string;
        balance: string;
        status: string | null;
    };
    /** Why it cannot be approved now. */
    blocker: string | null;
    verified: { by: string; when: string; note: string | null } | null;
};

/** An answer of a client that waits to be recorded, with what the proof has to match. */
export type OpenAnswer = {
    /** "quotation-12" or "visit-5". */
    key: string;
    url: string;
    kind: string;
    title: string;
    reference: string;
    client: string;
    by: string | null;
    sent: string | null;
    waiting: string | null;
    /** The day the client could first answer. */
    since: string | null;
    /** The total, or the day of the visit. */
    total: { value: string; label: string };
    rows: [string, string][];
    project: {
        title: string;
        count: number;
        photo: string | null;
        sales: string | null;
        has_account: boolean;
        status: StatusBadge;
    };
    /** The title of the window. */
    question: string;
    checks: { title: string; detail: string }[];
    after: string;
    history: string;
    /** The same for a client who wants other dates, which only a schedule has. */
    another: { question: string; after: string; history: string } | null;
    letter: string | null;
    files: PrivateFile[];
};
