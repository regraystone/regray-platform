import type { PrivateFile, StatusBadge, Tone } from '@/types/marketing';

/** One thing to prepare, from a line of the approved quotation. */
export type JobOrderLine = {
    /** The quotation line, which the notes are sent by. */
    id: number;
    name: string;
    details: string | null;
    quantity: string;
    stock: { label: string; tone: Tone; note: string | null };
    note: string | null;
};

export type JobOrderProject = {
    key: string;
    name: string;
    service: string | null;
    photo: string | null;
    lines: JobOrderLine[];
};

export type JobOrderFile = PrivateFile & { added: string };

/** Not made yet, a draft, out, or out but changed by a revision. */
export type JobOrderState = 'new' | 'draft' | 'issued' | 'update';

export type JobOrderPage = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    approved: string | null;
    note: string | null;
    state: JobOrderState;
    revision: string | null;
    changes: string[];
    job_order: {
        number: string;
        by: string;
        issued: string | null;
        file: JobOrderFile | null;
    } | null;
    projects: JobOrderProject[];
    site: {
        address: string | null;
        landmark: string | null;
        contact: string | null;
        method: string;
        target_date: string | null;
        preorder: string | null;
    };
    drawings: PrivateFile[];
    next: { status: string; who: string };
    blocker: string | null;
};

export type JobOrderRow = {
    reference: string;
    title: string;
    client: string;
    number: string | null;
    status: StatusBadge;
    state: StatusBadge;
    checked: { by: string; when: string } | null;
    issued: string | null;
    action: 'Create' | 'Continue' | 'Update' | 'Open';
};
