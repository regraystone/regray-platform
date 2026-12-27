import type { Option } from '@/types/marketing';
import type { QuotationSummary } from '@/types/sales';

export type QuotationLine = {
    inquiry_project_id: number | null;
    inquiry_item_id: number | null;
    project_name: string;
    name: string;
    details: string;
    unit: string;
    quantity: string;
    unit_price: string;
    is_preorder: boolean;
    expected_on: string;
    /** The same date, as people read it. */
    expected: string | null;
    /** What it was in the revision before, when it changed. */
    was: string | null;
};

/** A stone or piece of furniture the client asked for. */
export type QuotationItemChoice = {
    id: number;
    name: string;
    details: string;
    /** Left out means it can. */
    can_preorder?: boolean;
};

export type QuotationDetail = QuotationSummary & {
    editable: boolean;
    replaces: string | null;
    revision_reason: string | null;
    returned: { by: string | null; reason: string | null } | null;
    source: 'form' | 'upload';
    projects: {
        id: number;
        name: string;
        service: string;
        photo: string | null;
        items: QuotationItemChoice[];
    }[];
    items: QuotationLine[];
    discount: string;
    vat_rate: number;
    delivery: string;
    installation: string;
    other_fees: { description: string; amount: string }[];
    total_value: string;
    payment_steps: PaymentStep[];
    valid_days: string;
    letter_subject: string;
    opening_message: string;
    terms: string[];
    owner_note: string;
    units: Option[];
};

/** One step of the order the client pays a quotation in. */
export type PaymentStep = {
    name: string;
    value_type: 'percent' | 'amount';
    /** Empty on the last step: it is what is left. */
    value: string;
};
