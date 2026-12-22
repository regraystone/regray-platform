import type { StatusBadge, Tone } from '@/types/marketing';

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

export type Queue = {
    position: number | null;
    total: number;
    next: string | null;
};
