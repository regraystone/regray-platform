import type { PrivateFile, StatusBadge } from '@/types/marketing';
import type { QuoteAction } from '@/types/sales';

export type ChatCard = {
    kind: 'quotation' | 'visit' | 'schedule' | 'payment';
    title: string;
    text: string;
    badges: StatusBadge[];
    file: PrivateFile | null;
};

export type ChatMessage = {
    id: number;
    mine: boolean;
    system: boolean;
    sender: string | null;
    role: string | null;
    body: string | null;
    files: PrivateFile[];
    card: ChatCard | null;
    reply_to: { sender: string; body: string } | null;
    day: string;
    time: string;
    edited: boolean;
    /** The user wrote it, so they can edit or delete it. */
    can_change: boolean;
    seen: boolean;
    /** In a group chat, who has read it. */
    read_by: string | null;
};

export type Chat = {
    id: number;
    type: 'team' | 'inquiry' | 'staff';
    name: string;
    about: string;
    unclaimed: boolean;
    lead_id: number | null;
    can_send: boolean;
    /** Null when the user is not in the chat. */
    muted: boolean | null;
    more: boolean;
    messages: ChatMessage[];
    client: {
        id: number;
        name: string;
        account: string;
        phone: string | null;
        email: string;
        inquiries: string[];
        visit: string | null;
    } | null;
    /** The inquiry of a group chat. */
    group: {
        reference: string;
        url: string | null;
        status: StatusBadge;
        next: string;
        quote: QuoteAction | null;
        projects: {
            id: number;
            name: string;
            note: string;
            photo: string | null;
        }[];
        members: { name: string; role: string }[];
    } | null;
};
