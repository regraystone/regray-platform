import type { StatusBadge } from '@/types/marketing';

/** What the draftsman does next on an inquiry, and whether it is theirs to do now. */
export type DraftsmanStep = { text: string; mine: boolean };

export type DraftsmanRow = {
    reference: string;
    client: string;
    title: string;
    /** Where the inquiry is now, such as "R2 waiting for the owner". */
    where: string;
    status: StatusBadge;
    next: DraftsmanStep;
    unread: number;
    url: string;
    chat_url: string | null;
};

/** A site visit the draftsman goes to with Sales. */
export type DraftsmanVisit = {
    id: number;
    reference: string;
    client: string;
    month: string;
    day: string;
    when: string;
    status: StatusBadge;
    /** What the client said, in a sentence. */
    state: string;
    reason: string | null;
    sales: string | null;
    address: string | null;
    map: string | null;
    pinned: boolean;
    projects: string;
    url: string;
    chat_url: string | null;
};

export type DraftsmanStats = {
    assigned: number;
    sales: string[];
    visits: number;
    next_visit: string | null;
    questions: number;
};
