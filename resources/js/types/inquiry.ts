import type { InstallationSummary } from '@/types/installation';
import type { LeadNote } from '@/components/staff/lead-notes';
import type { PrivateFile, StatusBadge } from '@/types/marketing';

/** An inquiry as both Marketing and Sales open it. */
export type InquiryDetail = {
    reference: string;
    title: string;
    status: StatusBadge;
    sent: string;
    source: string;
    property_type: string | null;
    delivery_method: string;
    target_date: string | null;
    can_qualify: boolean;
    address: {
        line: string;
        landmark: string | null;
        contact_name: string | null;
        contact_phone: string | null;
    } | null;
    client: {
        id: number;
        name: string;
        company: string | null;
        phone: string | null;
        email: string | null;
        has_account: boolean;
        chat_id: number | null;
    };
    lead: { id: number; owner: string | null };
    lost_reason: string | null;
    team: { name: string; role: string }[];
    group_chat_id: number | null;
    projects: {
        id: number;
        name: string;
        service: string;
        service_name: string;
        service_type: string;
        used_for: string | null;
        wants_stone_advice: boolean;
        notes: string | null;
        photo: string | null;
        answers: { question: string; answer: string }[];
        brands: string[];
        items: {
            id: number;
            name: string;
            details: string;
            answers: string[];
            /** Null when the service does not ask how many pieces. */
            quantity: number | null;
            photo: string | null;
            is_furniture: boolean;
        }[];
        files: PrivateFile[];
    }[];
    notes: LeadNote[];
    /** Once its job order sent it to the installers. */
    installation: InstallationSummary | null;
};

export type HistoryEntry = {
    id: number;
    kind: string;
    title: string;
    detail: string | null;
    reason: string | null;
    by: string;
    when: string;
    /** "Today" or "Tuesday, Dec 15", and the time that day. */
    day: string;
    time: string;
    changes: { label: string; old: string | null; new: string | null }[];
};
